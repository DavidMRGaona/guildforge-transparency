<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * On a computer several people use, going back after signing out shows nothing a member read: the
 * browser keeps neither the page nor, in the clear, what it was drawn with. Whoever is not a member
 * gets the pages that are public as before.
 */
final class BrowserHistoryTest extends ModuleTestCase
{
    use CreatesRuleVersions;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->inForce(RuleKind::InternalRules, '2021-05-01');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            introduction: 'Hola',
            public: [PortalBlock::Introduction, PortalBlock::Statutes, PortalBlock::InternalRules],
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function membersPages(): iterable
    {
        yield 'the portal' => ['/transparencia'];
        yield 'the documents' => ['/transparencia/documentos'];
        yield 'the statutes' => ['/transparencia/estatutos'];
        yield 'the internal rules' => ['/transparencia/normas-de-regimen-interno'];
    }

    #[DataProvider('membersPages')]
    public function test_the_browser_keeps_no_page_a_member_read(string $page): void
    {
        $this->lookAs('member');

        $response = $this->get($page)->assertOk();

        $this->assertTrue($this->isEncrypted($response));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    #[DataProvider('outsiders')]
    public function test_public_pages_go_to_everybody_else_as_any_other_of_the_site(string $who): void
    {
        $this->lookAs($who);

        foreach (['/transparencia', '/transparencia/estatutos', '/transparencia/normas-de-regimen-interno'] as $page) {
            $response = $this->get($page)->assertOk();

            $this->assertFalse($this->isEncrypted($response), $page);
            $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'), $page);
        }
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function isEncrypted(TestResponse $response): bool
    {
        return ($response->inertiaPage()['encryptHistory'] ?? false) === true;
    }
}
