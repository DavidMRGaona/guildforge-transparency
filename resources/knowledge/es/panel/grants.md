---
id: transparency.panel.grants
title: Subvenciones y ayudas públicas
summary: Registra las ayudas que recibe la asociación, con lo concedido, lo cobrado y su resolución.
category: association
audience: panel
order: 170
keywords: [subvención, subvenciones, ayuda, ayudas, ayuda pública, ayuntamiento, diputación, ministerio, importe, concedido, cobrado, devuelto, reintegro, resolución, dinero público, programa, año, total, tesorería, añadir desde la tesorería, enlazar, actualizar importes, llevar a mano, cobrado a mano, cobrado antes]
related: [transparency.panel.documents, transparency.panel.overview]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
En **Asociación** → **Transparencia** → **Subvenciones** se registran las ayudas públicas que ha recibido la asociación. Los socios las ven en el portal por año, con el total de cada uno.

> [!IMPORTANT]
> Este bloque solo lo ven los socios, salvo que lo pongas en **Público** en los ajustes. Entonces lo lee cualquiera, sin el enlace a la resolución. Si una ayuda os obliga a darle publicidad, haced además lo que pida su convocatoria.

## Registrar una subvención

1. Pulsa **Crear subvención**.
2. Escribe el **Organismo que la concede**, por ejemplo el ayuntamiento.
3. Escribe el **Programa o finalidad**.
4. Pon el **Año**. Empieza en el actual.
5. Escribe el **Importe concedido**, en euros y sin separador de miles, por ejemplo `1234,56`.
6. Si ya se ha cobrado algo, escribe el **Importe cobrado**. Déjalo vacío si aún no se ha cobrado o no lo sabes.
7. Si habéis tenido que devolver algo, escribe el **Importe devuelto**. En el portal solo sale si lo hay.
8. Si tenéis la resolución, elígela en **Resolución**. Tiene que estar subida antes en **Transparencia**. Los socios solo ven el enlace si está publicada.
9. Pulsa **Crear**.

Se guarda y se ve al momento: las subvenciones no tienen borrador, y registrarlas no avisa a los socios.

Cuando llegue el dinero, edita la subvención y rellena el **Importe cobrado**.

## Traerlas de la tesorería

Si la web tiene la tesorería, no hace falta escribirlas dos veces. Puedes traer las que allí están **Concedida**, **Justificada** o **Cerrada**, sean del año que sean. Ninguna sale sola en el portal.

1. Pulsa **Añadir desde la tesorería**.
2. Elige la subvención. Si sale **Puede que ya esté en el portal**, mira si es la misma que nombra. Si lo es, cierra la ventana y enlázala, como se explica abajo.
3. Revisa el organismo, la finalidad y el año. Se escribieron para las cuentas y pueden nombrar a personas.
4. Si sale **Revisa lo cobrado**, mira si falta dinero en la tesorería, como se explica abajo.
5. Si el bloque es **Público**, marca la casilla.
6. Pulsa **Añadir al portal**.

**Si ya la tenías escrita a mano**, abre su menú **⋯** y pulsa **Enlazar con la tesorería**. Conserva sus textos, su año y su resolución, y toma los importes. Si lo cobrado que tenías escrito es más de lo que dice la tesorería, se queda el tuyo y **Escribir lo cobrado a mano** sale marcada.

### Qué cambia solo y qué no

- **Los importes** se ponen al día cada hora. Si tienes prisa, pulsa **Actualizar importes**. Lo cobrado no, si está marcada **Escribir lo cobrado a mano**.
- **Los textos y el año** no cambian aunque se corrijan en la tesorería. Edítalos aquí.

### Si en la tesorería falta dinero cobrado

La tesorería solo cuenta lo que alguien ha apuntado en ella. Si la subvención ya estaba en marcha al empezar a usarla, puede faltar dinero, y el portal diría que se ha cobrado menos, o nada.

**Lo mejor es completarlo en la tesorería.** Quien la lleva puede hacerlo en la ficha de la subvención, en **Antes de empezar a usar la tesorería**:

- **Cobrado antes**: lo que llegó antes del primer ejercicio.
- **Pendientes de la apertura**: si al abrir la tesorería se dejó el cobro como pendiente, hay que elegirlo en ese campo. Lo que llegue por él contará solo.

Si el dinero llegó después, se apunta en el libro y se dice en la entrada de qué subvención es. Un ingreso que no lo dice no cuenta.

El portal lo pone al día solo, como los demás importes.

**Si no se puede**, marca **Escribir lo cobrado a mano**, al traerla, al enlazarla o al editarla, y pon todo lo cobrado hasta hoy. Si dejas el importe vacío, el portal no dice nada de lo cobrado.

Desde entonces lo cobrado no cambia solo: corrígelo tú si llega más dinero. Lo concedido y lo devuelto siguen a la tesorería. Si más adelante lo completan allí, quita la marca y guarda. Lo cobrado vuelve a ser lo que diga la tesorería, aunque sea 0 €.

### Si la tesorería deja de responder

El portal sigue enseñando lo que tenía. Pasado un día sin poder leerla, dice de qué fecha son: "Importes a 10 de abril de 2027". Si lo cobrado está escrito a mano, añade "salvo lo cobrado". Si no va a volver, abre el menú **⋯** de cada una y pulsa **Llevar a mano**. Desde entonces los importes se escriben aquí.

## Borrar una subvención

Abre el menú **⋯** de su fila, pulsa **Borrar**, marca **Entiendo que se borra y no se puede deshacer** y confirma. El documento de la resolución no se borra.

## Si algo no sale bien

- **"Alguien ha cambiado o borrado esta subvención"**: otra persona la ha cambiado mientras la tenías abierta. No se ha guardado nada. Recarga la página, mira qué pone y repite el cambio.
- **No se admite el importe**: quita los puntos de los miles y el símbolo del euro. Escribe `1234,56`, no `1.234,56 €`.
- **El importe cobrado no puede ser mayor que el concedido**: revisa los dos importes.
- **"No sale en el portal: la tesorería ya no la da por concedida"**: allí ha vuelto a **Solicitada**, está **Denegada** o se ha borrado. Si se corrige, vuelve a salir. Si no se concedió, bórrala también aquí. Si debe seguir, pulsa **Llevar a mano**.
- **No sale una de la tesorería en la lista**: no está concedida, o ya está en el portal.
- **No puedes escribir los importes**: los pone la tesorería. Pulsa **Llevar a mano** en su menú, o marca **Escribir lo cobrado a mano** si solo quieres cambiar ese. Si en la tesorería falta dinero cobrado, lo mejor es completarlo allí.
- **El bloque no sale en el portal**: no hay ninguna subvención registrada, la tesorería ya no da por concedida ninguna de las que hay, o está oculto en los ajustes.

[[action:filament.admin.resources.subvenciones.index|Ver las subvenciones]]
