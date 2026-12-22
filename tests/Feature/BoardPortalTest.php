<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Profiles\DTOs\ProfileCardDTO;
use App\Application\Profiles\Services\ProfileCardServiceInterface;
use App\Domain\Profiles\ProfileVisibility;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserProfileModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\FakeProfileCards;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The «Junta directiva» block of `/transparencia`: only the positions in force today (a calendar
 * day in the display zone), in their order, with the name written in the panel. The profile is
 * linked only when the core's card service shows it to the person looking.
 */
final class BoardPortalTest extends ModuleTestCase
{
    use CreatesBoardMembers;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_the_block_lists_the_current_positions_in_their_order(): void
    {
        $this->boardMember('Tesorería', 'Marta Ruiz', ['sort' => 2, 'starts_on' => '2023-03-01']);
        $this->boardMember('Presidencia', 'Luis Pérez', ['sort' => 1, 'starts_on' => '2022-05-20']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Transparency/Index', false)
                ->where('board', [
                    ['position' => 'Presidencia', 'name' => 'Luis Pérez', 'startsOn' => '2022-05-20', 'profileUrl' => null],
                    ['position' => 'Tesorería', 'name' => 'Marta Ruiz', 'startsOn' => '2023-03-01', 'profileUrl' => null],
                ]));
    }

    public function test_a_tie_in_the_order_is_settled_by_the_start_date_and_then_the_name(): void
    {
        $this->boardMember('Vocalía', 'Zoe', ['sort' => 3, 'starts_on' => '2024-01-01']);
        $this->boardMember('Vocalía', 'Ana', ['sort' => 3, 'starts_on' => '2024-01-01']);
        $this->boardMember('Vocalía', 'Berta', ['sort' => 3, 'starts_on' => '2023-01-01']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('board.0.name', 'Berta')->where('board.1.name', 'Ana')->where('board.2.name', 'Zoe'));
    }

    public function test_without_current_positions_the_block_is_empty(): void
    {
        $this->boardMember('Presidencia', 'Luis Pérez', ['starts_on' => '2018-01-01', 'ends_on' => '2022-01-01']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('board', []));
    }

    /**
     * 00:30 in Madrid in summer is 22:30 UTC of the day before: «today» is the display zone's day.
     */
    public function test_today_is_the_day_in_the_display_zone_not_the_storage_one(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 00:30:00', 'Europe/Madrid'));
        $this->assertSame('2026-06-14', now('UTC')->toDateString());

        $this->boardMember('Empieza hoy', 'A', ['sort' => 1, 'starts_on' => '2026-06-15']);
        $this->boardMember('Acaba hoy', 'B', ['sort' => 2, 'starts_on' => '2020-01-01', 'ends_on' => '2026-06-15']);
        $this->boardMember('Acabó ayer', 'C', ['sort' => 3, 'starts_on' => '2020-01-01', 'ends_on' => '2026-06-14']);
        $this->boardMember('Sin fin', 'D', ['sort' => 4, 'starts_on' => '2020-01-01']);
        $this->boardMember('Empieza mañana', 'E', ['sort' => 5, 'starts_on' => '2026-06-16']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('board', 3)
                ->where('board.0.position', 'Empieza hoy')
                ->where('board.1.position', 'Acaba hoy')
                ->where('board.2.position', 'Sin fin'));
    }

    public function test_the_profile_is_linked_only_when_the_card_is_shown_to_the_person_looking(): void
    {
        $visible = UserModel::factory()->create();
        $hidden = UserModel::factory()->create();
        $cards = new FakeProfileCards([$visible->id => 'https://example.org/miembros/ana']);
        $this->app->instance(ProfileCardServiceInterface::class, $cards);
        $this->boardMember('Presidencia', 'Ana Escrita', ['sort' => 1, 'user_id' => $visible->id]);
        $this->boardMember('Tesorería', 'Berto Escrito', ['sort' => 2, 'user_id' => $hidden->id]);
        $this->boardMember('Secretaría', 'Carla Escrita', ['sort' => 3]);
        $viewer = $this->member();

        $this->actingAs($viewer)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('board.0.profileUrl', 'https://example.org/miembros/ana')
                ->where('board.0.name', 'Ana Escrita')
                ->where('board.1.profileUrl', null)
                ->where('board.1.name', 'Berto Escrito')
                ->where('board.2.profileUrl', null));

        // Asked for the two linked accounts, as the person looking, and never for the third
        $this->assertEqualsCanonicalizing(
            [['userId' => $visible->id, 'viewerId' => $viewer->id], ['userId' => $hidden->id, 'viewerId' => $viewer->id]],
            $cards->asked,
        );
    }

    public function test_a_real_profile_visible_to_members_is_linked(): void
    {
        $account = UserModel::factory()->create(['display_name' => 'Ana Pública']);
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $profile = $this->profileOf($account, ProfileVisibility::Members);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('board.0.profileUrl', route('profiles.show', ['handle' => $profile->handle]))
                ->where('board.0.name', 'Ana Escrita'));
    }

    public function test_a_real_hidden_profile_leaves_only_the_written_name(): void
    {
        $account = UserModel::factory()->create(['display_name' => 'Ana Pública']);
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->profileOf($account, ProfileVisibility::Hidden);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('board.0.profileUrl', null)->where('board.0.name', 'Ana Escrita'));
    }

    public function test_a_card_service_that_fails_leaves_only_the_written_name(): void
    {
        $account = UserModel::factory()->create();
        $this->app->instance(ProfileCardServiceInterface::class, new class implements ProfileCardServiceInterface
        {
            public function card(string $userId, ?Authenticatable $viewer): ?ProfileCardDTO
            {
                throw new \RuntimeException('cards down');
            }
        });
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('board.0.name', 'Ana Escrita')->where('board.0.profileUrl', null));
    }

    public function test_the_props_never_carry_the_account_name_the_email_or_an_account_id(): void
    {
        $account = UserModel::factory()->create([
            'name' => 'Cuenta Secreta',
            'email' => 'secreta@example.org',
            'display_name' => 'Público',
        ]);
        $this->app->instance(ProfileCardServiceInterface::class, new FakeProfileCards([$account->id => 'https://example.org/miembros/publico']));
        $this->boardMember('Presidencia', 'Nombre escrito', ['user_id' => $account->id]);

        $response = $this->actingAs($this->member())->get('/transparencia')->assertOk();
        $props = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('Cuenta Secreta', $props);
        $this->assertStringNotContainsString('secreta@example.org', $props);
        $this->assertStringNotContainsString($account->id, $props);
        $this->assertStringContainsString('Nombre escrito', $props);
    }

    private function profileOf(UserModel $account, ProfileVisibility $visibility): UserProfileModel
    {
        $profile = UserProfileModel::query()->findOrFail($account->id);
        $profile->visibility = $visibility;
        $profile->save();

        return $profile;
    }

    public function test_an_erased_name_never_leads_to_a_profile(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Luis Pérez');
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null, 'user_id' => $account->id]);
        $this->app->instance(ProfileCardServiceInterface::class, new FakeProfileCards([$account->id => 'https://example.org/miembros/ana']));

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('board.0.name', 'Nombre borrado')->where('board.0.profileUrl', null));
    }

    private function member(): UserModel
    {
        $member = UserModel::factory()->create();
        app(AuthorizationServiceInterface::class)->assignRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member;
    }
}
