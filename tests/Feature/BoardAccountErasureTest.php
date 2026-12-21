<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The board is a record of the association, not a piece of anybody's profile: when the linked
 * account is anonymized or deleted for good, the link goes and the written name stays.
 */
final class BoardAccountErasureTest extends ModuleTestCase
{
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
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame($other->id, BoardMemberModel::query()->findOrFail($untouched->id)->user_id);
    }

    public function test_deleting_the_account_for_good_removes_the_link_and_keeps_the_written_name(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $account->forceDelete();

        $entry = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertNull($entry->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
    }

    public function test_deactivating_the_account_keeps_the_link_for_when_it_comes_back(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $account->delete();

        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);
    }
}
