<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * When the linked account is anonymized or deleted for good, the link goes at once and the written
 * name stays for as long as the association keeps it, marked to be erased later.
 */
final class BoardAccountErasureTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesBoardMembers;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_anonymizing_the_account_removes_the_link_and_keeps_the_written_name(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $untouched = $this->boardMember('Tesorería', 'Berto Escrito', ['user_id' => $other->id]);

        app(UserServiceInterface::class)->anonymize($account->id);

        $entry = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertNull($entry->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
        $this->assertTrue($entry->name_erasure_pending);
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame($other->id, BoardMemberModel::query()->findOrFail($untouched->id)->user_id);
    }

    /**
     * With the period of former members switched off nobody is kept from leaving (transparency#80)
     */
    public function test_with_the_period_switched_off_the_account_is_anonymized_and_only_the_name_stays(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2010-01-01', 'ends_on' => '2012-01-01']);

        $result = app(UserServiceInterface::class)->anonymize($account->id);

        $this->assertNotNull($account->refresh()->anonymized_at);
        $this->assertCount(1, $result->retainedIndefinitely);
        $this->assertSame(['Ana Escrita', null], [$entry->refresh()->display_name, $entry->user_id]);
    }

    public function test_deleting_the_account_for_good_removes_the_link_and_keeps_the_written_name(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $account->forceDelete();

        $entry = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertNull($entry->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
        $this->assertTrue($entry->name_erasure_pending);
    }

    public function test_deactivating_the_account_keeps_the_link_for_when_it_comes_back(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $account->delete();

        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);
    }

    /**
     * Deleting for good leaves nothing the sweep could find again, so the mark cannot be missed
     */
    public function test_deleting_for_good_marks_the_name_even_if_the_period_cannot_be_read(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $account->forceDelete();

        $this->assertTrue($entry->refresh()->name_erasure_pending);
        $this->assertSame('Ana Escrita', $entry->display_name);
    }

    public function test_the_portal_and_the_panel_say_that_a_name_was_erased_in_the_language_read(): void
    {
        $member = $this->member();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => UserModel::factory()->create()->id, 'starts_on' => '2010-01-01', 'ends_on' => '2012-01-01']);
        app(UserServiceInterface::class)->anonymize((string) $entry->user_id);
        $this->assertNull($entry->refresh()->display_name);
        // The end was a mistake: the position shows again, its name does not come back
        $entry->update(['ends_on' => null]);

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('board.0.name', 'Nombre borrado')->where('board.0.position', 'Presidencia')->where('board.0.profileUrl', null));

        app()->setLocale('en');
        $this->assertSame('Name erased', $entry->shownName());
    }

    public function test_the_module_is_not_among_those_that_do_not_say_what_they_keep(): void
    {
        $result = app(PersonalDataReaderInterface::class)->describe();

        $this->assertTrue($result->isRead());
        $this->assertNotContains('transparency', $result->undeclaredModules);
    }
}
