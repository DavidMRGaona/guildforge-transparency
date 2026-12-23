---
id: transparency.panel.settings
title: 'Ajustes del portal: bloques, presentación y datos'
summary: Elige qué bloques ven los socios, decide si recibís propuestas, escribe la presentación y rellena los datos de la asociación.
category: association
audience: panel
order: 190
keywords: [ajustes, configuración, configurar, ocultar bloque, mostrar bloque, bloques, asambleas celebradas, presentación, texto de presentación, enlace, enlaces, poner un enlace, enlace con nombre, datos de la asociación, denominación, nombre de la asociación, cif, registro, domicilio, fecha de constitución, ámbito, fines, cargos gratuitos, cargos retribuidos, socios en cifras, número de socios, cuotas vigentes, propuestas, recibir propuestas, orden del día]
related: [transparency.panel.overview, transparency.panel.requests, transparency.panel.proposals, transparency.panel.member-notices, core.panel.legal-pages]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
En el menú lateral, abre **Sistema**, elige **Configuración** y después **Transparencia**. Al terminar, pulsa **Guardar**.

## Elegir los bloques

En **Bloques del portal**, desactiva los que no quieras mostrar. **Normas de la asociación** no está en la lista porque se muestra siempre.

> [!IMPORTANT]
> Ocultar un bloque no retira lo que contiene. Sin el bloque **Documentos**, la página que los enseña todos lleva al portal, pero los documentos publicados se siguen abriendo desde su enlace, y las actas, la convocatoria o la resolución siguen saliendo junto a su asamblea o su subvención. Para que los socios dejen de ver un documento, ponlo en **Borrador**.

Un bloque oculto tampoco avisa: con **Documentos** o **Próxima asamblea** desactivados, publicar un documento o convocar una asamblea no envía nada a los socios.

**Próxima asamblea** y **Asambleas celebradas** son dos bloques distintos: puedes ocultar uno y dejar el otro. Con **Próxima asamblea** oculta, las propuestas nuevas de los socios son para una próxima asamblea, sin decir cuál.

Con **Preguntar a la junta** desactivado, la web no admite solicitudes nuevas. Cada socio sigue viendo las que ya hizo.

## Recibir propuestas para el orden del día

En **Propuestas para el orden del día**, activa **Recibir propuestas de los socios** si queréis que sugieran puntos a la junta desde el portal. Empieza desactivado.

Se reciben también sin ninguna asamblea convocada. Si lo desactivas, la web no admite propuestas nuevas y cada socio sigue viendo las que ya hizo.

## Escribir la presentación

El **Texto de presentación** es lo primero que se lee en el portal. Es texto sin formato: separa los párrafos con una línea en blanco. Si lo dejas vacío, no sale nada.

### Poner enlaces

Una dirección web escrita tal cual se convierte en un enlace. Si prefieres que se vea un nombre, escríbelo entre corchetes y pon detrás la dirección entre paréntesis, sin espacios:

`Lee antes [los estatutos](/transparencia/estatutos).`

En el portal se lee "Lee antes los estatutos.", con el enlace en "los estatutos". También sirve en los **Fines** de la asociación.

La dirección puede ser:

- De otra web, completa y empezando por `https://`.
- De esta web, solo la parte que va detrás del dominio, empezando por `/`.

## Rellenar los datos de la asociación

El bloque reúne datos de dos sitios:

- La **Denominación** (allí, **Nombre de la asociación**), el **CIF** (allí, **CIF/NIF**), el **Registro** y el **Domicilio social** salen de los textos legales de la web. Se cambian en **Sitio web** → **Páginas legales** → **Datos de la asociación**. Si puedes editarlas, el botón **Abrir las páginas legales** te lleva allí.
- La **Fecha de constitución**, el **Ámbito territorial**, los **Fines** y si los **Cargos de la junta** son gratuitos o retribuidos se escriben en esta página. Copia lo que digan los estatutos.

Un dato vacío no se muestra. Tampoco el de ejemplo que trae la web al instalarla.

## Socios en cifras

Este bloque se calcula solo cada vez que alguien abre el portal. Muestra cuántos socios hay y las cuotas vigentes, y dice de dónde sale el número: del libro de socios o de las cuentas de la web con el rol {{association_role}}. Si uno de los dos datos no se puede calcular, no sale.

## Si algo no sale bien

- **Al guardar dice que otra persona ha cambiado un ajuste**: alguien ha guardado ese mismo ajuste mientras tenías la página abierta. No se ha guardado nada tuyo. En ese campo se pierde lo que habías escrito y sale el valor actual. El resto de tus cambios sigue en la página. Revísalo y guarda otra vez.
- **No se pueden leer los ajustes guardados**: no se puede guardar para no borrar lo que hay. Inténtalo de nuevo en un momento.
- **Un enlace sale con sus corchetes**: puede ser por tres motivos.
  - La dirección no vale. Comprueba que empieza por `https://` o por `/` y que no tiene espacios.
  - El nombre lleva dentro otros corchetes, como en `[Acta [2026]](/ayuda)`. Quítalos o cámbialos por paréntesis.
  - El nombre parece otra dirección web, y engañaría a quien lo pulsa. Pasa también con una palabra pegada a un punto, como "1.Bases", cuando el enlace lleva a otra web. Pon un espacio detrás del punto o cambia el nombre.
- **Un dato legal pone "Sin rellenar: no se muestra"**: rellénalo en las páginas legales o pídeselo a quien las lleve.

[[action:filament.admin.configuracion.pages.transparencia|Abrir los ajustes]]
[[action:filament.admin.pages.legal-pages-settings|Abrir las páginas legales|if=pages.manage]]
