---
id: transparency.panel.minutes
title: Las actas y su aprobación
summary: Publica un acta antes de que se apruebe, corrígela mientras esté pendiente y anota su aprobación.
category: association
audience: panel
order: 130
keywords: [acta, actas, acta de asamblea, aprobar, aprobación, aprobada, pendiente de aprobación, pendiente, quitar aprobación, corregir acta, acta corregida, asamblea, secretaría, secretario, lectura del acta]
related: [transparency.panel.documents, transparency.panel.assemblies, transparency.panel.member-notices]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
Un acta se sube como cualquier otro documento, con el tipo **Acta de asamblea**. Empieza siempre como **Pendiente de aprobación** y se queda así hasta que anotas que se ha aprobado.

Los socios pueden leer un acta publicada aunque esté pendiente. En el portal lleva la marca **Pendiente de aprobación** y, después, **Aprobada el** con la fecha. Quién aprueba las actas y cuándo lo dicen vuestros estatutos.

## Subir un acta

Sigue los pasos de la guía «Subir y publicar documentos», con dos detalles:

- En **Fecha del documento**, pon el día de la asamblea.
- En **Asamblea del acta** puedes elegir la asamblea que recoge, si está apuntada en **Asambleas**. Es opcional y solo se ve en el panel.

## Corregir un acta pendiente

Mientras esté pendiente, edítala y usa **Sustituir el fichero** para subir la versión corregida. La anterior se borra.

## Anotar la aprobación

1. En **Asociación** → **Transparencia**, abre el menú **⋯** del acta y pulsa **Aprobar**. El botón está también en la ficha del acta.
2. Elige la **Fecha de aprobación**. No puede ser posterior a hoy ni anterior a la fecha del acta.
3. Si la aprobó una asamblea que está apuntada en el panel, elígela en **Asamblea que la aprobó**. Solo salen las que están en **Celebrada**.
4. Pulsa **Aprobar**.

> [!IMPORTANT]
> Desde ese momento no se puede cambiar el fichero del acta ni su tipo. Comprueba antes, con **Descargar**, que es la versión que se aprobó.

Aprobar un acta no avisa a los socios. Lo que avisa es publicarla.

## Quitar la aprobación

Si te has equivocado de fecha o hay que corregir el fichero:

1. Abre el menú **⋯** del acta y pulsa **Quitar aprobación**.
2. Marca **Entiendo que el acta deja de constar como aprobada**.
3. Pulsa **Quitar aprobación**.

El acta vuelve a **Pendiente de aprobación**. Se borran la fecha y la asamblea que la aprobó, y puedes sustituir el fichero y aprobarla otra vez.

## Encontrar las pendientes

En la lista de documentos, abre los filtros y elige **Pendiente de aprobación** en **Aprobación**.

## Si algo no sale bien

- **La asamblea no sale en «Asamblea que la aprobó»**: ábrela en **Asambleas** y cambia su **Estado** a **Celebrada**.
- **«La fecha de aprobación no puede ser anterior al día de la asamblea que la aprobó»**: revisa la fecha o la asamblea elegida.
- **«Alguien sustituyó el fichero del acta mientras la aprobabas»**: otra persona ha subido otra versión. Revísala y vuelve a aprobar.
- **No ves Aprobar**: el documento no es un acta o ya está aprobada.

[[action:filament.admin.resources.documentos-de-transparencia.index|Ver los documentos]]
[[action:filament.admin.resources.asambleas.index|Ver las asambleas]]
