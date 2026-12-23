<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Services\EmailVerificationPolicyInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;
use Throwable;

/**
 * Asks the core whether an account is a member of the association now (LO 1/2002, art. 21.b), so a
 * former member stops being one as soon as the role goes. Holding `transparency.manage` makes nobody
 * a member: the panel already shows them everything.
 */
final readonly class PortalAccess implements PortalAccessInterface
{
    public function __construct(
        private AssociationMembershipServiceInterface $membership,
        private EmailVerificationPolicyInterface $emailVerification,
        private PortalSettingsInterface $settings,
    ) {}

    public function readerOf(?object $user): PortalReader
    {
        if ($user === null) {
            return PortalReader::Visitor;
        }

        try {
            return match (true) {
                $this->emailVerification->mustVerify($user) => PortalReader::Unverified,
                $this->membership->isAssociationMember($user) => PortalReader::Member,
                default => PortalReader::Account,
            };
        } catch (Throwable $exception) {
            // Never the message: only who asked and what failed
            Log::warning('Transparency portal closed: the membership check failed', [
                'user_id' => $user instanceof Authenticatable ? $user->getAuthIdentifier() : null,
                'exception' => $exception::class,
            ]);

            return PortalReader::Account;
        }
    }

    public function reads(PortalReader $reader, PortalBlock $block): bool
    {
        return match ($this->settings->audienceOf($block)) {
            PortalAudience::Public => true,
            PortalAudience::Members => $reader->isMember(),
            PortalAudience::Hidden => false,
        };
    }

    public function readsAny(PortalReader $reader, PortalBlock ...$blocks): bool
    {
        // With every block hidden a member still has the portal, with what they sent to the board
        return $reader->isMember()
            || array_any($blocks === [] ? PortalBlock::cases() : $blocks, fn (PortalBlock $block): bool => $this->reads($reader, $block));
    }
}
