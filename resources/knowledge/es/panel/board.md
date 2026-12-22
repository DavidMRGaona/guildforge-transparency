---
id: transparency.panel.board
title: La junta directiva
summary: Apunta quién ocupa cada cargo, en qué orden sale en el portal y qué hacer cuando cambia la junta.
category: association
audience: panel
order: 150
keywords: [junta, junta directiva, cargo, cargos, presidencia, presidente, presidenta, vicepresidencia, secretaría, secretario, tesorería, tesorero, vocal, vocalía, mandato, renovar la junta, cambio de junta, elecciones, órgano de representación, perfil]
related: [transparency.panel.overview, transparency.panel.settings, core.panel.roles-and-permissions]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
El bloque **Junta directiva** del portal muestra los cargos en vigor hoy, con el nombre de cada persona y desde cuándo lo ocupa. Se llevan en **Asociación** → **Transparencia** → **Junta directiva**.

> [!IMPORTANT]
> Apuntar un cargo aquí no da ningún permiso en la web. Los permisos se dan con los roles, en **Personas** → **Roles**.

## Añadir un cargo

1. Pulsa **Crear cargo de la junta**.
2. Escribe el **Cargo**, por ejemplo «Presidencia».
3. Escribe el **Nombre para mostrar**: el que verán los socios.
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

## Si algo no sale bien

- **La cuenta no aparece al buscarla**: se busca por el nombre público, no por el email. Una cuenta sin nombre público no sale.
- **El nombre no enlaza al perfil**: no hay ninguna cuenta en **Cuenta del sitio**, o quien mira no puede ver ese perfil por la privacidad que ha elegido la persona.
- **El bloque no sale en el portal**: no hay ningún cargo en vigor hoy, o el bloque está oculto en los ajustes.

Los cambios de la junta no avisan a los socios.

[[action:filament.admin.resources.junta-directiva.index|Ver los cargos]]
