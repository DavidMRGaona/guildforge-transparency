<?php

declare(strict_types=1);

return [
    'title' => 'Transparencia',

    'permissions' => [
        'manage' => 'Gestionar el portal de transparencia',
        'manage_description' => 'Cambiar los ajustes del portal de transparencia desde el panel. Leer el portal no necesita ningún permiso: solo pueden hacerlo los socios.',
    ],

    'portal' => [
        'description' => 'Lo que la asociación pone a disposición de sus socios.',
    ],

    'members_only' => [
        'title' => 'Esta sección es solo para socios',
        'body' => 'El portal de transparencia está reservado a los socios de la asociación.',
    ],

    'settings' => [
        'navigation' => 'Transparencia',
        'title' => 'Transparencia',
        'saved' => 'Ajustes guardados',
        'sections' => [
            'portal' => 'Portal',
            'portal_description' => 'Lo que ven los socios en /transparencia.',
        ],
        'fields' => [
            'introduction' => 'Texto de presentación',
        ],
        'helpers' => [
            'introduction' => 'Texto sin formato que se muestra al principio del portal. Separa los párrafos con una línea en blanco; las direcciones web se convierten en enlaces. Si lo dejas vacío, no se muestra nada.',
        ],
    ],
];
