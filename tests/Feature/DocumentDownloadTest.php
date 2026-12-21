<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Domain\PrivateFiles\PrivateFileKind;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * `/transparencia/documentos/{document}`: only current members download, only published documents,
 * and the site hands the file over itself, so the browser never sees an address of the store.
 */
final class DocumentDownloadTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";

    public function test_a_member_opens_a_published_pdf_in_the_browser(): void
    {
        $document = $this->document(['title' => 'Acta de la asamblea de marzo'], PrivateFileKind::Pdf, self::PDF);

        $response = $this->actingAs($this->member())->get($this->url($document->id));

        $response->assertOk();
        $this->assertSame(self::PDF, $response->streamedContent());
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('inline; filename="Acta de la asamblea de marzo.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        // Handed over by the site: never sent elsewhere, and nothing names the store
        $this->assertFalse($response->headers->has('Location'));
        $headers = $response->headers->all();
        unset($headers['content-security-policy']);
        $this->assertStringNotContainsStringIgnoringCase('cloudinary', (string) json_encode($headers));
    }

    public function test_a_spreadsheet_is_saved_with_a_name_from_the_title(): void
    {
        $document = $this->document(['title' => 'Cuentas: año 2025'], PrivateFileKind::Csv, "concepto;importe\ncuotas;100\n");

        $response = $this->actingAs($this->member())->get($this->url($document->id));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringStartsWith('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString("filename*=utf-8''Cuentas-%20a%C3%B1o%202025.csv", (string) $response->headers->get('Content-Disposition'));
    }

    public function test_a_visitor_is_sent_to_sign_in(): void
    {
        $document = $this->document();

        $this->get($this->url($document->id))->assertRedirect(route('login'));
    }

    public function test_an_account_that_is_not_a_member_gets_the_members_only_page(): void
    {
        $document = $this->document();

        $this->actingAs(UserModel::factory()->create())->get($this->url($document->id))
            ->assertForbidden()
            ->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);

        // Managing the archive opens it in the panel, never here
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]))->get($this->url($document->id))->assertForbidden();
    }

    public function test_a_draft_a_missing_document_and_a_malformed_id_answer_the_very_same_404(): void
    {
        $draft = $this->document(['status' => DocumentStatus::Draft->value]);
        $member = $this->member();

        $answers = array_map(
            fn (string $id): TestResponse => $this->actingAs($member)->get($this->url($id)),
            [$draft->id, '0195f0c8-0000-7000-8000-000000000000', 'not-a-uuid', '%3Cscript%3E', strtoupper($draft->id)],
        );

        foreach ($answers as $answer) {
            $answer->assertNotFound();
            $answer->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
            $this->assertSame($answers[0]->getContent(), $answer->getContent());
            $this->assertSame($answers[0]->headers->get('Content-Type'), $answer->headers->get('Content-Type'));
        }
    }

    public function test_a_former_member_loses_the_download_on_the_next_request(): void
    {
        $document = $this->document();
        $member = $this->member();
        $this->actingAs($member)->get($this->url($document->id))->assertOk();

        app(AuthorizationServiceInterface::class)->removeRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        $this->actingAs($member->refresh())->get($this->url($document->id))->assertForbidden();
    }

    public function test_a_store_that_fails_answers_a_503_page_of_the_module_without_its_reason(): void
    {
        $log = Log::spy();
        $document = $this->document();
        $this->privateStore()->unavailable = true;

        $response = $this->actingAs($this->member())->get($this->url($document->id));

        $response->assertStatus(503);
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/DocumentUnavailable', false)
            ->where('seo.robots', 'noindex, nofollow'));
        $this->assertStringNotContainsString('test store unavailable', (string) $response->getContent());
        $log->shouldHaveReceived('warning')
            ->with('Transparency document could not be read from the private store', Mockery::on(
                static fn (array $context): bool => $context === ['document_id' => $document->id, 'exception' => PrivateFileUnavailableException::class],
            ))
            ->once();
    }

    public function test_downloads_are_limited_per_account(): void
    {
        $document = $this->document();
        $member = $this->member();

        for ($i = 0; $i < TransparencyServiceProvider::DOWNLOADS_PER_MINUTE; $i++) {
            $this->actingAs($member)->get($this->url($document->id))->assertOk();
        }

        $this->actingAs($member)->get($this->url($document->id))
            ->assertTooManyRequests()
            ->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);

        // Another member keeps their own allowance
        $this->actingAs($this->member())->get($this->url($document->id))->assertOk();
    }

    private function url(string $id): string
    {
        return '/transparencia/documentos/'.$id;
    }
}
