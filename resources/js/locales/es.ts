export default {
    transparency: {
        title: 'Transparencia',
        portal: {
            subtitle: 'Lo que la asociación pone a disposición de sus socios.',
            introduction: 'Presentación',
        },
        documents: {
            title: 'Documentos',
            empty: 'Todavía no hay documentos publicados.',
            fiscalYear: 'Ejercicio {year}',
            file: '{kind}, {size}',
        },
        documentUnavailable: {
            title: 'El documento no está disponible ahora',
            body: 'No hemos podido abrir el documento. Inténtalo más tarde.',
            back: 'Volver al portal de transparencia',
        },
        board: {
            title: 'Junta directiva',
            since: 'Desde el {date}',
            profile: 'Ver el perfil de {name}',
        },
        requests: {
            title: 'Pedir documentación',
            intro: 'Si necesitas un documento que no está publicado, pídeselo a la junta. Te responderá por escrito.',
            open: 'Pedir documentación',
            document: 'Documento que pides',
            purpose: 'Para qué lo necesitas',
            left: 'Te queda {count} carácter | Te quedan {count} caracteres',
            over: 'Te sobra {count} carácter | Te sobran {count} caracteres',
            noFiles:
                'El portal no envía ficheros: la junta te responde por escrito y, si procede, publica el documento.',
            send: 'Enviar la solicitud',
            cancel: 'Cancelar',
            mine: 'Tus solicitudes',
            none: 'Todavía no has pedido nada.',
            response: 'Respuesta de la junta',
            statuses: {
                pending: 'Pendiente',
                granted: 'Atendida',
                rejected: 'Rechazada',
            },
        },
        rules: {
            kinds: {
                statutes: 'Estatutos',
                internal_rules: 'Normas de régimen interno',
            },
            statuses: {
                proposed: 'Propuesta',
                in_force: 'Vigente',
                repealed: 'Derogada',
            },
            proposedFor: 'Propuesta para la asamblea del {date}',
            copy: 'Copia diligenciada (PDF)',
            block: {
                title: 'Normas de la asociación',
                subtitle: 'Los estatutos y las normas de régimen interno que rigen la asociación.',
                approvedOn: {
                    statutes: 'Aprobados en asamblea el {date}.',
                    internal_rules: 'Aprobadas en asamblea el {date}.',
                },
                registeredOn: {
                    statutes: 'Inscritos en el registro el {date}.',
                    internal_rules: 'Inscritas en el registro el {date}.',
                },
                noneInForce: 'No hay una versión vigente publicada.',
                read: {
                    statutes: 'Leer los estatutos',
                    internal_rules: 'Leer las normas de régimen interno',
                },
            },
            page: {
                index: 'Índice',
                versions: 'Versiones',
                inForceSince: 'Vigente, aprobada el {date}',
                repealedOn: 'Derogada el {date}.',
                proposalNotice: 'Propuesta para la asamblea del {date}: todavía no está vigente.',
                copyLink: 'Copiar enlace a «{article}»',
                copied: 'Enlace copiado',
                copyFailed: 'No se ha podido copiar el enlace',
                empty: {
                    statutes: 'Todavía no hay estatutos publicados.',
                    internal_rules: 'Todavía no hay normas de régimen interno publicadas.',
                },
            },
        },
        membersOnly: {
            title: 'Esta sección es solo para socios',
            body: 'El portal de transparencia está reservado a los socios de la asociación.',
            home: 'Volver a la portada',
        },
    },
};
