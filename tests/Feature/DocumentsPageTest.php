<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Impersonation\Services\ImpersonationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The published documents when they are many: the summary of the portal and `/transparencia/documentos`,
 * which searches, filters and cuts them into pages on the server.
 */
final class DocumentsPageTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;

    private const string PAGE = '/transparencia/documentos';

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->member();
    }

    public function test_up_to_ten_the_portal_lists_them_all(): void
    {
        $this->documents(10);
        $this->document(['status' => DocumentStatus::Draft->value]);

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page
            ->has('documents.0.documents', 10)
            ->missing('documentsSummary')
            ->missing('documentsUrl'));
    }

    public function test_from_eleven_on_it_sums_them_up(): void
    {
        $own = $this->ownType('Convenio', 'Convenios', byFiscalYear: true);
        $this->documents(9);
        $this->document(['title' => 'Convenio nuevo', 'type' => $own, 'fiscal_year' => 2020, 'document_date' => '2026-12-01']);
        $this->document(['title' => 'Cuentas', 'type' => 'annual_accounts', 'fiscal_year' => 2025, 'document_date' => '2026-11-01']);
        $this->document(['title' => 'Borrador', 'type' => 'budget', 'fiscal_year' => 2027, 'document_date' => '2026-12-20', 'status' => DocumentStatus::Draft->value]);

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page
            ->missing('documents')
            ->where('documentsUrl', self::PAGE)
            ->where('documentsSummary.total', 11)
            ->has('documentsSummary.latest', 5)
            // By the date of the document, whatever its fiscal year
            ->where('documentsSummary.latest.0.title', 'Convenio nuevo')
            ->where('documentsSummary.latest.0.type', 'Convenio')
            ->where('documentsSummary.latest.1.title', 'Cuentas')
            ->where('documentsSummary.latest.2.title', 'Acta 9')
            ->where('documentsSummary.types', [
                ['type' => 'minutes', 'label' => 'Actas de asamblea', 'count' => 9],
                ['type' => 'annual_accounts', 'label' => 'Cuentas anuales', 'count' => 1],
                ['type' => $own, 'label' => 'Convenios', 'count' => 1],
            ]));
    }

    public function test_the_day_of_the_block_counts_the_ones_it_does_not_show(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $this->documents(12);
        $this->travelTo('2026-12-10 10:00:00');
        $old = $this->document(['title' => 'Antigua', 'document_date' => '1999-01-01']);

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page->where('updates.documents', '2026-12-10'));

        $this->travelTo('2026-12-12 10:00:00');
        $old->update(['description' => 'Corregida']);
        $this->portal()->assertInertia(fn (Assert $page): Assert => $page->where('updates.documents', '2026-12-12'));
    }

    public function test_the_page_is_for_members_only_like_the_portal(): void
    {
        $this->get(self::PAGE)->assertRedirect(route('login'));

        $this->actingAs(UserModel::factory()->admin()->create())->get(self::PAGE)
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false));

        $this->actingAs($this->member)->get(self::PAGE)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Transparency/Documents', false)
                ->where('documents.total', 0)
                ->where('documents.pages', 1)
                ->where('documents.years', [])
                ->where('pageUrl', self::PAGE)
                ->where('portalUrl', '/transparencia'));
    }

    public function test_a_member_who_must_verify_the_email_does_not_open_it(): void
    {
        $settings = app(SettingsServiceInterface::class);
        $settings->set('auth_email_verification_required', '1');
        // Fixed here, not left to the migration: it stamps the time it ran
        $settings->set('email_verification_enforced_since', '2026-01-01T00:00:00+00:00');
        $member = $this->member(['email_verified_at' => null, 'created_at' => '2026-06-01 10:00:00']);

        $this->actingAs($member)->get(self::PAGE)->assertRedirect(route('verification.notice'));
    }

    /** What is seen is what the account impersonated would see, whoever is looking */
    #[TestWith([ImpersonationMode::ReadOnly])]
    #[TestWith([ImpersonationMode::Simulate])]
    public function test_somebody_impersonating_sees_what_the_account_would(ImpersonationMode $mode): void
    {
        $this->document(['title' => 'Un acta']);
        $admin = UserModel::factory()->admin()->create();

        $this->actingAs($admin);
        app(ImpersonationServiceInterface::class)->start($admin, $this->member, $mode);
        $this->get(self::PAGE)->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/Documents', false)->where('documents.total', 1));
    }

    #[TestWith([ImpersonationMode::ReadOnly])]
    #[TestWith([ImpersonationMode::Simulate])]
    public function test_impersonating_somebody_who_is_no_member_does_not_open_it(ImpersonationMode $mode): void
    {
        // The administrator is a member, the account is not
        $admin = UserModel::factory()->admin()->create();
        app(AuthorizationServiceInterface::class)->assignRole($admin, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        $this->actingAs($admin);
        app(ImpersonationServiceInterface::class)->start($admin, UserModel::factory()->create(), $mode);
        $this->get(self::PAGE)->assertForbidden();
    }

    public function test_the_requests_of_an_account_have_a_limit_of_their_own(): void
    {
        $this->actingAs($this->member);

        for ($i = 0; $i < TransparencyServiceProvider::DOCUMENT_LISTS_PER_MINUTE; $i++) {
            $this->get(self::PAGE)->assertOk();
        }

        $this->get(self::PAGE)->assertTooManyRequests()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Frame-Options');
        $this->get('/transparencia')->assertOk();
        $this->actingAs($this->member())->get(self::PAGE)->assertOk();

        $this->travel(61)->seconds();
        $this->actingAs($this->member)->get(self::PAGE)->assertOk();
    }

    public function test_with_the_block_hidden_the_page_leads_to_the_portal_and_the_downloads_go_on(): void
    {
        $document = $this->document();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: '', hidden: [PortalBlock::Documents]));

        // For now: the block may be shown again, so no browser keeps it
        $this->actingAs($this->member)->get(self::PAGE.'?tipo=minutes&anio=2026')
            ->assertStatus(302)
            ->assertRedirect('/transparencia')
            ->assertSessionMissing('error')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/transparencia')->assertOk();
        $this->get(self::PAGE.'/'.$document->id)->assertOk();

        // Who may not read the portal learns nothing of its settings
        $this->actingAs(UserModel::factory()->create())->get(self::PAGE)->assertForbidden();
    }

    public function test_they_come_twenty_a_page_newest_first_and_by_year(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->document(['title' => 'Acta '.$i, 'document_date' => sprintf('2025-%02d-%02d', intdiv($i, 28) + 1, $i % 28 + 1)]);
        }
        // Under its fiscal year, not under the one of its date
        $this->document(['title' => 'Presupuesto', 'type' => 'budget', 'fiscal_year' => 2027, 'document_date' => '2026-12-01']);
        $this->document(['title' => 'Cuentas', 'type' => 'annual_accounts', 'fiscal_year' => 2025, 'document_date' => '2026-03-01']);

        $first = $this->found();
        $this->assertSame([27, 1, 2], [$first['total'], $first['page'], $first['pages']]);
        $this->assertSame([2027, 2025], array_column($first['years'], 'year'));
        $this->assertSame(['Presupuesto'], array_column($first['years'][0]['documents'], 'title'));
        $this->assertSame(['Cuentas', 'Acta 25', 'Acta 24'], array_slice(array_column($first['years'][1]['documents'], 'title'), 0, 3));
        $this->assertSame('Presupuesto', $first['years'][0]['documents'][0]['type']);

        $second = $this->found(['pagina' => '2']);
        $this->assertSame([2025], array_column($second['years'], 'year'));
        $titles = [...$this->titles($first), ...$this->titles($second)];
        $this->assertCount(27, array_unique($titles));

        // After the last there is the last
        foreach (['3', '99999999999999999999999'] as $page) {
            $this->assertSame($second, $this->found(['pagina' => $page]));
        }
    }

    public function test_several_of_the_same_day_are_never_repeated_nor_lost_between_pages(): void
    {
        for ($i = 0; $i < 45; $i++) {
            $this->document(['title' => 'Igual', 'created_at' => '2026-01-01 00:00:00']);
        }

        $ids = [];
        foreach (['1', '2', '3'] as $page) {
            foreach ($this->found(['pagina' => $page])['years'] as $year) {
                $ids = [...$ids, ...array_column($year['documents'], 'id')];
            }
        }
        $this->assertCount(45, array_unique($ids));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function searches(): iterable
    {
        yield 'without accents nor capitals' => ['REUNION peñaranda', ['Reunión en Peñaranda']];
        yield 'with accents where there are none' => ['pólïza', ['Poliza del local']];
        yield 'in the description' => ['jardineria', ['Convenio']];
        yield 'words in any order and place' => ['jardinería convenio', ['Convenio']];
        yield 'part of a word' => ['peñar', ['Reunión en Peñaranda']];
        yield 'every word is needed' => ['reunion convenio', []];
        yield 'signs of a pattern are only signs' => ['100%', ['Descuento del 100%']];
        yield 'an underscore too' => ['_', []];
        yield 'n for ñ' => ['PENARANDA', ['Reunión en Peñaranda']];
        yield 'u for ü' => ['PINGUINO', ['Torneo del Pingüino 🎲']];
        yield 'ü for u' => ['reünion', ['Reunión en Peñaranda']];
        yield 'an accent written apart' => ["reunio\u{301}n", ['Reunión en Peñaranda']];
        yield 'an accent written apart in the title' => ['comisión', ["Comisio\u{301}n de rol"]];
        yield 'a drawing is looked for as it is' => ['🎲', ['Torneo del Pingüino 🎲']];
        yield 'one no document has' => ['🐉', []];
        yield 'beside a word too' => ['reunion 🐉', []];
        yield 'within a word too' => ['reunion🐉', []];
        yield 'letters without a Latin one' => ['漢字', []];
        yield 'a wide digit is a digit' => ['1０0%', ['Descuento del 100%']];
        yield 'signs alone' => ['¿¡', []];
        yield 'blanks look for nothing' => ["  \u{200B} ", ['Descuento del 100%', 'Convenio', 'Poliza del local', 'Reunión en Peñaranda', 'Torneo del Pingüino 🎲', "Comisio\u{301}n de rol"]];
    }

    /**
     * @param  list<string>  $titles
     */
    #[DataProvider('searches')]
    public function test_the_search_leaves_out_capitals_and_accents(string $text, array $titles): void
    {
        $this->document(['title' => 'Reunión en Peñaranda', 'document_date' => '2026-01-01']);
        $this->document(['title' => 'Poliza del local', 'document_date' => '2026-02-01']);
        $this->document(['title' => 'Convenio', 'description' => 'Con la escuela de JARDINERÍA', 'document_date' => '2026-03-01']);
        $this->document(['title' => 'Descuento del 100%', 'document_date' => '2026-04-01']);
        $this->document(['title' => 'Torneo del Pingüino 🎲', 'document_date' => '2025-12-01']);
        $this->document(['title' => "Comisio\u{301}n de rol", 'document_date' => '2025-11-01']);
        $this->document(['title' => 'Reunión en Peñaranda (borrador)', 'status' => DocumentStatus::Draft->value]);

        $found = $this->found(['buscar' => $text]);

        $this->assertSame($titles, $this->titles($found));
        $this->assertSame(count($titles), $found['total']);
    }

    public function test_the_filters_combine_and_offer_only_what_is_published(): void
    {
        $own = $this->ownType('Convenio', 'Convenios');
        $drafts = $this->ownType('Secreto', 'Secretos');
        $this->document(['title' => 'Marzo', 'document_date' => '2026-03-01']);
        $this->document(['title' => 'Marzo viejo', 'document_date' => '2025-03-01']);
        $this->document(['title' => 'Marzo de otro tipo', 'type' => $own, 'document_date' => '2025-03-01']);
        $this->document(['title' => 'Oculto', 'type' => $drafts, 'document_date' => '1990-01-01', 'status' => DocumentStatus::Draft->value]);

        $found = $this->found(['buscar' => 'marzo', 'tipo' => 'minutes', 'anio' => '2025']);
        $this->assertSame(['Marzo viejo'], $this->titles($found));
        $this->assertSame(['marzo', 'minutes', 2025], [$found['filters']['text'], $found['filters']['type'], $found['filters']['year']]);
        // What can be chosen does not depend on what is chosen
        $this->assertSame([['type' => 'minutes', 'label' => 'Actas de asamblea', 'count' => 2], ['type' => $own, 'label' => 'Convenios', 'count' => 1]], $found['filters']['types']);
        $this->assertSame([2026, 2025], $found['filters']['years']);

        $response = $this->actingAs($this->member)->get(self::PAGE.'?'.http_build_query(['tipo' => $drafts, 'anio' => '1990']));
        $this->assertStringNotContainsString('Secreto', (string) $response->assertOk()->getContent());
    }

    public function test_a_type_out_of_use_or_renamed_is_still_a_filter(): void
    {
        $own = $this->ownType();
        $this->document(['title' => 'Una', 'type' => $own]);
        $types = app(DocumentTypeServiceInterface::class);
        $types->update($own, DocumentTypeDataDTO::fromInput('Acta de grupo', 'Actas de grupos', false));
        $types->stopUsing($own);

        $found = $this->found(['tipo' => $own]);
        $this->assertSame(['Una'], $this->titles($found));
        $this->assertSame('Actas de grupos', $found['filters']['types'][0]['label']);
    }

    public function test_those_of_an_unknown_type_are_among_the_other_ones(): void
    {
        $this->document(['title' => 'Otro', 'type' => 'other']);
        $this->document(['title' => 'Sin tipo', 'type' => 'own_lost']);
        $this->document();

        $found = $this->found(['tipo' => 'other']);
        $this->assertEqualsCanonicalizing(['Otro', 'Sin tipo'], $this->titles($found));
        $this->assertSame(2, $found['filters']['types'][1]['count']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function nonsense(): iterable
    {
        yield 'lists' => [['buscar' => ['a'], 'tipo' => ['b'], 'anio' => ['c'], 'pagina' => ['d']]];
        yield 'an unknown type' => [['tipo' => 'own_nothing']];
        yield 'a year without documents' => [['anio' => '1990']];
        yield 'not a year' => [['anio' => "2026' or 1=1"]];
        yield 'not a page' => [['pagina' => '-1']];
        yield 'page zero' => [['pagina' => '0']];
        yield 'bytes that are no text' => [['buscar' => "\xC3\x28"]];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('nonsense')]
    public function test_what_makes_no_sense_in_the_address_is_no_error(array $query): void
    {
        $this->document();

        $found = $this->found($query);
        $this->assertSame(1, $found['page']);
        $this->assertNull($found['filters']['type']);
        $this->assertNull($found['filters']['year']);
    }

    public function test_only_the_first_hundred_characters_are_looked_for(): void
    {
        $this->document(['title' => str_repeat('a', 200)]);

        $found = $this->found(['buscar' => str_repeat('a', 300)]);
        $this->assertSame(1, $found['total']);
        $this->assertSame(100, Str::length($found['filters']['text']));
    }

    public function test_hundreds_of_documents_take_no_more_queries_nor_much_more_weight(): void
    {
        $this->documents(25);
        [$fewQueries, $fewBytes] = $this->costOf(self::PAGE);
        [$portalQueries, $portalBytes] = $this->costOf('/transparencia');
        $this->documents(300);

        [$queries, $bytes] = $this->costOf(self::PAGE);
        $this->assertSame($fewQueries, $queries);
        $this->assertLessThan($fewBytes * 1.1, $bytes);

        [$queries, $bytes] = $this->costOf('/transparencia');
        $this->assertSame($portalQueries, $queries);
        $this->assertLessThan($portalBytes * 1.1, $bytes);
    }

    /**
     * @return array{int, int} queries on the documents and bytes of the answer
     */
    private function costOf(string $address): array
    {
        $this->actingAs($this->member);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $content = (string) $this->get($address)->assertOk()->getContent();
        $queries = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'transparency_document'));
        DB::disableQueryLog();

        return [count($queries), strlen($content)];
    }

    /**
     * Minutes numbered from the oldest to the newest, all of 2026
     */
    private function documents(int $howMany): void
    {
        for ($i = 1; $i <= $howMany; $i++) {
            $this->document(['title' => 'Acta '.$i, 'document_date' => sprintf('2026-01-%02d', min($i, 31))]);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function portal(): TestResponse
    {
        return $this->actingAs($this->member)->get('/transparencia')->assertOk();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{total: int, page: int, pages: int, years: list<array{year: int, documents: list<array{id: string, title: string, type: string}>}>, filters: array{text: string, type: string|null, year: int|null, types: list<array{type: string, label: string, count: int}>, years: list<int>}}
     */
    private function found(array $query = []): array
    {
        $response = $this->actingAs($this->member)->get(self::PAGE.($query === [] ? '' : '?'.http_build_query($query)))->assertOk();
        $found = [];
        $response->assertInertia(function (Assert $page) use (&$found): void {
            $found = $page->toArray()['props']['documents'];
        });

        /** @var array{total: int, page: int, pages: int, years: list<array{year: int, documents: list<array{id: string, title: string, type: string}>}>, filters: array{text: string, type: string|null, year: int|null, types: list<array{type: string, label: string, count: int}>, years: list<int>}} $found */
        return $found;
    }

    /**
     * @param  array{years: list<array{year: int, documents: list<array{id: string, title: string, type: string}>}>, ...}  $found
     * @return list<string>
     */
    private function titles(array $found): array
    {
        return array_merge(...array_map(static fn (array $year): array => array_column($year['documents'], 'title'), $found['years']));
    }
}
