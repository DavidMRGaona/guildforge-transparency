<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;
use Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages\ListAgendaProposals;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages\ListDocumentRequests;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Support\BoardAccountOptions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Notifications\AgendaItemProposedNotification;
use Modules\Transparency\Notifications\DocumentRequestedNotification;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A public name of nothing but spaces of any kind is none, as the core's PublicName::isMissing()
 * says: the panel and the notices to the board say so instead of leaving a gap, and the account is
 * never offered for a position on the board.
 */
final class BlankPublicNamesTest extends ModuleTestCase
{
    use BuildsMembers;
    use InteractsWithModulePanel;
    use SuggestsAgendaItems;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->registerOnAdminPanel([TransparencyDocumentResource::class, DocumentRequestResource::class, AgendaProposalResource::class]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blankNames(): iterable
    {
        yield 'ordinary spaces' => ['   '];
        yield 'a no-break space' => ["\u{A0}"];
        yield 'spaces of several kinds' => ["\t\u{A0}\u{3000} "];
    }

    #[DataProvider('blankNames')]
    public function test_the_lists_of_the_panel_say_there_is_no_public_name(string $blank): void
    {
        $member = $this->member(['name' => 'Ana Account', 'display_name' => $blank]);
        $this->request($member);
        $this->proposal($member);
        $this->actingAs($this->manager());

        foreach ([ListDocumentRequests::class, ListAgendaProposals::class] as $list) {
            Livewire::test($list)->assertSee('Socio sin nombre público')->assertDontSee('Ana Account');
        }
    }

    #[DataProvider('blankNames')]
    public function test_the_notices_to_the_board_speak_of_a_member(string $blank): void
    {
        $member = $this->member(['name' => 'Ana Account', 'display_name' => $blank]);
        $manager = $this->manager();

        foreach ([DocumentRequestedNotification::forRequest($this->request($member)), AgendaItemProposedNotification::forProposal($this->proposal($member))] as $notification) {
            $title = $notification->toSiteNotification($manager)->title;
            $this->assertStringContainsString('Un socio', $title);
            $this->assertStringNotContainsString('Ana Account', $title);
        }
    }

    #[DataProvider('blankNames')]
    public function test_the_account_is_not_offered_for_the_board(string $blank): void
    {
        $account = UserModel::factory()->create(['name' => 'Ana Account', 'display_name' => $blank]);
        $named = UserModel::factory()->create(['name' => 'Luis Account', 'display_name' => "Luis\u{A0}Pérez"]);
        $options = new BoardAccountOptions;

        $this->assertFalse($options->isOffered($account->id));
        $this->assertNull($options->label($account->id));
        $this->assertSame([$named->id => "Luis\u{A0}Pérez"], $options->search("\u{A0}"));
    }

    private function request(UserModel $member): DocumentRequestModel
    {
        return DocumentRequestModel::query()->findOrFail(
            app(DocumentRequestServiceInterface::class)->submit($member->id, 'Cuentas 2024', 'Revisarlas'),
        );
    }
}
