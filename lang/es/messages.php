<?php

declare(strict_types=1);

return [
    'title' => 'Transparencia',

    'permissions' => [
        'manage' => 'Gestionar el portal de transparencia',
        'manage_description' => 'Gestionar desde el panel los documentos, las normas de la asociación (estatutos y normas de régimen interno), la junta directiva, las solicitudes de documentación y los ajustes del portal de transparencia, borradores incluidos. Leer el portal no necesita ningún permiso: solo pueden hacerlo los socios.',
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
    'rules' => [
        'kinds' => [
            'statutes' => 'Estatutos',
            'internal_rules' => 'Normas de régimen interno',
        ],
        'statuses' => [
            'draft' => 'Borrador',
            'proposed' => 'Propuesta',
            'in_force' => 'Vigente',
            'repealed' => 'Derogada',
        ],
        'refusals' => [
            'empty' => 'Pega el texto completo de las normas.',
            'too_long' => 'El texto es demasiado largo: como máximo :max caracteres.',
            'no_articles' => 'No se ha reconocido ningún artículo. Cada artículo debe empezar en una línea nueva con «Artículo 1.», «Art. 1.» o «Artículo primero.».',
            'too_many_articles' => 'Hay demasiados artículos: como máximo :max.',
        ],
        'version_refusals' => [
            'text_locked' => 'El texto de una versión vigente o derogada ya no se puede cambiar.',
            'wrong_status' => 'Esta versión ya no está en el estado que necesita este cambio. Recarga la página.',
            'assembly_date_missing' => 'Indica la fecha de la asamblea.',
            'another_proposal' => 'Ya hay otra versión de este tipo propuesta. Retírala o márcala como vigente antes.',
            'approval_date_missing' => 'Indica la fecha de aprobación en asamblea.',
            'approval_in_the_future' => 'La fecha de aprobación no puede ser posterior a hoy.',
            'older_than_the_version_in_force' => 'La versión vigente se aprobó después de esa fecha. Para guardar una versión antigua, regístrala como derogada.',
            'approval_after_the_version_in_force' => 'Una versión derogada no puede haberse aprobado después que la vigente.',
            'repeal_after_the_version_in_force' => 'Una versión derogada no puede derogarse después de la aprobación de la vigente.',
            'approval_before_a_repealed_version' => 'La versión vigente no puede haberse aprobado antes que una versión derogada.',
            'name_taken' => 'Ya hay otra versión de este tipo con ese nombre.',
            'registration_not_applicable' => 'Solo los estatutos se inscriben en el registro.',
            'registration_before_approval' => 'La inscripción no puede ser anterior a la aprobación.',
            'registration_in_the_future' => 'La fecha de inscripción no puede ser posterior a hoy.',
            'repeal_date_missing' => 'Indica la fecha de derogación.',
            'repeal_before_approval' => 'La derogación no puede ser anterior a la aprobación.',
            'repeal_in_the_future' => 'La fecha de derogación no puede ser posterior a hoy.',
            'not_deletable' => 'Solo se pueden borrar los borradores y las propuestas: lo que estuvo vigente forma parte de la historia de la asociación.',
        ],
        'preview' => [
            'empty' => 'Pega el texto para ver lo que se reconoce.',
            'articles' => '{1} :count artículo|[2,*] :count artículos',
            'headings' => '{1} :count apartado|[2,*] :count apartados',
            'summary' => 'Se han reconocido :articles.',
            'summary_with_headings' => 'Se han reconocido :articles en :headings.',
            'ignored_at_start' => 'No forma parte de ningún artículo y no se guardará, al principio del texto:',
            'ignored_after' => 'No forma parte de ningún artículo y no se guardará, tras «:heading»:',
            'more_lines' => '(y :count líneas más)',
            'more_ignored' => 'Y :count líneas más en otros sitios que tampoco se guardarán.',
            'numbering' => 'Numeración fuera de orden o con saltos, revisa: :gaps.',
            'numbering_gap' => ':label tras :after',
            'long_paragraphs' => 'Hay párrafos de más de :max caracteres que se mostrarán recortados: :labels.',
            'repeated' => 'Hay artículos repetidos, revisa la numeración: :labels.',
            'empty_articles' => 'Artículos sin texto: :labels.',
        ],
        'resource' => [
            'navigation' => 'Normas de la asociación',
            'model' => [
                'singular' => 'versión de las normas',
                'plural' => 'versiones de las normas',
            ],
            'sections' => [
                'version' => 'Versión',
                'dates' => 'Fechas',
                'text' => 'Texto',
                'preview' => 'Lo que se ha reconocido',
            ],
            'fields' => [
                'name' => 'Nombre',
                'kind' => 'Tipo',
                'status' => 'Estado',
                'date' => 'Fecha',
                'articles' => 'Artículos',
                'updated_at' => 'Actualizada',
                'assembly_on' => 'Fecha de la asamblea',
                'approved_on' => 'Aprobada en asamblea el',
                'registered_on' => 'Inscrita en el registro el',
                'repealed_on' => 'Derogada el',
            ],
            'helpers' => [
                'name' => 'Para distinguir las versiones, por ejemplo «Estatutos de 2019» o «Reforma de 2027».',
                'assembly_on' => 'Los socios la leerán como «Propuesta para la asamblea del …».',
                'registered_on' => 'Opcional: el día en que el registro de asociaciones inscribió esta versión.',
                'text' => 'Pega el texto completo. Cada artículo empieza en una línea nueva con «Artículo 1.», «Art. 1.» o «Artículo primero.», seguido de su título si lo tiene, y su texto va debajo. Los títulos, capítulos y secciones («TÍTULO I», «CAPÍTULO II. Fines») agrupan los artículos. Las listas empiezan por «-», «a)» o «1.». No admite formato: las direcciones web se convierten en enlaces.',
                'text_internal_rules' => 'En las normas de régimen interno, cada norma puede empezar también por «Norma 1.» o «Regla 1.». Una numeración sola («1. Socios») no se reconoce como norma: así se escriben las listas.',
                'text_locked' => 'El texto de una versión vigente o derogada ya no se puede cambiar; sus fechas, sí.',
                'preview' => 'Revísalo antes de guardar: así lo leerán los socios.',
                'date' => 'La de la asamblea si es una propuesta; la de aprobación si está vigente o derogada.',
            ],
        ],
        'portal' => [
            'description' => ':rules de la asociación, para sus socios.',
        ],
        'actions' => [
            'confirmation' => 'Entiendo que este cambio no se puede deshacer',
            'not_found' => 'Esta versión ya no existe.',
            'propose' => [
                'label' => 'Proponer para una asamblea',
                'heading' => 'Proponer para una asamblea',
                'description' => 'Los socios podrán leerla en el portal antes de votarla. Puedes retirarla mientras no se apruebe.',
                'submit' => 'Proponer',
                'done' => 'Versión propuesta',
            ],
            'withdraw' => [
                'label' => 'Retirar la propuesta',
                'heading' => 'Retirar la propuesta',
                'description' => 'Vuelve a ser un borrador y los socios dejan de verla.',
                'done' => 'Propuesta retirada',
            ],
            'bring_into_force' => [
                'label' => 'Marcar como vigente',
                'heading' => 'Marcar como vigente',
                'replaces' => 'La versión vigente, «:name», pasará a derogada con la fecha de aprobación de esta.',
                'first' => 'Será la versión vigente que leen los socios.',
                'submit' => 'Marcar como vigente',
                'done' => 'Versión vigente',
            ],
            'repeal' => [
                'label' => 'Derogar',
                'heading' => 'Derogar sin sustituir',
                'description' => 'Deja de estar vigente sin que otra versión ocupe su lugar. Los socios podrán seguir leyéndola como derogada.',
                'submit' => 'Derogar',
                'done' => 'Versión derogada',
            ],
            'record_as_repealed' => [
                'label' => 'Registrar como derogada',
                'heading' => 'Registrar una versión antigua',
                'description' => 'Para guardar versiones anteriores de las normas: queda como derogada, con sus fechas, y la vigente no cambia.',
                'submit' => 'Registrar',
                'done' => 'Versión registrada como derogada',
            ],
            'delete' => [
                'description' => 'Se borran esta versión y su texto. Solo se pueden borrar los borradores y las propuestas.',
            ],
        ],
    ],
];
