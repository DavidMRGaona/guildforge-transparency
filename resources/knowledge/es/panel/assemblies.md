---
id: transparency.panel.assemblies
title: Convocar, cambiar y cerrar una asamblea
summary: Apunta una asamblea para que los socios la vean, cambia sus datos o desconvócala, y márcala como celebrada con su acta.
category: association
audience: panel
order: 160
keywords: [asamblea, asambleas, asamblea general, ordinaria, extraordinaria, primera convocatoria, segunda convocatoria, quórum, convocar, convocatoria, cambiar fecha, aplazar, cambiar hora, cambiar lugar, desconvocar, cancelar, anular, orden del día, puntos, en línea, videollamada, online, calendario, celebrada, asambleas celebradas, asambleas anteriores, marcar como celebrada, añadir acta, último día, plazo, proponer puntos, propuestas]
related: [transparency.panel.member-notices, transparency.panel.minutes, transparency.panel.proposals, transparency.panel.documents]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
Las asambleas generales se apuntan en **Asociación** → **Transparencia** → **Asambleas**. El portal muestra la próxima que esté convocada, que los socios pueden añadir a su calendario, y debajo las que ya se han celebrado, con sus actas.

> [!WARNING]
> Apuntarla aquí no sustituye a la convocatoria que marquen vuestros estatutos. Quién convoca, con cuánta antelación y por qué medio lo dicen ellos.

## Convocar una asamblea

1. En **Asambleas**, pulsa **Crear asamblea**.
2. Elige el **Tipo**: **Ordinaria** o **Extraordinaria**.
3. Elige la **Fecha y hora**. Si hay dos convocatorias, es la de la primera.
4. Si vuestros estatutos prevén una **Segunda convocatoria**, elige también su fecha y su hora. Es opcional.
5. Escribe el **Lugar**, el **Enlace para asistir en línea** o los dos. El enlace tiene que empezar por `https://`.
6. En **Orden del día**, escribe un punto en cada campo. Pulsa **Añadir un punto** para el siguiente. Hace falta al menos uno y caben hasta 30.
7. Si tenéis la convocatoria en un documento, elígela en **Convocatoria**. Tiene que estar subida antes en **Transparencia**, con el tipo **Convocatoria**. Los socios solo ven el enlace si está publicada. Al publicarla, marca **Publicar sin avisar a los socios** si no quieres que reciban dos avisos.
8. Si recibís propuestas de los socios, puedes poner el **Último día para proponer puntos**. Es opcional.
9. Deja el **Estado** en **Convocada**.
10. Pulsa **Crear**.

Los socios la ven en el portal en cuanto pulsas **Crear**: las asambleas no tienen borrador. Lo que tarda unos diez minutos es el aviso, en la campana y por correo. Si la asamblea empieza antes, sale al momento. Si no quieres que salga, marca antes **Guardar sin avisar a los socios**.

Si hay dos asambleas el mismo día, por ejemplo una ordinaria y después una extraordinaria, el portal muestra las dos.

## La segunda convocatoria

Tiene que ser posterior a la primera. Los socios la leen debajo de la fecha: solo la hora si es el mismo día, o la fecha entera si es otro. También sale en los avisos y en la descripción del evento del calendario, que empieza siempre en la primera.

Si es otro día, la asamblea sigue en **Próxima asamblea** hasta que acabe el día de la segunda. Si se celebra en la primera, márcala como **Celebrada** y deja de salir ahí.

> [!TIP]
> Algunos estatutos piden un tiempo mínimo entre las dos, por ejemplo media hora. La web solo comprueba que la segunda sea posterior: mira tú que se cumpla el plazo.

Para quitarla, pulsa la **X** que sale en el campo cuando tiene fecha, **Quitar la segunda convocatoria**, y guarda los cambios.

## El último día para proponer puntos

Las propuestas de los socios que llegan hasta ese día, incluido, son para esta asamblea. Las que llegan después son para una próxima. Si lo dejas vacío, se admiten para esta hasta que empiece.

Solo cuenta para la próxima asamblea convocada, y si en los ajustes están activados **Recibir propuestas de los socios** y **Próxima asamblea**. Cambiarlo no avisa a nadie. Para quitarlo, pulsa la **X** de su campo y guarda los cambios.

> [!TIP]
> Muchos estatutos piden que la convocatoria lleve ya el orden del día. Si es vuestro caso, pon aquí el día de la convocatoria, o uno anterior. Lo que llegue después queda para una próxima asamblea.

## Cambiar sus datos

1. Abre el menú **⋯** de la asamblea y pulsa **Editar**.
2. Cambia lo que necesites y pulsa **Guardar cambios**.

Si cambian la fecha, la hora, la segunda convocatoria, el lugar o el enlace, los socios reciben un aviso con lo que había antes y lo que hay ahora. Cambiar el tipo, el orden del día o la convocatoria no avisa.

Para que un cambio no avise, marca **Guardar sin avisar a los socios**. Si ya hay un aviso esperando, sale igual y lo incluye.

> [!TIP]
> Si solo se aplaza, cambia la fecha en lugar de desconvocarla, y la segunda convocatoria si la hay. Los socios que ya la añadieron a su calendario tienen que volver a añadirla: su calendario no se entera solo.

## Desconvocarla

1. Abre el menú **⋯** de la asamblea y pulsa **Desconvocar**.
2. Marca **Entiendo que la asamblea queda desconvocada**.
3. Pulsa **Desconvocar**.

Deja de salir en el portal, y los socios reciben un aviso de que no se celebra, también si la convocaste sin avisar. Si no quieres que salga, marca **Desconvocar sin avisar a los socios**.

Si el aviso de la convocatoria todavía estaba esperando, no sale ninguno de los dos.

Si fue un error, edítala y vuelve a ponerla en **Convocada**. Los socios reciben de nuevo el aviso de la convocatoria, salvo que el de que no se celebra todavía estuviera esperando. Entonces solo sale un aviso si algo es distinto de lo último que se les contó.

## Después de celebrarla

1. Edita la asamblea, cambia el **Estado** a **Celebrada** y pulsa **Guardar cambios**.
2. Cuando tengas el acta, abre el menú **⋯** de la asamblea y pulsa **Añadir acta**. Se abre el formulario de un documento nuevo, con el tipo y la asamblea ya elegidos.

El estado no cambia solo. Hasta que la marques, los socios no la ven en **Asambleas celebradas**, y tampoco puedes elegirla como la asamblea que aprobó un acta. Marcarla no avisa a los socios.

Solo se puede marcar como celebrada una asamblea que ya ha empezado.

En **Asambleas celebradas**, los socios ven la última abierta y las anteriores plegadas por año. De cada una leen la fecha, el lugar, el orden del día, la convocatoria si está publicada y las actas publicadas. La segunda convocatoria y el enlace para asistir en línea dejan de verse.

## Las que se quedan sin marcar

Desde el día siguiente a una asamblea que sigue en **Convocada**, o al de su segunda convocatoria si la tiene, la lista de **Asambleas** muestra arriba el aviso **Una asamblea ya pasada sigue como convocada**. Si hay varias, dice cuántas son.

Pulsa el nombre de cada una para abrirla. Márcala como **Celebrada** o, si no se celebró, desconvócala. El aviso enlaza las cinco más recientes. Si hay más, **Ver las … asambleas** abre la lista con todas ellas.

## Apuntar asambleas antiguas

Puedes apuntar las de años anteriores para que los socios encuentren sus actas. Pulsa **Crear asamblea**, pon su fecha y elige **Celebrada** en **Estado**. El tipo, el lugar o el enlace y el orden del día también son obligatorios. No avisa a los socios.

## Borrar una asamblea

Hazlo solo si la creaste por error, porque no se puede recuperar. Abre su menú **⋯**, pulsa **Borrar**, marca la casilla y confirma. Si estaba convocada y aún no se ha celebrado, los socios reciben un aviso de que no se celebra, igual que al desconvocarla. Si no quieres que salga, marca **Borrar sin avisar a los socios**. Sus actas no se borran: pierden el vínculo con la asamblea y siguen en **Documentos**. El diálogo te dice cuántas tiene. Las propuestas de los socios para ella también se conservan, con la marca **(borrada)**.

## Si algo no sale bien

- **La asamblea no sale en el portal**: tiene que estar en **Convocada**, y su fecha o la de su segunda convocatoria tiene que ser hoy o más adelante. Si hay otra antes, sale la otra. Comprueba también que el bloque **Próxima asamblea** no está oculto en los ajustes.
- **Una asamblea solo puede estar celebrada si ya ha empezado**: revisa la fecha o deja el estado en **Convocada**.
- **Una asamblea celebrada no sale en el portal**: comprueba que su **Estado** es **Celebrada** y que el bloque **Asambleas celebradas** no está oculto en los ajustes.
- **Tu documento no sale en Convocatoria**: comprueba en **Transparencia** que su tipo es **Convocatoria**.
- **Escribe el lugar, el enlace para asistir en línea o los dos**: falta decir dónde se celebra.
- **La segunda convocatoria tiene que ser posterior a la primera**: revisa las dos fechas. Si has aplazado la primera, cambia también la segunda o quítala con la **X** de su campo.
- **El último día para proponer puntos no puede ser posterior al de la asamblea**: pon ese mismo día o uno anterior.

[[action:filament.admin.resources.asambleas.index|Ver las asambleas]]
[[action:filament.admin.resources.asambleas.create|Convocar una asamblea]]
