---
id: transparency.panel.settings
title: 'Ajustes del portal: quién ve cada parte, presentación y datos'
summary: Elige qué partes ve cualquiera, cuáles solo los socios y cuáles nadie, decide si recibís propuestas, escribe la presentación y rellena los datos de la asociación.
category: association
audience: panel
order: 190
keywords: [ajustes, configuración, configurar, público, hacer público, portal público, abrir el portal, solo socios, quién puede ver, sin iniciar sesión, estatutos públicos, google, buscadores, ocultar bloque, mostrar bloque, bloques, asambleas celebradas, presentación, texto de presentación, enlace, enlaces, poner un enlace, enlace con nombre, datos de la asociación, denominación, nombre de la asociación, cif, registro, domicilio, fecha de constitución, ámbito, fines, cargos gratuitos, cargos retribuidos, socios en cifras, número de socios, cuotas vigentes, propuestas, recibir propuestas, orden del día]
related: [transparency.panel.overview, transparency.panel.requests, transparency.panel.proposals, transparency.panel.member-notices, core.panel.legal-pages]
conditions:
  permissions:
    all: ['transparency:transparency.manage']
---
En el menú lateral, abre **Sistema**, elige **Configuración** y después **Transparencia**. Al terminar, pulsa **Guardar**.

## Elegir quién ve cada parte

En **Quién ve cada parte del portal**, elige una opción para cada una:

- **Oculto**: no la ve nadie.
- **Solo socios**: la ven los socios con la sesión iniciada. Es como empiezan todas.
- **Público**: la lee cualquiera, también quien no tiene cuenta en la web.

| Parte | Se puede ocultar | Se puede hacer pública |
|---|---|---|
| **Presentación**, **Datos de la asociación**, **Número de socios** y **Cuotas** | Sí | Sí |
| **Estatutos** y **Normas de régimen interno** | No | Sí, solo la versión vigente |
| **Junta directiva** | Sí | Sí, marcando una casilla |
| **Subvenciones y ayudas públicas** | Sí | Sí, sin el enlace a la resolución |
| **Próxima asamblea**, **Asambleas celebradas**, **Documentos** y **Preguntar a la junta** | Sí | No |

Cambiar quién ve una parte no avisa a los socios. El buscador de la web sigue estos ajustes: cada persona encuentra solo lo que puede leer en el portal, y lo que está oculto no lo encuentra nadie.

### Hacer público algo

1. En la parte que quieras abrir, elige **Público**.
2. Si es la **Junta directiva**, marca la casilla que dice que los nombres se publican en internet. Antes, cuéntaselo a quienes tienen los cargos.
3. Pulsa **Guardar**.
4. Si sale **El enlace del menú no lo ven los visitantes**, pulsa **Abrir el menú de la web**, edita el enlace **Transparencia** y pon su visibilidad en **Público**. Si no lo cambias, a las partes públicas solo se llega con su dirección.

Quien no es socio lee las partes públicas en `/transparencia`. Al final, una frase le dice qué más pueden ver los socios, por ejemplo: "Los socios pueden ver también las asambleas, los documentos y otros apartados.". Nombra dos partes como mucho, de las que estén en **Solo socios**, y nunca dice lo que hay dentro ni si están vacías. Si recibís propuestas para el orden del día, cuentan como una parte más. Las ocultas y la **Presentación** no se mencionan.

Junto a la frase, quien no ha iniciado sesión tiene el botón **Iniciar sesión**, salvo que la web tenga desactivado el inicio de sesión, y quien tiene pendiente verificar su correo, **Verificar mi correo**. Una cuenta que no es de socio lee la frase sin botón. Si no hay ninguna parte que nombrar, la frase no sale.

De los estatutos y las normas públicas lee el texto vigente, con su índice y su buscador. No ve las propuestas, las versiones anteriores ni la copia diligenciada. Sus artículos salen también en el buscador de la web.

> [!IMPORTANT]
> Lo que se publica en internet se puede copiar. Si después lo pones en **Solo socios**, la web deja de enseñarlo al momento, pero no puedes retirar las copias que ya se hayan hecho.

### Salir en Google y otros buscadores

**Dejar que las partes públicas salgan en Google y otros buscadores** empieza desactivado: cualquiera con la dirección puede leerlas, pero los buscadores no las enseñan. Actívalo si quieres que se encuentren desde fuera. Tardan un tiempo en salir, y también en desaparecer si lo desactivas.

### Lo que no hace ocultar

> [!IMPORTANT]
> Ocultar una parte no retira lo que contiene. Sin **Documentos**, la página que los enseña todos lleva al portal, pero los documentos publicados se siguen abriendo desde su enlace, y las actas, la convocatoria o la resolución siguen saliendo junto a su asamblea o su subvención. Para que los socios dejen de ver un documento, ponlo en **Borrador**.

Una parte oculta tampoco avisa: con **Documentos** o **Próxima asamblea** ocultos, publicar un documento o convocar una asamblea no envía nada a los socios.

**Próxima asamblea** y **Asambleas celebradas** van por separado: puedes ocultar una y dejar la otra. Con **Próxima asamblea** oculta, las propuestas nuevas de los socios son para una próxima asamblea, sin decir cuál.

Con **Preguntar a la junta** oculto, la web no admite solicitudes nuevas. Cada socio sigue viendo las que ya hizo.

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

Este bloque se calcula solo cada vez que alguien abre el portal. Muestra cuántos socios hay y las cuotas vigentes, cada dato con su opción en **Número de socios** y **Cuotas**, y dice de dónde sale el número: del libro de socios o de las cuentas de la web con el rol {{association_role}}. Si uno de los dos datos no se puede calcular, no sale.

El título depende de lo que se muestre a quien lo lee:

- **Socios en cifras**, con el número y las cuotas.
- **Cuotas vigentes**, solo con las cuotas.
- **Número de socios**, solo con el número.

Debajo de cada cuota pone para qué tipo de socio es, salvo que su nombre ya lo diga, como en "Cuota de socio regular".

## Si algo no sale bien

- **Sale "No se ha guardado nada"**: falta algo por rellenar o hay un dato que no vale. El aviso dice qué campos revisar, y junto a cada uno sale el motivo. Lo que has cambiado sigue en la página, pero no se guarda hasta que lo corrijas y pulses otra vez **Guardar**.
- **Me pide marcar la casilla de la junta**: hace falta para ponerla en **Público**. Solo se pide al hacer ese cambio. Mientras no la marques, tampoco se guarda lo demás.
- **Una parte pública no la ve quien no es socio**: comprueba que tiene algo que mostrar. Como para los socios, un bloque vacío no sale.
- **Al guardar dice que otra persona ha cambiado un ajuste**: alguien ha guardado ese mismo ajuste mientras tenías la página abierta. No se ha guardado nada tuyo. En ese campo se pierde lo que habías escrito y sale el valor actual. El resto de tus cambios sigue en la página. Revísalo y guarda otra vez.
- **No se pueden leer los ajustes guardados**: no se puede guardar para no borrar lo que hay. Inténtalo de nuevo en un momento.
- **Un enlace sale con sus corchetes**: puede ser por tres motivos.
  - La dirección no vale. Comprueba que empieza por `https://` o por `/` y que no tiene espacios.
  - El nombre lleva dentro otros corchetes, como en `[Acta [2026]](/ayuda)`. Quítalos o cámbialos por paréntesis.
  - El nombre parece otra dirección web, y engañaría a quien lo pulsa. Pasa también con una palabra pegada a un punto, como "1.Bases", cuando el enlace lleva a otra web. Pon un espacio detrás del punto o cambia el nombre.
- **Un dato legal pone "Sin rellenar: no se muestra"**: rellénalo en las páginas legales o pídeselo a quien las lleve.

[[action:filament.admin.configuracion.pages.transparencia|Abrir los ajustes]]
[[action:filament.admin.pages.legal-pages-settings|Abrir las páginas legales|if=pages.manage]]
