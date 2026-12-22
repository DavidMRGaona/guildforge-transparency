<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Called: announced and still to be held, the only status of the portal's next assembly and of the
 * calendar file. Held: it took place, and the portal keeps it with its minutes. Cancelled
 * («desconvocada»): only through the panel's action, which asks for a ticked box; a cancelled
 * assembly can be called again from its form.
 */
enum AssemblyStatus: string
{
    case Called = 'called';
    case Held = 'held';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return (string) __('transparency::messages.assemblies.statuses.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Called => 'info',
            self::Held => 'success',
            self::Cancelled => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
