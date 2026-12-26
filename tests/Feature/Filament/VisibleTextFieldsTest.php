<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Filament\Resources\BaseResource;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\CreateAssembly;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\CreateBoardMember;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\CreateRuleVersion;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A text made only of characters that draw nothing would be kept and shown as a blank line: every
 * text field of the module refuses it, and says so at the field.
 */
final class VisibleTextFieldsTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use InteractsWithModulePanel;

    /** Written as text, but read as a number, an amount, an address or a whole rule book, which refuse it their own way */
    private const array NOT_PLAIN_TEXT = ['year', 'awarded_cents', 'received_cents', 'returned_cents', 'sort', 'fiscal_year', 'online_url', 'source_text'];

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([
            TransparencyDocumentResource::class,
            RuleVersionResource::class,
            BoardMemberResource::class,
            AssemblyResource::class,
            GrantResource::class,
        ], [TransparencySettings::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    /**
     * @return array<string, array{class-string<Page>, string}>
     */
    public static function fields(): array
    {
        return [
            'who gives a grant' => [CreateGrant::class, 'grantor'],
            'purpose of a grant' => [CreateGrant::class, 'purpose'],
            'position of the board' => [CreateBoardMember::class, 'position'],
            'name of the board' => [CreateBoardMember::class, 'display_name'],
            'title of a document' => [CreateTransparencyDocument::class, 'title'],
            'description of a document' => [CreateTransparencyDocument::class, 'description'],
            'name of a version of the rules' => [CreateRuleVersion::class, 'name'],
            'place of an assembly' => [CreateAssembly::class, 'place'],
        ];
    }

    /**
     * @param  class-string<Page>  $page
     */
    #[DataProvider('fields')]
    public function test_a_text_with_nothing_to_see_is_refused_at_its_field(string $page, string $field): void
    {
        foreach (["\u{FE0F}", "\u{0301}", "\u{200B}\u{2060}", "\u{00A0}\u{FE0F}", "\u{3164}", "\u{115F}\u{1160}", "\u{FFA0}", "\u{2800}", "\u{2065}\u{FFF0}"] as $invisible) {
            $form = Livewire::test($page)->fillForm([$field => $invisible])->call('create');

            // The first one is what the field shows
            $this->assertSame(__('transparency::messages.nothing_to_see'), $form->errors()->first('data.'.$field));
        }
    }

    /**
     * @param  class-string<Page>  $page
     */
    #[DataProvider('fields')]
    public function test_marks_that_join_something_to_see_stay(string $page, string $field): void
    {
        Livewire::test($page)
            ->fillForm([$field => "Jose\u{0301} \u{2764}\u{FE0F}"])
            ->call('create')
            ->assertHasNoFormErrors([$field]);
    }

    public function test_the_settings_refuse_it_too_and_keep_what_there_was(): void
    {
        foreach (['introduction', 'association_scope', 'association_purposes'] as $field) {
            Livewire::test(TransparencySettings::class)
                ->fillForm([$field => 'Un texto'])
                ->call('save')
                ->assertHasNoFormErrors();
            Livewire::test(TransparencySettings::class)
                ->fillForm([$field => "\u{FE0F}"])
                ->call('save')
                ->assertHasFormErrors([$field => __('transparency::messages.nothing_to_see')]);

            $this->assertSame('Un texto', app(PortalSettingsInterface::class)->current()->toSettings()[$field]);
        }
    }

    public function test_a_field_left_empty_is_still_only_empty(): void
    {
        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => '', 'association_scope' => '   ', 'association_purposes' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(CreateTransparencyDocument::class)
            ->fillForm(['title' => '', 'description' => '  '])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required'])
            ->assertHasNoFormErrors(['description']);
    }

    /**
     * A text field added later without the rule is caught here
     */
    public function test_every_text_field_has_the_rule(): void
    {
        $checked = 0;

        foreach ($this->everyPageWithAForm() as $page) {
            $instance = Livewire::test($page)->instance();
            $this->assertInstanceOf(Page::class, $instance);

            foreach ($instance->getSchema('form')?->getFlatFields(withHidden: true) ?? [] as $field) {
                if ((! $field instanceof TextInput && ! $field instanceof Textarea) || in_array($field->getName(), self::NOT_PLAIN_TEXT, true)) {
                    continue;
                }

                $this->assertTrue($this->hasTheRule($field), $page.' → '.$field->getName());
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(11, $checked);
    }

    /**
     * Where the core finds them: the resources in their folder that create records, and the pages the module registers
     *
     * @return list<string>
     */
    private function everyPageWithAForm(): array
    {
        $pages = new TransparencyServiceProvider($this->app)->registerFilamentPages();

        foreach (glob(dirname(__DIR__, 3).'/src/Filament/Resources/*Resource.php') ?: [] as $file) {
            /** @var class-string<BaseResource> $resource */
            $resource = 'Modules\\Transparency\\Filament\\Resources\\'.basename($file, '.php');
            $create = $resource::getPages()['create'] ?? null;

            if ($create !== null) {
                $pages[] = $create->getPage();
            }
        }

        return array_values($pages);
    }

    private function hasTheRule(Field $field): bool
    {
        return array_any($field->getValidationRules(), static fn (mixed $rule): bool => $rule instanceof VisibleTextRule);
    }
}
