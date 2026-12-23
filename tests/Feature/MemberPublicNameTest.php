<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Http\Middleware\EnsurePublicNameIsChosen;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The site asks an account without a public name for one before it acts as itself. The pages that
 * may be public carry no `auth`, so the portal asks its members there: otherwise one would write to
 * the board and lose the text when sending it.
 */
final class MemberPublicNameTest extends ModuleTestCase
{
    use CreatesRuleVersions;
    use LooksAsReaders;

    private const string SEARCH = '/transparencia/normas/buscar?q=cuotas';

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'the portal' => ['/transparencia'];
        yield 'the statutes' => ['/transparencia/estatutos'];
        yield 'the internal rules' => ['/transparencia/normas-de-regimen-interno'];
        yield 'the documents' => ['/transparencia/documentos'];
    }

    #[DataProvider('pages')]
    public function test_a_member_without_a_public_name_chooses_one_and_comes_back(string $page): void
    {
        $this->publishTheRules();
        $member = $this->member(['display_name' => null]);
        $this->actingAs($member);

        $this->get($page)->assertRedirect(route('public-name.show'));
        $this->post(route('public-name.store'), ['display_name' => 'Ana'])->assertRedirect(url($page));
        $member->refresh();

        $this->get($page)->assertOk();
    }

    public function test_the_search_tells_them_as_the_rest_of_the_site_does(): void
    {
        $this->actingAs($this->member(['display_name' => null]));

        $this->getJson(self::SEARCH)
            ->assertForbidden()
            ->assertJsonPath('error', EnsurePublicNameIsChosen::JSON_ERROR_CODE)
            ->assertHeader(EnsurePublicNameIsChosen::JSON_ERROR_HEADER, '1');
    }

    public function test_an_account_that_is_not_a_member_reads_what_is_public_without_being_asked(): void
    {
        $this->publishTheRules();
        $this->actingAs(UserModel::factory()->create(['display_name' => null]));

        foreach (['/transparencia', '/transparencia/estatutos', '/transparencia/normas-de-regimen-interno'] as $page) {
            $this->get($page)->assertOk();
        }

        $this->getJson(self::SEARCH)->assertOk();
    }

    /** Whoever looks must not choose for the account */
    public function test_an_administrator_looking_as_that_member_is_not_asked(): void
    {
        $this->impersonated($this->member(['display_name' => null]));

        $this->get('/transparencia')->assertOk();
    }

    private function publishTheRules(): void
    {
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->inForce(RuleKind::InternalRules, '2021-05-01');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Statutes, PortalBlock::InternalRules]));
    }
}
