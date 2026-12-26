<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Services\SettingsServiceInterface;
use Database\Seeders\LegalSettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Datos de la asociación» in `/transparencia`: name, tax id, registry and address from the site's
 * legal texts, the rest from the module's settings. What is empty, or still the example the core
 * ships, is not shown; with nothing at all there is no block.
 */
final class AssociationFactsPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_the_facts_come_from_the_legal_texts_and_the_module_settings(): void
    {
        $this->legal([
            'legal_entity_name' => 'Asociación Lúdica de Ejemplo',
            'legal_entity_cif' => 'G12345678',
            'legal_entity_address' => 'Plaza Mayor, 2, Villaejemplo',
            'legal_entity_registry' => 'Registro autonómico, número 1234',
        ]);
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            foundedOn: '1998-04-23',
            scope: 'Autonómico',
            purposes: 'Más en https://example.org/fines',
            boardPay: BoardPay::Unpaid,
        ));

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('association', [
                'name' => 'Asociación Lúdica de Ejemplo',
                'taxId' => 'G12345678',
                'registry' => 'Registro autonómico, número 1234',
                'address' => 'Plaza Mayor, 2, Villaejemplo',
                'foundedOn' => '1998-04-23',
                'scope' => 'Autonómico',
                'purposes' => [[
                    ['text' => 'Más en ', 'href' => null],
                    ['text' => 'https://example.org/fines', 'href' => 'https://example.org/fines'],
                ]],
                'boardPay' => 'unpaid',
            ]));
    }

    public function test_an_empty_fact_is_left_empty(): void
    {
        $this->legal(['legal_entity_name' => 'Asociación Lúdica de Ejemplo', 'legal_entity_cif' => '   ']);

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('association.name', 'Asociación Lúdica de Ejemplo')
            ->where('association.taxId', null)
            ->where('association.address', null)
            ->where('association.foundedOn', null)
            ->where('association.purposes', [])
            ->where('association.boardPay', null));
    }

    public function test_without_any_fact_there_is_no_block(): void
    {
        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('association')->missing('updates.association'));
    }

    /**
     * Read from the core's own seeder, so a change of its examples shows up here.
     */
    public function test_the_examples_the_core_ships_are_never_shown_as_real_facts(): void
    {
        $this->seed(LegalSettingsSeeder::class);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('association'));

        // Only what is still an example is left out
        $this->legal(['legal_entity_name' => 'Asociación Lúdica de Ejemplo']);

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('association.name', 'Asociación Lúdica de Ejemplo')
            ->where('association.taxId', null)
            ->where('association.registry', null)
            ->where('association.address', null));
    }

    /**
     * A site keeps the example it was installed with: the core has changed that text since.
     */
    #[TestWith(['Inscrita en el Registro de Asociaciones con el número 000000'])]
    #[TestWith(['Inscrita en el Registro de Asociaciones de Ejemplo con el número 000000'])]
    public function test_the_example_of_the_register_is_known_whenever_the_site_was_installed(string $example): void
    {
        $this->legal(['legal_entity_name' => 'Asociación Lúdica de Ejemplo', 'legal_entity_registry' => $example]);

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('association.name', 'Asociación Lúdica de Ejemplo')
            ->where('association.registry', null));
    }

    /**
     * @param  array<string, string>  $settings
     */
    private function legal(array $settings): void
    {
        foreach ($settings as $key => $value) {
            app(SettingsServiceInterface::class)->set($key, $value);
        }
    }
}
