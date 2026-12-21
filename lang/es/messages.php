<?php

declare(strict_types=1);

return [
    'title' => 'Transparencia',

    'permissions' => [
        'manage' => 'Gestionar el portal de transparencia',
        'manage_description' => 'Gestionar desde el panel los documentos y los ajustes del portal de transparencia, borradores incluidos. Leer el portal no necesita ningún permiso: solo pueden hacerlo los socios.',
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

    'documents' => [
        'navigation' => 'Transparencia',
        'model' => [
            'singular' => 'documento de transparencia',
            'plural' => 'documentos de transparencia',
        ],
        'types' => [
            'minutes' => 'Acta de asamblea',
            'notices' => 'Convocatoria',
            'annual_accounts' => 'Cuentas anuales',
            'budget' => 'Presupuesto',
            'activity_report' => 'Memoria de actividades',
            'other' => 'Otro documento',
        ],
        'groups' => [
            'minutes' => 'Actas de asamblea',
            'notices' => 'Convocatorias',
            'annual_accounts' => 'Cuentas anuales',
            'budget' => 'Presupuestos',
            'activity_report' => 'Memorias de actividades',
            'other' => 'Otros documentos',
        ],
        'statuses' => [
            'draft' => 'Borrador',
            'published' => 'Publicado',
        ],
        'sections' => [
            'file' => 'Fichero',
        ],
        'fields' => [
            'title' => 'Título',
            'type' => 'Tipo',
            'document_date' => 'Fecha del documento',
            'fiscal_year' => 'Ejercicio',
            'description' => 'Descripción',
            'status' => 'Estado',
            'file' => 'Fichero',
            'replacement_file' => 'Sustituir el fichero',
            'current_file' => 'Fichero actual',
        ],
        'helpers' => [
            'document_date' => 'La del propio documento: la de la asamblea, la convocatoria o la aprobación.',
            'fiscal_year' => 'El año al que corresponden las cuentas, el presupuesto o la memoria.',
            'description' => 'Opcional. Una frase de texto sin formato que se muestra bajo el título.',
            'status' => 'Un borrador solo se ve en el panel. Puedes despublicar un documento sin borrarlo.',
            'file' => ':kinds, hasta :size. Las hojas de cálculo con macros no se admiten. El nombre del fichero no se guarda: los socios lo descargan con el título del documento.',
            'replacement_file' => 'Solo si quieres cambiarlo: el fichero actual se borra y no se guarda ninguna versión anterior. :kinds, hasta :size.',
        ],
        'actions' => [
            'download' => 'Descargar',
        ],
        'delete' => [
            'description' => 'El documento y su fichero se borran y no se pueden recuperar. Si solo quieres que los socios dejen de verlo, despublícalo.',
            'confirmation' => 'Entiendo que el documento y su fichero se borran para siempre',
            'failed' => 'No se ha podido borrar el documento. Inténtalo de nuevo más tarde.',
            'impersonating' => 'No se puede borrar un documento mientras impersonas a otra cuenta.',
        ],
        'unavailable' => [
            'title' => 'El documento no está disponible ahora',
        ],
        'notifications' => [
            'download_failed' => 'No se ha podido abrir el fichero. Inténtalo de nuevo más tarde.',
        ],
        'validation' => [
            'invalid' => 'Revisa el título, la fecha y el ejercicio del documento.',
            'gone' => 'Este documento ya no existe.',
        ],
        'media' => [
            'source' => 'Documentos de transparencia',
            'role' => 'Fichero',
        ],
    ],
];
