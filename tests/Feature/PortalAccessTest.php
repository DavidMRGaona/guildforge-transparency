<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * `/transparencia`: only the association's current members read it (LO 1/2002, art. 21.b), decided
 * on every request by the core's membership service. Anybody else signed in learns that the page
 * exists and that it is for members, with a 403; visitors are sent to sign in.
 */
final class PortalAccessTest extends ModuleTestCase
{
    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_a_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/transparencia')->assertRedirect(route('login'));
    }

    public function test_a_signed_in_account_that_is_not_a_member_gets_the_members_only_page(): void
    {
        $response = $this->actingAs(UserModel::factory()->create())->get('/transparencia');

        $response->assertForbidden();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/MembersOnly', false)
            ->where('seo.robots', 'noindex, nofollow')
            ->missing('introduction'));
    }

    public function test_a_json_caller_that_is_not_a_member_gets_a_json_refusal(): void
    {
        $this->actingAs(UserModel::factory()->create())
            ->getJson('/transparencia')
            ->assertForbidden()
            ->assertJson(['error' => 'members_only']);
    }

    /**
     * Managing the portal is a panel permission: whoever holds it without being a member sees
     * everything in the panel, and the members' page stays the members'.
     */
    public function test_managing_the_portal_does_not_open_it_to_a_non_member(): void
    {
        $manager = $this->accountWith(TransparencyPermissions::MANAGE);
        $this->assertTrue(app(AuthorizationServiceInterface::class)->can($manager, TransparencyPermissions::MANAGE));

        $this->actingAs($manager)->get('/transparencia')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false));
    }

    public function test_a_member_reads_the_portal_with_its_introduction(): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: "Cuentas claras.\n\nMás en https://example.org/estatutos."));

        $response = $this->actingAs($this->member())->get('/transparencia');

        $response->assertOk();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/Index', false)
            ->where('seo.robots', 'noindex, nofollow')
            ->where('introduction', [
                [['text' => 'Cuentas claras.', 'href' => null]],
                [],
                [
                    ['text' => 'Más en ', 'href' => null],
                    ['text' => 'https://example.org/estatutos', 'href' => 'https://example.org/estatutos'],
                    ['text' => '.', 'href' => null],
                ],
            ]));
    }

    public function test_a_member_reads_the_portal_without_an_introduction_when_none_was_written(): void
    {
        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/Index', false)->where('introduction', []));
    }

    public function test_a_former_member_loses_access_on_the_next_request(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get('/transparencia')->assertOk();

        app(AuthorizationServiceInterface::class)->removeRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        $this->actingAs($member->refresh())->get('/transparencia')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false));
    }

    public function test_a_membership_check_that_fails_keeps_the_portal_closed(): void
    {
        $log = Log::spy();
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

        $this->actingAs($member)->get('/transparencia')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false));

        // Who asked and what failed, never the exception's message (the core's menu warns apart)
        $log->shouldHaveReceived('warning')
            ->with('Transparency portal closed: the membership check failed', [
                'user_id' => $member->id,
                'exception' => RuntimeException::class,
            ])
            ->once();
        $log->shouldNotHaveReceived('warning', static fn (string $message, array $context = []): bool => str_contains($message.json_encode($context), 'roles unreadable'));
    }

    public function test_a_member_who_must_verify_the_email_is_sent_to_verify_it_first(): void
    {
        $settings = app(SettingsServiceInterface::class);
        $settings->set('auth_email_verification_required', '1');
        // Fixed here, not left to the migration: it stamps the time it ran
        $settings->set('email_verification_enforced_since', '2026-01-01T00:00:00+00:00');
        $member = $this->member(['email_verified_at' => null, 'created_at' => '2026-06-01 10:00:00']);

        $this->actingAs($member)->get('/transparencia')->assertRedirect(route('verification.notice'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes = []): UserModel
    {
        $member = UserModel::factory()->create($attributes);
        app(AuthorizationServiceInterface::class)->assignRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member;
    }

    private function accountWith(string $permissionKey): UserModel
    {
        $role = RoleModel::create(['name' => 'junta', 'display_name' => 'Junta']);
        $permission = PermissionModel::firstOrCreate(
            ['key' => $permissionKey],
            ['label' => $permissionKey, 'resource' => 'transparency', 'action' => 'manage'],
        );
        $role->permissions()->attach($permission->id);

        $account = UserModel::factory()->create();
        app(AuthorizationServiceInterface::class)->assignRole($account, 'junta');

        return $account;
    }
}
