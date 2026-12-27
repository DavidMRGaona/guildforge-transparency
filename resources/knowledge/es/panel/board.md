---
id: transparency.panel.board
title: La junta directiva
summary: Apunta quién ocupa cada cargo, en qué orden sale en el portal y qué hacer cuando cambia la junta.
category: association
audience: panel
order: 150
keywords: [junta, junta directiva, cargo, cargos, presidencia, presidente, presidenta, vicepresidencia, secretaría, secretario, tesorería, tesorero, vocal, vocalía, mandato, renovar la junta, cambio de junta, elecciones, órgano de representación, perfil, pendiente de borrarse, nombre borrado, borrar nombre, datos personales, privacidad, antiguos cargos]
related: [transparency.panel.overview, transparency.panel.settings, core.panel.roles-and-permissions, core.panel.privacy]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
El bloque **Junta directiva** del portal muestra los cargos en vigor hoy, con el nombre de cada persona y desde cuándo lo ocupa. Se llevan en **Asociación** → **Transparencia** → **Junta directiva**.

> [!IMPORTANT]
> Apuntar un cargo aquí no da ningún permiso en la web. Los permisos se dan con los roles, en **Personas** → **Roles**.

## Añadir un cargo

1. Pulsa **Crear cargo de la junta**.
2. Escribe el **Cargo**, por ejemplo Presidencia.
3. Escribe el **Nombre para mostrar**: el que se lee en el portal. Lo ven los socios y, si la junta está en **Público** en los ajustes, cualquiera.
4. Si la persona tiene cuenta en la web, búscala por su nombre público en **Cuenta del sitio**. Es opcional: el portal enlaza entonces su perfil a quien pueda verlo.
5. Elige el **Inicio**. Deja el **Fin** vacío mientras siga en el cargo.
6. En **Orden**, escribe un número. Los más bajos salen primero.
7. Pulsa **Crear**.

## Cuando cambia la junta

No borres los cargos anteriores ni cambies el nombre de quien los ocupaba:

1. Edita el cargo que termina y pon su último día en **Fin**. Ese día todavía cuenta como vigente.
2. Crea un cargo nuevo para la persona que entra, con su **Inicio**.

Puedes hacerlo por adelantado. El portal deja de mostrar cada cargo al día siguiente de su fin y muestra el nuevo desde el día de su inicio.

El cargo terminado se conserva en el panel y deja de verse en el portal. En la lista, el filtro **Estado** separa los **Vigentes**, los **Pasados** y los **Futuros**.

## Borrar un cargo

Hazlo solo si lo creaste por error, porque se pierde del histórico. Abre el menú **⋯** de su fila, pulsa **Borrar**, marca la casilla y confirma.

## Si se borra la cuenta de alguien de la junta

Anonimizar una cuenta es borrar sus datos personales de forma definitiva. Si es la elegida en **Cuenta del sitio**, el cargo se queda sin ese enlace en ese momento. El nombre normalmente no desaparece enseguida:

- **Mientras siga en el cargo**, se conserva. Si la junta está en **Público** en los ajustes, cualquiera sigue leyendo ese nombre en internet hasta que pongas la fecha de **Fin** y ese día pase.
- **Cuando lo deja**, se conserva el tiempo que marque **Conservación de exsocios**, contado desde la fecha de **Fin**. Lo elige la administración en **Sistema** → **Configuración** → **Privacidad**.
- **Al cumplirse**, se borra solo. En su lugar, el panel dice **Nombre borrado**. El cargo y sus fechas se quedan.
- **Si el plazo ya había pasado** al anonimizar la cuenta, se borra en ese mismo momento.
- **Si la administración ha desactivado ese plazo**, el nombre no se borra: se conserva sin fecha de fin y la lista lo dice debajo del nombre. Si lo vuelve a activar, se borran los que ya lo hayan cumplido. A la persona se le dijo que podía pedir a la asociación que lo borre: si lo pide, valorad en la junta si corresponde. Para quitarlo, edita el cargo, escribe otro texto en lugar del nombre, por ejemplo "Nombre retirado", y deja sin marcar **El nombre es de otra persona**.

Mientras espera, la lista pone **Pendiente de borrarse** debajo del nombre, y su ficha dice qué día se borrará o, si ya toca, que será en la próxima pasada diaria.

> [!IMPORTANT]
> Sin fecha de **Fin**, el plazo no empieza a contar y el nombre no se borra nunca. Cuando la persona deje el cargo, ponla. Puedes corregirla hasta que el nombre se borre.

En un cargo con el nombre pendiente de borrarse pueden salir dos casillas:

- **Entiendo que el nombre se borrará y no se puede recuperar**: sale si pones una fecha de **Fin** con la que el nombre se borrará en la próxima pasada diaria. Hay que marcarla para poder guardar, así que revisa antes la fecha.
- **El nombre es de otra persona**: márcala solo si cambias el nombre porque el cargo es de otra persona, y el nuevo no se borrará. Para corregir una errata, déjala sin marcar. Si entra una persona nueva, lo normal es crear otro cargo.

Una vez borrado, en ese cargo no se puede volver a escribir un nombre ni elegir una cuenta.

Si el cargo no tenía la cuenta enlazada cuando se anonimizó, su nombre no caduca solo. Si alguien te pide que quites el suyo, valorad si corresponde. Para quitarlo, edita el cargo y cambia el nombre.

## Si algo no sale bien

- **Escribe el nombre de la otra persona o desmarca esta casilla**: has marcado **El nombre es de otra persona** sin cambiar el nombre.
- **No puedes escribir el nombre**: ya se ha borrado. Crea un cargo nuevo si hace falta.
- **La cuenta no aparece al buscarla**: se busca por el nombre público, no por el email. Una cuenta sin nombre público no sale.
- **El nombre no enlaza al perfil**: no hay ninguna cuenta en **Cuenta del sitio**, o quien mira no puede ver ese perfil por la privacidad que ha elegido la persona.
- **El bloque no sale en el portal**: no hay ningún cargo en vigor hoy, o el bloque está oculto en los ajustes.

Los cambios de la junta no avisan a los socios.

[[action:filament.admin.resources.junta-directiva.index|Ver los cargos]]
