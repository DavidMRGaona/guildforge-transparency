<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use RuntimeException;
use Tests\Support\Authorization\FakeAssociationMemberCount;
use Tests\Support\Modules\ModuleTestCase;

/**
 * `/transparencia`: only the association's current members read it (LO 1/2002, art. 21.b), decided
 * on every request by the core's membership service. Anybody else signed in learns that the page
 * exists and that it is for members, with a 403; visitors are sent to sign in.
 */
final class PortalAccessTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;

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

    /**
     * With something in every block, none of it reaches an account that is not a member: the refusal
     * carries exactly what it carries with the portal empty.
     */
    public function test_nothing_of_the_portal_reaches_an_account_that_is_not_a_member(): void
    {
        Notification::fake();
        $member = $this->member();
        $outsider = UserModel::factory()->create();
        $empty = $this->propsFor($outsider);

        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::counted(42));
        app(SettingsServiceInterface::class)->set('legal_entity_name', 'Asociación Lúdica de Ejemplo');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Cuentas claras.', scope: 'Nacional'));
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->assembly(['held_at' => now()->addMonth()]);
        $this->document(['assembly_id' => $this->assembly(['held_at' => now()->subMonth(), 'status' => AssemblyStatus::Held->value])->id]);
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $this->grant('Ayuntamiento', 2026, 100000);
        $this->document();
        // Asked while a member, by somebody who no longer is one
        app(DocumentRequestServiceInterface::class)->submit($outsider->id, 'Acta de 2024', 'Leerla');

        $portal = [
            'introduction', 'assemblies', 'heldAssemblies', 'association', 'board', 'figures', 'grants', 'documents',
            'documentRequests', 'requestUrl', 'requestLimits', 'rules', 'rulesSearchUrl', 'updates',
        ];
        $this->assertSame([], array_values(array_diff($portal, $this->propsFor($member))));

        $refused = $this->propsFor($outsider);
        $this->assertSame([], array_values(array_intersect($portal, $refused)));
        $this->assertSame($empty, $refused);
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

    public function test_the_links_with_a_name_of_the_settings_reach_the_portal(): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            introduction: 'Lee [los estatutos](/transparencia/estatutos) y [bank.example](https://evil.example).',
            purposes: 'Según [la guía](https://example.org/guia_(socios)).',
        ));

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Transparency/Index', false)
                ->where('introduction', [[
                    ['text' => 'Lee ', 'href' => null],
                    ['text' => 'los estatutos', 'href' => '/transparencia/estatutos'],
                    ['text' => ' y [bank.example](', 'href' => null],
                    ['text' => 'https://evil.example', 'href' => 'https://evil.example'],
                    ['text' => ').', 'href' => null],
                ]])
                ->where('association.purposes', [[
                    ['text' => 'Según ', 'href' => null],
                    ['text' => 'la guía', 'href' => 'https://example.org/guia_(socios)'],
                    ['text' => '.', 'href' => null],
                ]]));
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
     * @return list<string>
     */
    private function propsFor(UserModel $account): array
    {
        $props = $this->actingAs($account)->get('/transparencia')->inertiaProps();
        $this->assertIsArray($props);

        return array_map(strval(...), array_keys($props));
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
