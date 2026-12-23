---
id: transparency.panel.documents
title: Subir y publicar documentos
summary: Sube actas, convocatorias, cuentas, presupuestos y memorias, decide cuándo los ven los socios y sustituye un fichero.
category: association
audience: panel
order: 120
keywords: [documento, documentos, subir, subir fichero, subir archivo, pdf, excel, xlsx, ods, csv, publicar, publicado, despublicar, borrador, cuentas, cuentas anuales, balance, presupuesto, memoria, memoria de actividades, convocatoria, acta, ejercicio, sustituir, cambiar fichero, borrar documento, archivo]
related: [transparency.panel.document-types, transparency.panel.minutes, transparency.panel.member-notices, transparency.panel.overview, transparency.panel.grants]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
Los documentos de la asociación se suben en **Asociación** → **Transparencia**. Cada uno está en **Borrador** o en **Publicado**: un borrador solo se ve en el panel, y uno publicado lo ven todos los socios en el portal.

## Subir un documento

1. En el menú lateral, abre **Asociación** y elige **Transparencia**.
2. Pulsa **Crear documento de transparencia**.
3. Escribe el **Título**, tal como quieres que lo lean los socios.
4. Elige el **Tipo**: **Acta de asamblea**, **Convocatoria**, **Cuentas anuales**, **Presupuesto**, **Memoria de actividades**, **Otro documento** o uno de los vuestros. Debajo sale para qué sirve el que elijas, si lo dice. Para añadir más, ve a **Catálogos** → **Tipos de documento del portal**, o pulsa ese botón en la lista de documentos.
5. Elige la **Fecha del documento**: la de la asamblea, la convocatoria o la aprobación, no la del día en que lo subes.
6. En las cuentas, los presupuestos, las memorias y los demás tipos que vayan por ejercicio, escribe el **Ejercicio**: el año al que corresponden.
7. Si quieres, añade una **Descripción** de una frase. Sale debajo del título.
8. Elige el **Estado**. Empieza en **Borrador**. Si lo publicas ya, lee antes el apartado siguiente.
9. En **Fichero**, sube el documento.
10. Pulsa **Crear**.

Se admiten ficheros PDF, XLSX, ODS y CSV de hasta 10 MB. No se admiten hojas de cálculo con macros. El nombre del fichero no se guarda: los socios lo descargan con el título del documento.

> [!TIP]
> Antes de publicarlo, abre el menú **⋯** de su fila y pulsa **Descargar** para comprobar que el fichero es el correcto. Funciona también con los borradores.

## Publicarlo

1. Abre el menú **⋯** de su fila y pulsa **Editar**.
2. En **Estado**, elige **Publicado**. Aparece la casilla **Publicar sin avisar a los socios**.
3. Déjala sin marcar para que reciban un aviso. Márcala si no hace falta, por ejemplo con un documento antiguo.
4. Pulsa **Guardar cambios**.

En el portal, los documentos salen agrupados por tipo, en el orden que tengan en **Tipos de documento del portal**, y los más recientes primero. Los tipos que van por ejercicio se agrupan además por años.

Cuando hay más de diez publicados, el portal enseña solo los cinco más recientes, por la fecha del documento, y cuántos hay de cada tipo. Los demás están en una página aparte, donde los socios los buscan por título y descripción y los filtran por tipo y por año. Un título claro y una buena descripción ayudan a encontrarlos.

## Retirarlo sin borrarlo

Edita el documento, vuelve a ponerlo en **Borrador** y guarda. Los socios dejan de verlo y su enlace deja de funcionar, pero tú lo conservas en el panel. También desaparecen de la campana los avisos que lo anunciaban.

## Sustituir el fichero

1. Edita el documento.
2. En **Sustituir el fichero**, sube el nuevo.
3. Pulsa **Guardar cambios**.

> [!WARNING]
> El fichero anterior se borra y no se guarda ninguna versión. Si queréis conservar las dos, sube la nueva como otro documento.

Sustituir el fichero no avisa a los socios. El de un acta aprobada no se puede cambiar: lo explica la guía de las actas.

## Borrar un documento

Abre el menú **⋯** de su fila, pulsa **Borrar**, marca **Entiendo que el documento y su fichero se borran para siempre** y confirma. Si solo quieres que los socios dejen de verlo, ponlo en **Borrador**.

Si era la resolución de una subvención, o la convocatoria o el acta de una asamblea, la subvención o la asamblea se queda sin ese enlace. Si era un acta aprobada, se borra también la constancia de su aprobación.

## Si algo no sale bien

- **No se admite el fichero**: comprueba el formato y el tamaño. El tipo se mira por el contenido, así que cambiar la extensión del nombre no sirve. Si es un documento de texto, guárdalo antes como PDF.
- **Falta el campo Ejercicio**: solo sale en **Cuentas anuales**, **Presupuesto**, **Memoria de actividades** y los tipos vuestros que se ordenan por ejercicio.
- **No sale el tipo que buscas**: puede que ya no se use. Míralo en **Catálogos** → **Tipos de documento del portal**.
- **No se ha podido abrir el fichero**: el almacén de ficheros no ha respondido. Prueba más tarde.
- **Está publicado y los socios no lo ven**: comprueba que el bloque **Documentos** no está oculto en los ajustes.

[[action:filament.admin.resources.documentos-de-transparencia.index|Ver los documentos]]
[[action:filament.admin.resources.documentos-de-transparencia.create|Subir un documento]]
