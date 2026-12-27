---
id: transparency.panel.overview
title: 'Portal de transparencia: cómo funciona'
summary: Qué ven los socios y quien no lo es, a quién dar el permiso para llevarlo y por dónde empezar.
category: association
audience: panel
order: 110
featured: true
keywords: [transparencia, portal, portal de transparencia, junta directiva, socios, documentación, derecho de información, ley de asociaciones, ley orgánica 1/2002, artículo 21, artículo 14, permiso, permisos, quién puede, primeros pasos, empezar, introducción, cómo funciona, configurar]
related: [transparency.panel.documents, transparency.panel.document-types, transparency.panel.minutes, transparency.panel.rules, transparency.panel.board, transparency.panel.assemblies, transparency.panel.grants, transparency.panel.requests, transparency.panel.proposals, transparency.panel.settings, transparency.panel.member-notices, core.panel.roles-and-permissions, core.panel.menu]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
El portal de transparencia es la página de {{site_name}} donde los socios encuentran la documentación de la asociación. Está en `/transparencia`. Al principio solo pueden abrirla los socios, y en los ajustes puedes hacer públicas algunas partes, como los estatutos o las cuotas.

Sirve de apoyo para lo que la Ley Orgánica 1/2002, reguladora del Derecho de Asociación, reconoce a los socios: estar informados de quién compone los órganos de gobierno, del estado de cuentas y de la actividad (artículo 21), y acceder a la documentación de la asociación a través de sus órganos de representación, dentro de lo que permite la protección de datos (artículo 14.2). Lo que haya que publicar o comunicar además, y cómo, lo dicen vuestros estatutos.

## Qué hay en el portal

Todo se lleva desde el grupo **Asociación** del menú lateral, en **Transparencia** y las entradas que cuelgan de ella. Los tipos de documento están en **Catálogos** → **Tipos de documento del portal**, y los ajustes, en **Sistema** → **Configuración** → **Transparencia**.

| Lo que ven los socios | Dónde se lleva |
|---|---|
| **Presentación** | En los ajustes |
| **Normas de la asociación** | **Normas de la asociación** |
| **Próxima asamblea** | **Asambleas** |
| **Asambleas celebradas** | **Asambleas**, y sus actas en **Transparencia** |
| **Datos de la asociación** | En los ajustes y en **Páginas legales** |
| **Junta directiva** | **Junta directiva** |
| **Socios en cifras**, o **Número de socios** o **Cuotas vigentes** si solo sale uno de los dos datos | Se calcula solo |
| **Subvenciones y ayudas públicas** | **Subvenciones**. Se pueden traer de la tesorería |
| **Documentos** | **Transparencia**, y sus grupos en **Catálogos** → **Tipos de documento del portal** |
| **Preguntar a la junta** | **Solicitudes** |
| **Proponer un punto para el orden del día** | **Propuestas** |

La mayoría de los bloques solo aparecen cuando tienen algo que mostrar. **Normas de la asociación**, **Documentos** y **Preguntar a la junta** les salen siempre a los socios, aunque los dos últimos se pueden ocultar en los ajustes. **Proponer un punto para el orden del día** solo sale si lo activáis en los ajustes. Si más adelante desactivas las solicitudes o las propuestas, cada socio sigue viendo las suyas.

Casi todos los bloques dicen cuándo se actualizaron por última vez. Cuenta lo que ven los socios: guardar un borrador no cambia esa fecha. El número de socios y las cuotas son siempre los de hoy.

## A quién dar el permiso

Un solo permiso, **Gestionar el portal de transparencia**, abre todo: los documentos, borradores incluidos, y sus tipos, las normas, la junta, las asambleas, las subvenciones, las solicitudes y las propuestas de los socios y los ajustes. No viene dado a ningún rol. La administración ya lo tiene.

Si la web tiene la tesorería, quien lleva el portal ve también, para poder elegirlas, el organismo, la convocatoria, la finalidad, la fecha de concesión y los importes concedido, cobrado y devuelto de las subvenciones concedidas, aunque no tenga permiso para la tesorería.

Dalo solo a los cargos de la junta que vayan a llevar el portal. Lo hace la administración o quien pueda editar roles:

1. En el menú lateral, abre **Personas** y elige **Roles**.
2. Abre el rol, por ejemplo uno para la secretaría, o crea uno.
3. Comprueba que tiene activado **Puede entrar en el panel**.
4. En **Permisos**, abre la pestaña **Transparencia** y marca **Gestionar el portal de transparencia**.
5. Guarda el rol.

> [!IMPORTANT]
> El permiso sirve para llevar el portal, no para leerlo. Para leer lo que no es público, la persona tiene que ser {{association_role}}, también si es de la administración.

## Primeros pasos

1. En los ajustes, escribe la presentación y los datos de la asociación, oculta lo que no vayáis a usar, elige si alguna parte es pública y decide si recibís propuestas para el orden del día.
2. Pega el texto de los estatutos y de las normas de régimen interno, y márcalos como vigentes.
3. Añade los cargos de la junta directiva.
4. Apunta la próxima asamblea, si ya tiene fecha, y las anteriores que queráis enseñar, en **Celebrada**.
5. Sube cada acta desde su asamblea, con **Añadir acta**, publícala y anota la aprobación de las que ya se aprobaron. Hasta entonces, los socios las ven como **Pendiente de aprobación**.
6. Si guardáis documentos de otras clases, como convenios o seguros, crea antes sus tipos en **Catálogos** → **Tipos de documento del portal**.
7. Sube las cuentas y los demás documentos, y publícalos.

> [!TIP]
> Mientras cargas lo que ya teníais, marca **Publicar sin avisar a los socios** al publicar cada documento y al marcar las normas como vigentes. Así no les llegan avisos de cosas que no son nuevas.

## El enlace del menú

La primera vez que se activa el módulo se añade a la cabecera de la web el enlace **Transparencia**, que solo ven los socios. Desde ese momento pueden abrir el portal, aunque esté vacío. Si haces pública alguna parte, el enlace sigue siendo solo para ellos hasta que cambies su visibilidad. Puedes cambiar el enlace, moverlo o desactivarlo mientras preparas el portal en **Sitio web** → **Navegación**. La dirección sigue funcionando.

## Si algo no sale bien

- **La web dice "Esta sección es solo para socios"**: esa cuenta no es {{association_role}}, y lo que ha abierto no es público.
- **Un socio no ve algo que has subido**: comprueba que el documento está en **Publicado** y que su bloque no está en **Oculto** en los ajustes.

[[action:filament.admin.resources.documentos-de-transparencia.index|Ver los documentos]]
[[action:filament.admin.configuracion.pages.transparencia|Abrir los ajustes]]
