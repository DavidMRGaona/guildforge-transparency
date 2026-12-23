<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Who a block of the portal is for (transparency#62). Stored as a yes (members), a no (hidden) or
 * `public`, so what was saved while blocks were only shown or hidden still says the same. An earlier
 * version of the module still reads what is hidden as hidden, but for the number of members and the
 * fees: it asks for the setting both shared, which is no longer written.
 */
enum PortalAudience: string
{
    case Hidden = 'hidden';
    case Members = 'members';
    case Public = 'public';

    /**
     * From the settings row, or from the form with the option chosen. It fails closed: only a clear
     * `public` opens a block, and anything else but a clear no leaves it to the members.
     */
    public static function fromSetting(mixed $value): self
    {
        return match ($value) {
            false, self::Hidden->value => self::Hidden,
            self::Public->value => self::Public,
            default => self::Members,
        };
    }

    public function toSetting(): bool|string
    {
        return match ($this) {
            self::Hidden => false,
            self::Members => true,
            self::Public => $this->value,
        };
    }

    public function label(): string
    {
        return (string) __('transparency::messages.settings.audiences.'.$this->value);
    }
}
