<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * The blocks of `/transparencia` the board can hide in the settings, in the page's order. The
 * association's rules are not one of them: they are always shown. Hiding is presentation only, so
 * published documents still open from their address; hidden requests are also refused by the server.
 */
enum PortalBlock: string
{
    case Introduction = 'introduction';

    case Assembly = 'assembly';

    case HeldAssemblies = 'held_assemblies';

    case Association = 'association';

    case Board = 'board';

    case Figures = 'figures';

    case Grants = 'grants';

    case Documents = 'documents';

    case Requests = 'requests';

    /** Key of its switch in the module's settings */
    public function settingKey(): string
    {
        return 'show_'.$this->value;
    }

    public function label(): string
    {
        return __('transparency::messages.settings.blocks.'.$this->value);
    }
}
