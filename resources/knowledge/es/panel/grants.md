---
id: transparency.panel.grants
title: Subvenciones y ayudas públicas
summary: Registra las ayudas que recibe la asociación, con lo concedido, lo cobrado y su resolución.
category: association
audience: panel
order: 170
keywords: [subvención, subvenciones, ayuda, ayudas, ayuda pública, ayuntamiento, diputación, ministerio, importe, concedido, cobrado, resolución, dinero público, programa, año, total]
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
7. Si tenéis la resolución, elígela en **Resolución**. Tiene que estar subida antes en **Transparencia**. Los socios solo ven el enlace si está publicada.
8. Pulsa **Crear**.

Se guarda y se ve al momento: las subvenciones no tienen borrador, y registrarlas no avisa a los socios.

Cuando llegue el dinero, edita la subvención y rellena el **Importe cobrado**.

## Borrar una subvención

Abre el menú **⋯** de su fila, pulsa **Borrar**, marca **Entiendo que se borra y no se puede deshacer** y confirma. El documento de la resolución no se borra.

## Si algo no sale bien

- **No se admite el importe**: quita los puntos de los miles y el símbolo del euro. Escribe `1234,56`, no `1.234,56 €`.
- **El importe cobrado no puede ser mayor que el concedido**: revisa los dos importes.
- **El bloque no sale en el portal**: no hay ninguna subvención registrada, o está oculto en los ajustes.

[[action:filament.admin.resources.subvenciones.index|Ver las subvenciones]]
