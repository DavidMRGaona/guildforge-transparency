<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Impersonation\Services\ImpersonationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use RuntimeException;

/**
 * Everybody who may ask for a page of the portal, set up as the site would find them. None of them
 * but the member reads what is for members only.
 */
trait LooksAsReaders
{
    use ActsWithTransparencyAccounts;

    /**
     * @return iterable<string, array{string}>
     */
    public static function outsiders(): iterable
    {
        yield 'nobody signed in' => ['visitor'];
        yield 'an account that is not a member' => ['account'];
        yield 'a former member' => ['former'];
        yield 'a member who must verify the email' => ['unverified'];
        yield 'an administrator looking as an account' => ['impersonated'];
        yield 'a member while the check fails' => ['unknown'];
    }

    protected function lookAs(string $who): ?UserModel
    {
        return match ($who) {
            'visitor' => null,
            'member' => $this->signedIn($this->member()),
            'account' => $this->signedIn(UserModel::factory()->create()),
            'former' => $this->signedIn($this->formerMember()),
            'unverified' => $this->signedIn($this->memberWhoMustVerify()),
            'impersonated' => $this->impersonated(UserModel::factory()->create()),
            'unknown' => $this->signedIn($this->memberNobodyCanTell()),
            default => throw new RuntimeException('Nobody called '.$who),
        };
    }

    protected function impersonated(UserModel $target): UserModel
    {
        $admin = UserModel::factory()->admin()->create();
        $this->actingAs($admin);
        app(ImpersonationServiceInterface::class)->start($admin, $target, ImpersonationMode::ReadOnly);

        return $target;
    }

    protected function memberWhoMustVerify(): UserModel
    {
        $settings = app(SettingsServiceInterface::class);
        $settings->set('auth_email_verification_required', '1');
        // Fixed here, not left to the migration: it stamps the time it ran
        $settings->set('email_verification_enforced_since', '2026-01-01T00:00:00+00:00');

        return $this->member(['email_verified_at' => null, 'created_at' => '2026-06-01 10:00:00']);
    }

    private function signedIn(UserModel $account): UserModel
    {
        $this->actingAs($account);

        return $account;
    }

    private function formerMember(): UserModel
    {
        $member = $this->member();
        app(AuthorizationServiceInterface::class)->removeRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member->refresh();
    }

    private function memberNobodyCanTell(): UserModel
    {
        $member = $this->member();
        $this->app->instance(AssociationMembershipServiceInterface::class, new class implements AssociationMembershipServiceInterface
        {
            public function roleName(): string
            {
                return 'socio';
            }

            public function isAssociationMember(object $user): bool
            {
                throw new RuntimeException('roles unreadable');
            }
        });

        return $member;
    }
}
