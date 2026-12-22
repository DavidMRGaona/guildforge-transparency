---
id: transparency.panel.overview
title: 'Portal de transparencia: cómo funciona'
summary: Qué ven los socios en el portal, a quién dar el permiso para llevarlo y por dónde empezar.
category: association
audience: panel
order: 110
featured: true
keywords: [transparencia, portal, portal de transparencia, junta directiva, socios, documentación, derecho de información, ley de asociaciones, ley orgánica 1/2002, artículo 21, artículo 14, permiso, permisos, quién puede, primeros pasos, empezar, introducción, cómo funciona, configurar]
related: [transparency.panel.documents, transparency.panel.rules, transparency.panel.assemblies, transparency.panel.settings, transparency.panel.member-notices, core.panel.roles-and-permissions, core.panel.menu]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
El portal de transparencia es la página de {{site_name}} donde los socios encuentran la documentación de la asociación. Está en `/transparencia` y solo pueden abrirla los socios.

Ayuda a la junta a cumplir lo que la Ley Orgánica 1/2002, reguladora del Derecho de Asociación, reconoce a los socios: estar informados de quién compone los órganos de gobierno, del estado de cuentas y de la actividad (artículo 21), y acceder a la documentación de la asociación (artículo 14.2). Lo que haya que publicar o comunicar además, y cómo, lo dicen vuestros estatutos.

## Qué hay en el portal

Todo se lleva desde el grupo **Asociación** del menú lateral, en **Transparencia** y las entradas que cuelgan de ella. Los ajustes están en **Sistema** → **Configuración** → **Transparencia**.

| Lo que ven los socios | Dónde se lleva |
|---|---|
| **Presentación** | En los ajustes |
| **Normas de la asociación** | **Normas de la asociación** |
| **Próxima asamblea** | **Asambleas** |
| **Asambleas celebradas** | **Asambleas**, y sus actas en **Transparencia** |
| **Datos de la asociación** | En los ajustes y en **Páginas legales** |
| **Junta directiva** | **Junta directiva** |
| **Socios en cifras** | Se calcula solo |
| **Subvenciones y ayudas públicas** | **Subvenciones** |
| **Documentos** | **Transparencia** |
| **Pedir documentación** | **Solicitudes de documentación** |
| **Proponer un punto para el orden del día** | **Propuestas** |

La mayoría de los bloques solo aparecen cuando tienen algo que mostrar. **Normas de la asociación**, **Documentos** y **Pedir documentación** salen siempre, aunque los dos últimos se pueden ocultar en los ajustes. **Proponer un punto para el orden del día** solo sale si lo activáis en los ajustes.

Cada bloque dice cuándo se actualizó por última vez. Cuenta lo que ven los socios: guardar un borrador no cambia esa fecha.

## A quién dar el permiso

Un solo permiso, **Gestionar el portal de transparencia**, abre todo: los documentos, borradores incluidos, las normas, la junta, las asambleas, las subvenciones, las solicitudes y las propuestas de los socios y los ajustes. No viene dado a ningún rol. La administración ya lo tiene.

Dalo solo a los cargos de la junta que vayan a llevar el portal:

1. En el menú lateral, abre **Personas** y elige **Roles**.
2. Abre el rol, por ejemplo uno para la secretaría, o crea uno.
3. Comprueba que tiene activado **Puede entrar en el panel**.
4. En **Permisos**, abre la pestaña **Transparencia** y marca **Gestionar el portal de transparencia**.
5. Guarda el rol.

> [!IMPORTANT]
> El permiso sirve para llevar el portal, no para leerlo. Para abrir `/transparencia`, la persona tiene que ser {{association_role}}, también si es de la administración.

## Primeros pasos

1. En los ajustes, escribe la presentación y los datos de la asociación, oculta los bloques que no vayáis a usar y decide si recibís propuestas para el orden del día.
2. Pega el texto de los estatutos y de las normas de régimen interno, y márcalos como vigentes.
3. Añade los cargos de la junta directiva.
4. Sube las actas, las cuentas y los demás documentos, y publícalos.
5. Apunta la próxima asamblea, si ya tiene fecha. Si queréis que los socios vean las anteriores, apúntalas también, en **Celebrada**.

> [!TIP]
> Al cargar documentos antiguos, marca **Publicar sin avisar a los socios** al publicar cada uno. Así no les llegan avisos de cosas que no son nuevas.

## El enlace del menú

La primera vez que se activa el módulo se añade a la cabecera de la web el enlace **Transparencia**, que solo ven los socios. Puedes cambiarlo o moverlo en **Sitio web** → **Navegación**.

## Si algo no sale bien

- **No ves Transparencia en el menú del panel**: te falta el permiso **Gestionar el portal de transparencia**. Pídeselo a la administración.
- **La web dice «Esta sección es solo para socios»**: esa cuenta no es {{association_role}}.
- **Un socio no ve algo que has subido**: comprueba que el documento está en **Publicado** y que su bloque no está oculto en los ajustes.

[[action:filament.admin.resources.documentos-de-transparencia.index|Ver los documentos]]
[[action:filament.admin.configuracion.pages.transparencia|Abrir los ajustes]]
