<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Transparency settings: shipped defaults
|--------------------------------------------------------------------------
|
| Initial values of the panel page (Sistema → Configuración → Transparencia).
| The values saved there are merged over these ones and read through
| PortalSettingsInterface.
|
*/

return [
    // Plain text shown at the top of the portal; empty shows nothing
    'introduction' => '',

    // Who sees each block (PortalBlock, PortalAudience): `true` members only, `false` nobody,
    // 'public' everybody. Members only while it is not said. The member count and the fees have no
    // default here: until they are chosen apart they follow `show_figures`, saved for both before
    'show_introduction' => true,
    'show_statutes' => true,
    'show_internal_rules' => true,
    'show_assembly' => true,
    'show_held_assemblies' => true,
    'show_association' => true,
    'show_board' => true,
    'show_grants' => true,
    'show_documents' => true,
    'show_requests' => true,

    // Search engines may list what is public: off until the board turns it on
    'let_search_engines_in' => false,

    // Members may propose items for the agenda: off until the board turns it on
    'take_agenda_proposals' => false,

    // «Datos de la asociación»: only what the site's legal texts do not say already
    'association_founded_on' => null,
    'association_scope' => '',
    'association_purposes' => '',
    'association_board_pay' => null,
];
