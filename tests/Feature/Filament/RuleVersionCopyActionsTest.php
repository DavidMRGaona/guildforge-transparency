<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\PrivateFileRefusal;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\RuleCopyRules;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\EditRuleVersion;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The certified copy from the edit page: uploaded as a PDF (replacing the one there was), opened,
 * and removed with a box to tick.
 */
final class RuleVersionCopyActionsTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        // No travel in time here: Livewire refuses temporary uploads it believes to be old
        $this->registerOnAdminPanel([RuleVersionResource::class]);
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
    }

    public function test_a_pdf_is_uploaded_and_then_replaced(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->assertActionHidden('removeCopy')
            ->assertActionHidden('downloadCopy')
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('copia-ORIGINAL.pdf', self::PDF)])
            ->assertHasNoActionErrors();

        $first = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;
        $this->assertStringStartsWith(RuleCopyRules::FOLDER, $first);
        $this->assertStringNotContainsString('ORIGINAL', $first);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->assertSee('PDF de')
            ->assertActionVisible('downloadCopy')
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('otra.pdf', self::PDF)])
            ->assertHasNoActionErrors();

        $this->assertNotSame($first, RuleVersionModel::query()->findOrFail($id)->copy_path);
        $this->assertSame([$first], $this->privateStore()->released);
    }

    public function test_anything_but_a_pdf_is_refused(): void
    {
        $id = $this->draft(RuleKind::Statutes);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('cuentas.csv', "a;b\n1;2\n")])
            ->assertHasActionErrors(['copy']);

        $this->assertNull(RuleVersionModel::query()->findOrFail($id)->copy_path);
    }

    public function test_the_copy_is_removed_with_the_box(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');
        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('copia.pdf', self::PDF)]);
        $path = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('removeCopy', ['confirmation' => false])
            ->assertHasActionErrors(['confirmation'])
            ->setActionData(['confirmation' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertNull(RuleVersionModel::query()->findOrFail($id)->copy_path);
        $this->assertSame([$path], $this->privateStore()->released);
    }

    public function test_a_store_that_refuses_is_said_in_a_notice(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->privateStore()->impersonating = true;

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('copia.pdf', self::PDF)])
            ->assertNotified((new PrivateFileRefusedException(PrivateFileRefusal::Impersonating))->userMessage());

        $this->assertNull(RuleVersionModel::query()->findOrFail($id)->copy_path);
    }

    public function test_the_panel_opens_the_copy(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');
        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('attachCopy', ['copy' => UploadedFile::fake()->createWithContent('copia.pdf', self::PDF)]);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('downloadCopy')
            ->assertFileDownloaded();
    }
}
