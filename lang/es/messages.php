<?php

declare(strict_types=1);

return [
    'title' => 'Transparencia',

    'permissions' => [
        'manage' => 'Gestionar el portal de transparencia',
        'manage_description' => 'Gestionar desde el panel los documentos, la junta directiva, las solicitudes de documentación y los ajustes del portal de transparencia, borradores incluidos. Leer el portal no necesita ningún permiso: solo pueden hacerlo los socios.',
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

    'board' => [
        'navigation' => 'Junta directiva',
        'model' => [
            'singular' => 'cargo de la junta',
            'plural' => 'cargos de la junta',
        ],
        'fields' => [
            'position' => 'Cargo',
            'display_name' => 'Nombre para mostrar',
            'account' => 'Cuenta del sitio',
            'starts_on' => 'Inicio',
            'ends_on' => 'Fin',
            'sort' => 'Orden',
        ],
        'helpers' => [
            'position' => 'Por ejemplo: Presidencia, Tesorería, Vocalía.',
            'display_name' => 'El nombre que ven los socios. Se conserva aunque la cuenta vinculada desaparezca.',
            'account' => 'Opcional. Si la persona tiene cuenta, el portal enlaza su perfil a quien pueda verlo. Se busca por nombre público.',
            'ends_on' => 'Déjalo vacío mientras siga en el cargo. El último día cuenta como vigente.',
            'sort' => 'Los cargos vigentes se muestran de menor a mayor.',
        ],
        'in_force' => 'Sin fecha de fin',
        'linked' => 'Vinculada',
        'not_linked' => 'Sin cuenta',
        'account_unavailable' => 'Cuenta no disponible',
        'filters' => [
            'state' => 'Estado',
            'current' => 'Vigentes',
            'past' => 'Pasados',
            'upcoming' => 'Futuros',
        ],
        'delete_description' => 'Se borra este cargo del histórico de la junta. Para dejar constancia de que terminó, mejor indica su fecha de fin.',
        'delete_confirmation' => 'Entiendo que se borra del histórico y no se puede deshacer',
        'validation' => [
            'account' => 'Esa cuenta no se puede vincular.',
        ],
    ],
    'requests' => [
        'too_many' => 'Hay demasiadas solicitudes seguidas. Inténtalo de nuevo más tarde.',
        'subject_type' => 'Solicitud de documentación',
        'sent' => 'Solicitud enviada. La junta te responderá por escrito.',
        'fields' => [
            'document' => 'Documento que pides',
            'purpose' => 'Para qué lo necesitas',
        ],
        'mail_category' => [
            'section' => 'Transparencia',
            'label' => 'Solicitudes de documentación',
            'description' => 'Aviso a la junta cuando un socio pide un documento, y al socio cuando la junta cierra su solicitud.',
        ],
        'notices' => [
            'a_member' => 'Un socio',
            'requested' => [
                'notice' => ':member pide el documento «:document»',
                'mail' => [
                    'subject' => 'Un socio pide documentación',
                    'greeting' => 'Hola, :name',
                    'body' => ':member pide el documento «:document».',
                    'hint' => 'Puedes ver para qué lo pide y responder por escrito desde el panel.',
                    'action' => 'Ver la solicitud',
                ],
            ],
            'closed' => [
                'notice_granted' => 'La junta ha atendido tu solicitud del documento «:document»',
                'notice_rejected' => 'La junta ha rechazado tu solicitud del documento «:document»',
                'mail' => [
                    'subject' => 'La junta ha respondido a tu solicitud',
                    'greeting' => 'Hola, :name',
                    'body_granted' => 'La junta ha atendido tu solicitud del documento «:document».',
                    'body_rejected' => 'La junta ha rechazado tu solicitud del documento «:document».',
                    'hint' => 'Puedes leer su respuesta por escrito en el portal de transparencia. El correo no lleva ficheros.',
                    'action' => 'Abrir el portal',
                ],
            ],
        ],
        'panel' => [
            'navigation' => 'Solicitudes de documentación',
            'model' => [
                'singular' => 'solicitud de documentación',
                'plural' => 'solicitudes de documentación',
            ],
            'pending_badge' => 'Solicitudes pendientes',
            'unknown_member' => 'Socio sin nombre público',
            'fields' => [
                'document' => 'Documento',
                'requester' => 'Quién lo pide',
                'purpose' => 'Para qué',
                'status' => 'Estado',
                'response' => 'Respuesta',
                'created_at' => 'Fecha',
                'closed_by' => 'Respondida por',
                'closed_at' => 'Respondida el',
            ],
            'statuses' => [
                'pending' => 'Pendiente',
                'granted' => 'Atendida',
                'rejected' => 'Rechazada',
            ],
            'actions' => [
                'close_description' => 'La respuesta se guarda y el socio la lee en el portal; se le avisa de que la has cerrado. El portal no envía ficheros: si procede, publica el documento o entrégalo por otra vía.',
                'response_helper' => 'Texto sin formato. Explica qué se entrega, dónde o por qué se rechaza.',
                'closed' => 'Solicitud cerrada',
                'response_empty' => 'Escribe una respuesta con texto.',
                'gone' => 'Esta solicitud ya no existe: la cuenta que la hizo se ha anonimizado.',
                'already_closed' => 'Otra persona ya había cerrado esta solicitud',
                'granted' => [
                    'label' => 'Atender',
                    'heading' => 'Atender la solicitud',
                    'submit' => 'Atender',
                ],
                'rejected' => [
                    'label' => 'Rechazar',
                    'heading' => 'Rechazar la solicitud',
                    'submit' => 'Rechazar',
                ],
            ],
        ],
    ],
];
