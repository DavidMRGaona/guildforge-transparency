---
id: transparency.panel.minutes
title: Las actas y su aprobación
summary: Publica un acta antes de que se apruebe, corrígela mientras esté pendiente y anota su aprobación.
category: association
audience: panel
order: 130
keywords: [acta, actas, acta de asamblea, añadir acta, subir acta, aprobar, aprobación, aprobada, pendiente de aprobación, pendiente, quitar aprobación, corregir acta, acta corregida, asamblea, secretaría, secretario, lectura del acta]
related: [transparency.panel.documents, transparency.panel.document-types, transparency.panel.assemblies, transparency.panel.member-notices]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
Un acta de una asamblea se sube como cualquier otro documento, con el tipo **Acta de asamblea**. Empieza siempre como **Pendiente de aprobación** y se queda así hasta que anotas que se ha aprobado.

Los socios pueden leer un acta publicada aunque esté pendiente. En el portal lleva la marca **Pendiente de aprobación** y, después, **Aprobada el** con la fecha. Quién aprueba las actas y cuándo lo dicen vuestros estatutos.

Esta guía es solo para las actas de las asambleas. Las de otras reuniones no se vinculan a una asamblea ni se aprueban aquí: súbelas con un tipo vuestro, que se crea en **Catálogos** → **Tipos de documento del portal**.

## Subir un acta

Lo más cómodo es hacerlo desde la asamblea, si está apuntada en el panel:

1. En **Asociación** → **Transparencia** → **Asambleas**, abre el menú **⋯** de la asamblea y pulsa **Añadir acta**. El botón está también en su ficha.
2. Se abre el formulario de un documento nuevo, con el **Tipo** y la **Asamblea del acta** ya elegidos.
3. En **Fecha del documento**, pon el día de la asamblea.
4. Rellena lo demás como en cualquier documento y pulsa **Crear**.

**Añadir acta** sale en las asambleas celebradas y en las que ya han empezado, mientras el tipo **Acta de asamblea** esté en uso.

También puedes subirla desde **Transparencia** y elegir tú la **Asamblea del acta**. Es opcional, pero sirve para que los socios encuentren el acta junto a su asamblea.

## Dónde la ven los socios

Un acta publicada sale en el bloque **Documentos**, si no lo habéis ocultado. Si además tiene elegida su asamblea, y esa asamblea está en **Celebrada**, sale también junto a ella en **Asambleas celebradas**.

Una asamblea puede tener varias actas. Mientras no haya ninguna publicada, los socios leen **El acta todavía no está disponible**, aunque tengas un borrador: el portal no dice que existe.

## Corregir un acta pendiente

Mientras esté pendiente, edítala y usa **Sustituir el fichero** para subir la versión corregida. La anterior se borra.

## Anotar la aprobación

1. En **Asociación** → **Transparencia**, abre el menú **⋯** del acta y pulsa **Aprobar**. El botón está también en la ficha del acta.
2. Elige la **Fecha de aprobación**. No puede ser posterior a hoy ni anterior a la fecha del acta.
3. Si la aprobó una asamblea que está apuntada en el panel, elígela en **Asamblea que la aprobó**. Solo salen las que están en **Celebrada**.
4. Pulsa **Aprobar**.

> [!IMPORTANT]
> Desde ese momento no se puede cambiar el fichero del acta ni su tipo. Comprueba antes, con **Descargar**, que es la versión que se aprobó.

Aprobar un acta no avisa a los socios ni la publica: si está en **Borrador**, siguen sin verla. Lo que avisa es publicarla.

## Quitar la aprobación

Si te has equivocado de fecha o hay que corregir el fichero:

1. Abre el menú **⋯** del acta y pulsa **Quitar aprobación**.
2. Marca **Entiendo que el acta deja de constar como aprobada**.
3. Pulsa **Quitar aprobación**.

El acta vuelve a **Pendiente de aprobación**. Se borran la fecha y la asamblea que la aprobó, y puedes sustituir el fichero y aprobarla otra vez.

## Encontrar las pendientes

En la lista de documentos, abre los filtros y elige **Pendiente de aprobación** en **Aprobación**.

## Si algo no sale bien

- **La asamblea no sale en el campo Asamblea que la aprobó**: ábrela en **Asambleas** y cambia su **Estado** a **Celebrada**.
- **La fecha de aprobación no puede ser anterior al día de la asamblea que la aprobó**: revisa la fecha o la asamblea elegida.
- **Alguien sustituyó el fichero del acta mientras la aprobabas**: otra persona ha subido otra versión. Revísala y vuelve a aprobar.
- **No ves Aprobar**: el documento no es un acta o ya está aprobada.
- **El acta no sale junto a su asamblea**: comprueba que está en **Publicado**, que tiene elegida la **Asamblea del acta** y que esa asamblea está en **Celebrada**.

[[action:filament.admin.resources.documentos-de-transparencia.index|Ver los documentos]]
[[action:filament.admin.resources.asambleas.index|Ver las asambleas]]
