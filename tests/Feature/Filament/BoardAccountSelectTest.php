<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Filament\Support\BoardAccountOptions;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The account selector of a board entry finds people by their public name and nothing else: never
 * by email or account name, and never bots, deactivated or anonymized accounts.
 */
final class BoardAccountSelectTest extends ModuleTestCase
{
    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_it_searches_by_public_name_ignoring_capitals_and_labels_with_it(): void
    {
        $ana = UserModel::factory()->create(['display_name' => 'Ana Pública', 'name' => 'Cuenta A', 'email' => 'a@example.org']);
        UserModel::factory()->create(['display_name' => 'Berta Otra', 'name' => 'Cuenta B', 'email' => 'b@example.org']);

        $found = (new BoardAccountOptions)->search('ana pú');

        $this->assertSame([$ana->id => 'Ana Pública'], $found);
        $this->assertSame('Ana Pública', (new BoardAccountOptions)->label($ana->id));
    }

    public function test_it_never_searches_the_account_name_or_the_email(): void
    {
        UserModel::factory()->create(['display_name' => 'Ana Pública', 'name' => 'Nombre Secreto', 'email' => 'oculto@example.org']);

        $options = new BoardAccountOptions;

        $this->assertSame([], $options->search('Secreto'));
        $this->assertSame([], $options->search('oculto'));
        $this->assertSame([], $options->search('example.org'));
    }

    public function test_it_leaves_out_bots_deactivated_and_anonymized_accounts(): void
    {
        $ok = UserModel::factory()->create(['display_name' => 'Persona Normal']);
        $bot = UserModel::factory()->create(['display_name' => 'Persona Bot']);
        UserModel::query()->withBots()->whereKey($bot->id)->update(['bot_key' => 'transparency.test']);
        $deactivated = UserModel::factory()->create(['display_name' => 'Persona Baja']);
        $deactivated->delete();
        $anonymized = UserModel::factory()->create(['display_name' => 'Persona Anónima']);
        app(UserServiceInterface::class)->anonymize($anonymized->id);
        $withoutName = UserModel::factory()->create(['display_name' => null]);

        $options = new BoardAccountOptions;

        $this->assertSame([$ok->id => 'Persona Normal'], $options->search('Persona'));
        $this->assertTrue($options->isOffered($ok->id));
        foreach ([$bot, $deactivated, $anonymized, $withoutName] as $left) {
            $this->assertFalse($options->isOffered($left->id));
            $this->assertNull($options->label($left->id));
        }
        $this->assertFalse($options->isOffered('not-a-uuid'));
    }

    public function test_it_treats_wildcards_in_the_search_as_text(): void
    {
        UserModel::factory()->create(['display_name' => 'Ana Pública']);

        $this->assertSame([], (new BoardAccountOptions)->search('%'));
        $this->assertSame([], (new BoardAccountOptions)->search('_'));
    }

    public function test_it_offers_a_limited_number_of_results(): void
    {
        UserModel::factory()->count(BoardAccountOptions::LIMIT + 5)->sequence(fn ($s) => ['display_name' => 'Socio '.$s->index])->create();

        $this->assertCount(BoardAccountOptions::LIMIT, (new BoardAccountOptions)->search('Socio'));
    }
}
