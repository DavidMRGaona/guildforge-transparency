<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Notifications\Support\LiteralMailLine;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;
use Stringable;

/** Tells whoever asked the board for something that the board closed their request */
final class DocumentRequestClosedNotification extends ClosedNotification
{
    private const string TEXTS = 'transparency::messages.requests.notices.closed.';

    public function __construct(
        private readonly string $requestId,
        private readonly string $document,
        private readonly string $outcome,
    ) {
        $this->afterCommit();
    }

    public static function forRequest(DocumentRequestModel $request): self
    {
        return new self($request->id, $request->document, $request->status->value);
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_REQUESTS;
    }

    protected function answer(): ?string
    {
        $request = DocumentRequestModel::query()->find($this->requestId);

        return $request instanceof DocumentRequestModel ? (string) $request->response : null;
    }

    protected function subject(): string
    {
        return __(self::TEXTS.'mail.subject');
    }

    protected function outcomeLine(): string|Stringable
    {
        return LiteralMailLine::translated(self::TEXTS.'mail.body_'.$this->outcomeKey(), ['document' => $this->document]);
    }

    protected function memberHint(): string
    {
        return __(self::TEXTS.'mail.hint');
    }

    protected function formerMemberHint(): string
    {
        return __(self::TEXTS.'mail.former_member_hint');
    }

    protected function bellTitle(): string
    {
        return __(self::TEXTS.'notice_'.$this->outcomeKey(), ['document' => $this->document]);
    }

    protected function bellIcon(): string
    {
        return 'file-text';
    }

    private function outcomeKey(): string
    {
        return RequestStatus::tryFrom($this->outcome) === RequestStatus::Rejected ? 'rejected' : 'granted';
    }
}
