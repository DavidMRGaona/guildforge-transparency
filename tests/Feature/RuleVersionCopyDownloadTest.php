<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * `/transparencia/normas/{version}/copia`: the PDF of a published version's certified copy, for
 * current members only, handed over by the site like the archive's documents. Neither a draft's
 * copy nor whatever a proposal kept from its draft is served: both answer the same 404 as what
 * does not exist.
 */
final class RuleVersionCopyDownloadTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
    }

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_a_member_opens_the_copy_of_a_published_version(): void
    {
        $id = $this->withCopy($this->inForce(RuleKind::Statutes, '2026-05-01', name: 'Estatutos de 2026'), 'vigente');

        $response = $this->actingAs($this->member())->get($this->url($id));

        $response->assertOk();
        $this->assertStringContainsString('vigente', (string) $response->streamedContent());
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('inline; filename="Estatutos - Estatutos de 2026.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->assertFalse($response->headers->has('Location'));
    }

    public function test_repealed_versions_serve_theirs_too(): void
    {
        $this->actingAs($this->member())->get($this->url($this->withCopy($this->repealed(RuleKind::Statutes, '2005-03-01', '2020-06-01'))))->assertOk();
    }

    public function test_an_id_written_in_capitals_opens_the_same_copy(): void
    {
        $id = $this->withCopy($this->inForce(RuleKind::Statutes, '2026-05-01'), 'vigente');

        $response = $this->actingAs($this->member())->get($this->url(strtoupper($id)));

        $response->assertOk();
        $this->assertStringContainsString('vigente', (string) $response->streamedContent());
    }

    public function test_a_draft_a_version_without_copy_and_anything_else_answer_the_very_same_404(): void
    {
        $member = $this->member();
        $draft = $this->withCopy($this->draft(RuleKind::Statutes));
        $withoutCopy = $this->inForce(RuleKind::InternalRules, '2026-01-01');
        $proposal = $this->withCopy($this->draft(RuleKind::InternalRules));
        app(RuleVersionServiceInterface::class)->propose($proposal, new DateTimeImmutable('2027-04-20'));

        $answers = array_map(
            fn (string $id): TestResponse => $this->actingAs($member)->get($this->url($id)),
            [$draft, $withoutCopy, $proposal, '0195f0c8-0000-7000-8000-000000000000', 'not-a-uuid', strtoupper($draft)],
        );

        foreach ($answers as $answer) {
            $answer->assertNotFound();
            $answer->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
            $this->assertSame($answers[0]->getContent(), $answer->getContent());
        }
    }

    public function test_only_members_open_it(): void
    {
        $id = $this->withCopy($this->inForce(RuleKind::Statutes, '2026-05-01'));

        $this->get($this->url($id))->assertRedirect(route('login'));
        $this->actingAs(UserModel::factory()->create())->get($this->url($id))->assertForbidden();
    }

    public function test_a_store_that_fails_answers_the_modules_503_page_without_its_reason(): void
    {
        $log = Log::spy();
        $id = $this->withCopy($this->inForce(RuleKind::Statutes, '2026-05-01'));
        $this->privateStore()->unavailable = true;

        $response = $this->actingAs($this->member())->get($this->url($id));

        $response->assertStatus(503);
        $response->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/DocumentUnavailable', false));
        $log->shouldHaveReceived('warning')
            ->with('Transparency rules copy could not be read from the private store', Mockery::on(
                static fn (array $context): bool => $context === ['rule_version_id' => $id, 'exception' => PrivateFileUnavailableException::class],
            ))
            ->once();
    }

    public function test_the_pages_link_the_copy_only_when_there_is_one(): void
    {
        $inForce = $this->withCopy($this->inForce(RuleKind::Statutes, '2026-05-01'));
        // A proposal that kept the copy it got as a draft: not approved, so not linked
        $proposal = $this->withCopy($this->draft(RuleKind::Statutes));
        app(RuleVersionServiceInterface::class)->propose($proposal, new DateTimeImmutable('2027-04-20'));
        $member = $this->member();

        $this->actingAs($member)->get('/transparencia/estatutos')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.current.copyUrl', $this->url($inForce))
                ->where('book.versions.1.id', $proposal)
                ->where('book.versions.1.copyUrl', null));

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('rules.0.inForce.copyUrl', $this->url($inForce))
                ->where('rules.1.inForce', null));
    }

    private function withCopy(string $id, string $body = 'copia'): string
    {
        app(RuleVersionServiceInterface::class)->attachCopy($id, $this->pdfFixture($body));

        return $id;
    }

    private function url(string $id): string
    {
        return '/transparencia/normas/'.$id.'/copia';
    }
}
