<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * What the site's legal texts already say about the association, kept in the core's settings
 * («Páginas legales»). The portal shows it from there: nobody writes it twice.
 */
enum LegalFact: string
{
    case Name = 'name';

    case TaxId = 'tax_id';

    case Registry = 'registry';

    case Address = 'address';

    /** The core's setting that holds it */
    public function settingKey(): string
    {
        return match ($this) {
            self::Name => 'legal_entity_name',
            self::TaxId => 'legal_entity_cif',
            self::Registry => 'legal_entity_registry',
            self::Address => 'legal_entity_address',
        };
    }

    /**
     * The examples a new installation comes with (the core's LegalSettingsSeeder), never a real fact.
     * Those of earlier versions stay, since a site keeps the text it was installed with.
     *
     * @return list<string>
     */
    public function examples(): array
    {
        return match ($this) {
            self::Name => ['GuildForge'],
            self::TaxId => ['G00000000'],
            self::Registry => [
                'Inscrita en el Registro de Asociaciones de Ejemplo con el número 000000',
                'Inscrita en el Registro de Asociaciones con el número 000000',
            ],
            self::Address => ['Calle Ejemplo, 1, 28001 Madrid'],
        };
    }

    public function label(): string
    {
        return __('transparency::messages.settings.legal.facts.'.$this->value);
    }
}
