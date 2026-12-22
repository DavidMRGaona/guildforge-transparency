<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Infrastructure\Authorization\Services\PermissionHolderFinder;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\OwnDocumentRequestDTO;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Domain\ValueObjects\RequestText;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Notifications\DocumentRequestClosedNotification;
use Modules\Transparency\Notifications\DocumentRequestedNotification;
use Modules\Transparency\TransparencyServiceProvider;
use Throwable;

final readonly class DocumentRequestService implements DocumentRequestServiceInterface
{
    /** The portal lists the member's latest requests only */
    private const int OWN_LIMIT = 50;

    public function __construct(
        private ImpersonationContextInterface $impersonation,
        private PermissionHolderFinder $holders,
        private TimezoneServiceInterface $timezone,
        private SiteNotificationServiceInterface $notices,
        private UpdateDay $updateDay,
    ) {}

    public function submit(string $userId, string $document, ?string $purpose): string
    {
        $what = RequestText::line($document);
        $details = RequestText::paragraphs($purpose, RequestText::PURPOSE_MAX_LENGTH);

        if ($what->isEmpty()) {
            throw new InvalidArgumentException('A request says what is needed.');
        }

        $request = DocumentRequestModel::query()->create([
            'user_id' => $userId,
            'document' => $what->value,
            // Empty without details: the column takes no null
            'purpose' => $details->value,
            'status' => RequestStatus::Pending,
        ]);

        $this->tellTheBoard($request);

        return $request->id;
    }

    public function close(string $requestId, string $actorId, RequestStatus $outcome, string $response): bool
    {
        if (! $outcome->isClosed()) {
            throw new InvalidArgumentException('A request is closed as granted or rejected.');
        }

        $answer = RequestText::paragraphs($response, RequestText::RESPONSE_MAX_LENGTH);

        if ($answer->isEmpty()) {
            throw new InvalidArgumentException('A request is closed with a written answer.');
        }

        // One conditional update: of two people closing it at once, only one wins
        $closed = DocumentRequestModel::query()
            ->whereKey($requestId)
            ->where('status', RequestStatus::Pending->value)
            ->update([
                'status' => $outcome->value,
                'response' => $answer->value,
                'closed_by' => $actorId,
                'closed_at' => Date::now(),
                'updated_at' => Date::now(),
            ]);

        if ($closed === 0) {
            return false;
        }

        $this->resolveBoardNotices($requestId);

        $request = DocumentRequestModel::query()->find($requestId);

        if ($request instanceof DocumentRequestModel) {
            $this->tellTheMember($request);
        }

        return true;
    }

    public function ownRequests(string $userId): array
    {
        $own = DocumentRequestModel::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::OWN_LIMIT)
            ->get()
            ->map(fn (DocumentRequestModel $request): OwnDocumentRequestDTO => new OwnDocumentRequestDTO(
                id: $request->id,
                document: $request->document,
                purpose: $request->details(),
                status: $request->status->value,
                response: $request->response,
                createdAt: $this->timezone->iso($request->created_at) ?? '',
                createdOn: $request->created_at === null ? '' : $this->timezone->format($request->created_at, 'd/m/Y'),
                closedAt: $this->timezone->iso($request->closed_at),
                updatedOn: $this->updateDay->of($request->created_at, $request->closed_at),
            ))
            ->all();

        return array_values($own);
    }

    public function hasAsked(string $userId): bool
    {
        return DocumentRequestModel::query()->where('user_id', $userId)->exists();
    }

    public function pendingCount(): int
    {
        return DocumentRequestModel::query()->where('status', RequestStatus::Pending->value)->count();
    }

    /**
     * Whoever else of the board had a notice about it: read, not deleted. After the change is saved;
     * a failure here never undoes the closing.
     */
    private function resolveBoardNotices(string $requestId): void
    {
        try {
            $this->notices->resolveSubject(TransparencyServiceProvider::MAIL_REQUESTS, TransparencyServiceProvider::SUBJECT_REQUEST, $requestId);
        } catch (Throwable $exception) {
            Log::warning('Transparency: the notices of a closed request could not be marked as read', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);
        }
    }

    private function tellTheBoard(DocumentRequestModel $request): void
    {
        // Nothing leaves the database while somebody is impersonating, in either mode
        if ($this->impersonation->isActive()) {
            return;
        }

        try {
            // Whoever manages the portal is not told, by the bell nor by mail, of what they asked for themselves
            $recipients = $this->holders->usersWhoCan(TransparencyPermissions::MANAGE)
                ->reject(static fn (UserModel $holder): bool => $holder->id === $request->user_id);

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, DocumentRequestedNotification::forRequest($request));
            }
        } catch (Throwable $exception) {
            // The request is saved: a failing notice never costs it. Only the class, never the text
            Log::warning('Transparency: the board could not be told about a request', [
                'request_id' => $request->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function tellTheMember(DocumentRequestModel $request): void
    {
        if ($this->impersonation->isActive()) {
            return;
        }

        try {
            $member = UserModel::query()->find($request->user_id);

            if ($member instanceof UserModel && $member->anonymized_at === null) {
                $member->notify(DocumentRequestClosedNotification::forRequest($request));
            }
        } catch (Throwable $exception) {
            Log::warning('Transparency: the member could not be told that a request was closed', [
                'request_id' => $request->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
