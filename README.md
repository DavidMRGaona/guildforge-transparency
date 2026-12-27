# Transparencia

Portal de transparencia de la asociación en la plataforma GuildForge, para los socios y, en las partes que cada asociación elija, para cualquiera: documentos de la asociación (estatutos, actas, cuentas, presupuestos y memorias), junta directiva, asambleas, subvenciones recibidas, solicitudes a la junta de documentos o de información y, si la junta lo activa, propuestas de los socios para el orden del día.

Ayuda a cumplir el derecho de los socios a ser informados de la composición de los órganos de gobierno, del estado de cuentas y del desarrollo de la actividad (artículo 21 de la Ley Orgánica 1/2002, reguladora del Derecho de Asociación), y a acceder a su documentación (artículo 14.2).

## Requisitos

- GuildForge core `^3.132.0`
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

Los ficheros van al almacén privado del core, que necesita Cloudinary configurado. El planificador y el worker de colas del core tienen que estar en marcha: sin ellos no salen los avisos a los socios ni se borran a su hora los nombres de los cargos.

El módulo no depende de ningún otro: si hay alguno que lleve el libro de socios o las cuotas, el bloque **Socios en cifras** lee sus datos a través del core.

## Instalación

1. Descarga `transparency-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-transparency` en GitHub.
2. En el panel, activa el modo mantenimiento (*Sistema → Configuración → Configuración del sitio*, pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar**, sube el ZIP y pulsa **Instalar / actualizar**.
4. Pulsa **Habilitar** en el módulo. La primera vez ejecuta sus migraciones y añade a la cabecera de la web el enlace **Transparencia**, que solo ven los socios.
5. Da el permiso **Gestionar el portal de transparencia** a los roles de la junta (ver el apartado Permiso).
6. Rellena los ajustes en *Sistema → Configuración → Transparencia*.
7. Desactiva el modo mantenimiento.

Las versiones nuevas se aplican desde **Actualizaciones de módulos**, también con el modo mantenimiento activo, o con `php artisan module:update transparency`.

### En desarrollo

Con el repositorio clonado en `src/modules/transparency` y desde `src/`:

```bash
php artisan module:discover
php artisan module:enable transparency
```

## Permiso

Un solo permiso, **Gestionar el portal de transparencia** (`transparency:transparency.manage`), abre todo el panel del módulo, borradores, solicitudes y ajustes incluidos. No se sugiere para ningún rol: la administración lo da en el editor de roles.

Leer el portal no depende de ningún permiso. El core decide en cada petición si la cuenta es socia. Quien no lo es, administración incluida, lee solo las partes públicas (ver el apartado Partes públicas). En lo demás ve "Esta sección es solo para socios" con un 403 o, sin sesión, la página para iniciarla.

## Portal

`/transparencia` muestra, en este orden: presentación, normas de la asociación, próxima asamblea, asambleas celebradas, datos de la asociación, junta directiva, socios en cifras, subvenciones, documentos, **Preguntar a la junta** y, si está activado, **Proponer un punto para el orden del día**.

- **Fecha de cada bloque**: "Actualizado el …" es el día, en la zona horaria del sitio, del último cambio de lo que el bloque muestra ahora.
  - No la mueve lo que solo se ve en el panel: un borrador, la fecha futura en la que acabará un cargo, una resolución sin publicar, un acta en borrador o la copia de una propuesta de normas.
  - Tampoco la mueve que se retire algo, como despublicar un documento, borrar una subvención o quitarle la convocatoria a una asamblea.
  - La junta es la excepción, porque su composición es lo que se consulta: un cargo cuenta desde el día en que empieza y, cuando termina, desde el día siguiente al último. Corregir un final apuntado por error también cuenta.
  - Límite conocido: cambiar cualquier dato de un documento enlazado, como su descripción, mueve también la fecha de las subvenciones o de las asambleas que lo enlazan.
  - Límite conocido: si se vincula un acta ya publicada a una asamblea y después se despublica, **Asambleas celebradas** conserva la fecha del día en que se vinculó.
- **Presentación**: un texto sin formato que se escribe en los ajustes. Como en los fines de la asociación, las direcciones web se convierten en enlaces y se les puede poner nombre: `[los estatutos](/transparencia/estatutos)`. Solo se admiten direcciones `https://` y rutas del propio sitio que empiecen por `/`. Lo que no sea un enlace válido se queda como texto, también un nombre que parezca una dirección web distinta de la del enlace, y las direcciones que lleve se enlazan a sí mismas, como cualquier otra.
- **Datos de la asociación**: la denominación, el CIF, el registro y el domicilio salen de las páginas legales del sitio (*Sitio web → Páginas legales → Datos de la asociación*). La fecha de constitución, el ámbito, los fines y si los cargos son gratuitos o retribuidos se escriben en los ajustes del portal. No se muestra un dato vacío ni el de ejemplo con el que se instala la plataforma. Sin ninguno, no hay bloque.
- **Socios en cifras**: el número de socios y las cuotas vigentes, de hoy, leídos a través de los contratos del core. El número dice si sale del libro de socios o de las cuentas con el rol de socio. Son independientes: si uno no se puede leer, no se muestra, nunca como un cero. El título del bloque sale de lo que se muestra, lea quien lea: **Socios en cifras** con los dos datos, **Cuotas vigentes** solo con las cuotas y **Número de socios** solo con el número. El tipo de socio de una cuota se omite cuando su nombre ya lo dice.

### Partes públicas

En los ajustes, cada parte del portal es para nadie, solo para los socios o para cualquiera. Sin tocar nada, todo es solo para los socios.

| Parte | Oculta | Pública |
|---|---|---|
| Presentación, datos de la asociación, número de socios y cuotas | Sí | Sí |
| Estatutos y normas de régimen interno, cada uno por separado | No | Sí, solo la versión vigente |
| Junta directiva | Sí | Sí, con una casilla obligatoria |
| Subvenciones | Sí | Sí, sin el enlace a la resolución |
| Próxima asamblea, asambleas celebradas, documentos y **Preguntar a la junta** | Sí | No |

- **Qué ve quien no es socio**: las partes públicas, dibujadas como para los socios, y al final una franja que dice qué más pueden ver los socios. Nombra dos partes como mucho, en este orden: asambleas, documentos, junta directiva y las demás según salen en la página. Si hay más, añade "y otros apartados". El servidor solo envía esos nombres. Salen de los ajustes: nunca dicen si hay algo dentro, cuánto ni cuándo cambió. No cuentan las partes ocultas ni la presentación, y sin ninguna parte solo para socios no hay franja.
- **Cómo entrar**: la franja lleva a iniciar sesión a quien no la tiene iniciada, salvo que el sitio tenga desactivado el inicio de sesión, y a verificar el correo a quien lo tiene pendiente. A una cuenta que no es socia no le ofrece ningún botón.
- **Quién cuenta como tal**: quien no ha iniciado sesión, una cuenta que no es socia, un antiguo socio, quien tiene pendiente verificar el correo y cualquiera de quien no se pueda comprobar si es socio.
- **Lo que no es público** ni se calcula ni se envía. Tampoco la fecha "Actualizado el …" de las normas y las subvenciones, porque la mueven también la copia, la propuesta y la resolución. Los datos tampoco llevan el identificador de las normas ni de las subvenciones, que dice cuándo se escribieron.
- **Normas públicas**: `/transparencia/estatutos` o `/transparencia/normas-de-regimen-interno` con el texto vigente, su índice y su buscador. Pedir una versión con `?version=`, exista o no, responde como una página para socios.
- **Siempre exigen ser socio**, sea cual sea el ajuste: la página de documentos, las descargas, la copia de las normas, el fichero de calendario, las solicitudes y las propuestas.
- **Sin nada público**, el portal responde como una página para socios.
- **Buscadores de internet**: las páginas llevan `noindex` hasta que se activa su casilla en los ajustes. Con ella, solo dejan de llevarlo las páginas públicas tal como las ve quien no ha iniciado sesión.
- **Enlace del menú**: el módulo no lo cambia. Mientras haya algo público y ningún enlace al portal lo vea un visitante, los ajustes lo avisan y, a quien puede abrirlo, le llevan al menú.
- Cambiar quién ve una parte no avisa a nadie.

En el código, `PortalAccessInterface` es el único sitio que decide quién lee cada parte, y lo usan el portal, las páginas de normas y la búsqueda. `EnsurePortalPartIsOpen` protege las rutas que pueden ser públicas, sin `auth`, y `EnsureAssociationMember`, las demás. `EnsureMemberHasPublicName` pide a un socio sin nombre público que elija uno, como el core en las rutas con `auth`. `KeepOutOfBrowserHistory` hace que el navegador no guarde las páginas que lee un socio, para que en un ordenador compartido el botón Atrás no las enseñe después de cerrar sesión.

### Ajustes

En *Sistema → Configuración → Transparencia*, con el permiso **Gestionar el portal de transparencia**:

- Cada parte se pone en **Oculto**, **Solo socios** o **Público**. Una parte oculta ni se calcula ni se envía a la página.
- Ocultar es solo presentación: los documentos publicados se siguen abriendo desde su enlace, y la convocatoria, las actas o la resolución siguen enlazadas desde su asamblea o su subvención. Para retirar un documento hay que despublicarlo.
- Con **Preguntar a la junta** oculto, el servidor tampoco admite solicitudes nuevas. Cada socio sigue viendo las que ya hizo y la respuesta de la junta. Quien tenía el formulario abierto no pierde lo que ha escrito: la página le dice que no se ha enviado y por qué. Lo mismo pasa con las propuestas al apagar su interruptor.
- Un ajuste que falta o no se puede leer cuenta como **Solo socios**, y también una opción que esa parte no admite. Se guarda como `false` (oculto), `true` (solo socios) o `public`, así que lo guardado antes de poder elegir sigue valiendo. Quien ocultó **Socios en cifras** cuando era un solo ajuste conserva ocultos los dos datos hasta que elija.
- **Recibir propuestas de los socios** es al revés: está apagado hasta que la junta lo enciende, también en los sitios que ya tenían el módulo, y solo cuenta como encendido un sí claro.
- Al guardar solo se escribe lo que se ha cambiado en esa página. Si otra persona ha cambiado ese mismo ajuste desde que se abrió, no se guarda nada y la página avisa y muestra el valor actual.
- Si falta algo por rellenar o hay un dato que no vale, no se guarda nada. Además del error junto a cada campo, una notificación lo dice y nombra los campos que hay que revisar.
- Si no se pueden leer los ajustes guardados, la página lo dice y no deja guardar.

En el código, `PortalSettingsInterface::shows(PortalBlock $block)` dice si los socios ven un bloque, `audienceOf()`, para quién es, y `takesAgendaProposals()`, si se reciben propuestas. `save()` recibe los ajustes y, como segundo parámetro, los que devolvió `current()` al abrir el formulario. Sin ese segundo parámetro escribe todo lo que recibe.

## Documentos

En el panel, *Asociación → Transparencia*, quien tiene el permiso **Gestionar el portal de transparencia** sube los documentos de la asociación: actas de asamblea, convocatorias, cuentas anuales, presupuestos, memorias de actividades y los de los tipos que cree cada asociación. Cada documento tiene título, tipo, fecha, ejercicio (solo en los tipos que van por ejercicio), una descripción corta opcional y un fichero, y está en borrador o publicado. Un borrador solo se ve en el panel.

- Ficheros PDF, `.xlsx`, `.ods` o `.csv` de hasta 10 MB, sin macros. El tipo se comprueba por el contenido, nunca por el nombre, y el nombre original no se guarda.
- Se guardan en el almacén privado del core (Cloudinary con entrega privada), en la carpeta `transparency/documents/`, que la biblioteca de medios lista como **Documentos de transparencia** sin vista previa.
- Sustituir el fichero de un documento borra el anterior, y borrar un documento borra también su fichero (con confirmación). Para que los socios dejen de verlo sin borrarlo, basta con despublicarlo.
- En `/transparencia`, con diez documentos publicados o menos, los socios los ven todos agrupados por tipo, en el orden elegido por la asociación, y del más reciente al más antiguo. Los de los tipos que van por ejercicio, separados además por ejercicio. Con más de diez ven un resumen, y el resto está en su propia página (ver el apartado Muchos documentos).
- La descarga (`/transparencia/documentos/{id}`) comprueba en cada petición que el documento está publicado y que quien lo pide es socio, y la web entrega el fichero ella misma: el navegador nunca recibe una dirección del almacén. Límite de 30 descargas por minuto y 300 por hora por cuenta.

### Tipos de documento

En *Catálogos → Tipos de documento del portal*, con el mismo permiso y un botón que lleva allí desde la lista de documentos, cada asociación crea sus propios tipos: convenios, seguros, protocolos, actas de otras reuniones.

- **Tipos propios**: un nombre en singular, para el panel y los avisos, el nombre de su grupo en el portal y cómo se ordenan sus documentos, por fecha o por ejercicio. Lo último solo se puede cambiar mientras no tengan ninguno. También una descripción opcional, de una línea y hasta 120 caracteres, que dice para qué sirve el tipo a quien sube documentos. Sale en la lista y bajo el campo **Tipo**, y nunca fuera del panel: ni en el portal, ni en los avisos, ni en la biblioteca de medios.
- **Tipos de la plataforma**: los seis de siempre. Se les puede cambiar el nombre y volver al original, y siguen haciendo lo mismo: el acta de asamblea se vincula a una asamblea y se aprueba, la convocatoria se enlaza desde la suya, y las cuentas, los presupuestos y las memorias van por ejercicio. En lugar de la descripción llevan una frase fija que dice lo que hacen. No se borran.
- No puede haber dos con el mismo nombre, sin distinguir mayúsculas, ni más de 30 en total, contando los de la plataforma y los que ya no se usan. Los nombres se escriben en un solo idioma. Los de la plataforma, mientras no se cambien, siguen traducidos.
- El orden se cambia arrastrando, y es el del portal, el del formulario y el de los filtros.
- **Dejar de usar** un tipo lo quita del formulario. Los documentos que ya lo tienen lo conservan, se siguen viendo en el portal y se editan sin cambiarles el tipo. **Otro documento** está siempre en uso. Mientras no se use el acta de asamblea, no sale **Añadir acta** en las asambleas.
- **Borrar** un tipo propio pide una casilla y solo se puede sin documentos, contando los borradores. Con documentos, la ventana dice cuántos y ofrece dejar de usarlo.
- Cambiar los tipos no avisa a los socios ni mueve la fecha **Actualizado el** del bloque.

Cada documento guarda la clave de su tipo, que no cambia nunca. Lo que hace un tipo depende de esa clave y no del nombre. La tabla `transparency_document_types` guarda los tipos propios y, de los de la plataforma, solo lo que se ha cambiado: sin filas, todo es como viene. En el código, los tipos se leen con `DocumentTypesInterface` y se cambian con `DocumentTypeServiceInterface`. Un documento con una clave que no existe se muestra entre los otros documentos y queda en el registro de la aplicación. Al volver a una versión anterior a los tipos propios (deshaciendo la migración), sus documentos pasan a **Otro documento** y pierden el ejercicio, porque esa versión no sabría leerlos.

### Muchos documentos

Con más de diez documentos publicados, el bloque **Documentos** del portal ocupa siempre más o menos lo mismo: los cinco con la fecha más reciente, cuántos hay de cada tipo y un botón que lleva a `/transparencia/documentos`. Se ven los ocho primeros tipos, y un botón enseña los demás.

- **La página** (`/transparencia/documentos`) es solo para socios, con la misma regla que el portal. Mientras el bloque **Documentos** esté oculto en los ajustes, lleva al portal. Las descargas siguen funcionando. Cada cuenta puede hacer 60 peticiones por minuto y 600 por hora.
- **Buscador**: mira el título y la descripción, sin distinguir mayúsculas ni tildes. Los emojis y las letras de otros alfabetos se buscan tal cual. Tienen que estar todas las palabras, enteras o en parte y en cualquier orden. Cuentan los 100 primeros caracteres.
- **Filtros**: por tipo y por año, que se combinan con el buscador. Solo ofrecen los tipos y los años que tienen documentos publicados. El año es el ejercicio en los tipos que van por ejercicio y el de la fecha del documento en los demás.
- **Páginas**: de veinte en veinte, del más reciente al más antiguo y separados por año.
- **La dirección** lleva la búsqueda, los filtros y la página (`buscar`, `tipo`, `anio` y `pagina`), así que se conservan al recargar o al volver atrás y se puede compartir. Un tipo o un año sin documentos publicados se ignora, y una página que no existe lleva a la última.
- El servidor busca, cuenta y corta las páginas: el navegador nunca recibe más documentos de los que enseña. La búsqueda compara los textos en el servidor web y no en la base de datos, para que funcione igual en PostgreSQL y en SQLite.
- La fecha **Actualizado el** del bloque cuenta todos los documentos publicados, se vean o no en el resumen.

### Actas y su aprobación

- Vale para el tipo **Acta de asamblea**, se llame como se llame. Los tipos propios no se vinculan a una asamblea ni se aprueban.
- Las actas de asamblea están pendientes de aprobación hasta que se aprueban, y los socios ya las pueden leer así marcadas. Cada acta puede indicar la asamblea cuya sesión recoge, y una asamblea puede tener varias.
- **Aprobar** (en la tabla o en la ficha del acta) pide la fecha de aprobación, hoy o antes, y, si se quiere, la asamblea que la aprobó (nunca una desconvocada). El portal muestra entonces "Aprobada el …".
- Un acta pendiente se puede sustituir por una versión corregida: el fichero anterior se borra y no se guarda ninguna versión. Una vez aprobada, el fichero ya no se puede cambiar y el acta sigue siendo un acta.
- **Quitar aprobación** pide confirmación con casilla obligatoria y devuelve el acta a pendiente.
- Si se borra una asamblea, las actas pierden el vínculo con ella pero conservan su aprobación y su fecha.

## Estatutos y normas de régimen interno

En *Asociación → Transparencia → Normas de la asociación* se guardan las versiones de los estatutos y de las normas de régimen interno. Se pega el texto completo y el módulo reconoce los títulos, los capítulos, las secciones, los artículos (en las normas de régimen interno, también "Norma 1." y "Regla 1.") y las disposiciones. Una vista previa enseña lo reconocido y avisa de lo que se queda fuera, de los artículos repetidos o vacíos y de los saltos de numeración.

- Una versión está en borrador, propuesta, vigente o derogada. De cada tipo hay como mucho una propuesta y una vigente. Al marcar otra como vigente, la anterior pasa a derogada con esa fecha.
- **Registrar como derogada** guarda una versión antigua con sus fechas sin tocar la vigente. **Derogar** deja sin vigencia la actual sin poner otra en su lugar.
- El texto se puede cambiar en los borradores y en las propuestas. El de una versión vigente o derogada, no. Solo se borran los borradores y las propuestas.
- Cada versión puede llevar su copia diligenciada o inscrita, un PDF de hasta 10 MB en el almacén privado, salvo las propuestas.
- Los socios, y cualquiera si son públicas, las leen en `/transparencia/estatutos` y `/transparencia/normas-de-regimen-interno`, con índice y un enlace por artículo. Los socios tienen además las otras versiones publicadas, si las hay. Quien no lo es lee solo la vigente. La vigente lo dice con una etiqueta junto al título. Una propuesta o una derogada lo avisan con una franja de color, con un enlace a la vigente si la hay.

## Búsqueda en las normas

Los artículos de los estatutos y de las normas de régimen interno se pueden buscar. Los socios los encuentran todos y los demás, solo los de la versión vigente de las normas públicas:

- Se buscan los de la versión vigente y, si la hay, los de la propuesta. Nunca los borradores ni las versiones derogadas, que se leen en su página.
- Cada artículo es un documento del buscador de la plataforma, con audiencia de socios, o pública si es de la versión vigente de unas normas públicas. Salen también en `/buscar`, en la pestaña **Normas de la asociación**. Al leer los resultados se comprueba otra vez que el artículo sigue en una versión vigente o propuesta y que quien busca puede leerla, así que unas normas que dejan de ser públicas dejan de salir al momento.
- El bloque **Normas de la asociación** del portal y las páginas de estatutos y normas tienen un buscador (`/transparencia/normas/buscar`, 30 búsquedas por minuto y 300 por hora por cuenta y, sin iniciar sesión, 10 por minuto y 100 por hora por dirección IP). Cada resultado abre la página en el artículo con las palabras buscadas resaltadas.
- El índice se actualiza solo con cada cambio de una versión (proponerla, retirarla, ponerla en vigor, derogarla, editarla o borrarla), se rehace al guardar un cambio en quién lee las normas (si no se puede, se pide de nuevo por la cola) y se reconstruye al habilitar o actualizar el módulo.

## Asambleas en el buscador de la web

Las asambleas que enseña el portal salen en `/buscar`, en la pestaña **Asambleas**: la próxima (o las próximas, si ese día hay más de una) y las celebradas, con la etiqueta **Celebrada**. Nunca una desconvocada ni una pasada que nadie ha marcado como celebrada.

- **Quién las encuentra** se decide en cada búsqueda con quien busca, por la misma regla que la página. Cada bloque sigue su ajuste, **Próxima asamblea** y **Asambleas celebradas** por separado: en **Solo socios** las encuentran los socios y en **Oculto**, nadie. Una asamblea que deja de enseñarse deja de salir al momento, aunque el índice todavía la guarde.
- Se guardan el tipo con su fecha, el lugar y el orden del día. El enlace para asistir en línea no se guarda nunca: si no hay lugar, el resultado dice **En línea**.
- Cada resultado abre el portal en su asamblea. Si es de un año anterior, el portal despliega ese año.
- Pesan menos las celebradas que lo que no ha pasado, como todo en el buscador de la plataforma.
- El índice de las asambleas se rehace con cada cambio de una de ellas y al cambiar quién lee uno de los dos bloques. Cuando pasa la próxima, la siguiente se recoge en la sincronización de cada noche.

## Documentos en el buscador de la web

Los documentos publicados salen en `/buscar`, en la pestaña **Documentos**, por su título, su descripción, su tipo y su año. Los borradores, nunca.

- **Lo que hay dentro del archivo no se lee ni se guarda**: las actas suelen llevar nombres, firmas y números de identidad.
- Los encuentran los socios, y nadie con el bloque **Documentos** oculto. Se decide en cada búsqueda, así que un documento que vuelve a borrador o se borra deja de salir al momento.
- Cada resultado abre la página de los documentos ya filtrada por su título, su tipo y su año, no el archivo.
- El índice se actualiza con cada cambio de un documento o del nombre de su tipo y se rehace al cambiar quién lee el bloque.

## Bloques del portal en el buscador de la web

**Datos de la asociación**, **Junta directiva**, **Número de socios**, **Cuotas** y **Subvenciones y ayudas públicas** salen en `/buscar`, en la pestaña **Portal de transparencia**, con un resultado cada uno que abre el portal en su bloque.

- Cada uno sigue su ajuste, que se comprueba en cada búsqueda con quien busca: en **Público** lo encuentra cualquiera, en **Solo socios** los socios y en **Oculto**, nadie. Uno que no tiene nada que enseñar tampoco sale.
- De la junta se guardan los cargos, nunca los nombres. Tampoco se guardan el número de socios, las cuotas ni los importes de las subvenciones.
- Lo que cada socio pide o propone a la junta no llega nunca al buscador.
- El índice de los bloques se rehace al momento con cada cambio de esos datos. Un cargo que empieza o acaba un día concreto, y las cuotas o el número de socios que aparecen por primera vez, se recogen en la sincronización de cada noche.

## Asambleas

En *Asociación → Transparencia → Asambleas* se apuntan las asambleas generales: tipo (ordinaria o extraordinaria), fecha y hora, segunda convocatoria (opcional), lugar o enlace para asistir en línea (al menos uno de los dos, y el enlace solo `https://`), orden del día (hasta 30 puntos de texto sin formato), la convocatoria (un documento de tipo convocatoria del archivo, opcional) y el estado: convocada, celebrada o desconvocada.

- La fecha se escribe y se muestra en la zona horaria del sitio y se guarda como instante en la de almacenamiento.
- **Segunda convocatoria** es opcional y también lleva fecha y hora. Tiene que ser posterior a la primera, y se comprueba también al cambiar la primera. Los socios la leen bajo la fecha, en los avisos y en la descripción del evento del calendario: solo la hora si es el mismo día en la zona del sitio, o la fecha entera si es otro. El evento sigue empezando en la primera. Una asamblea convocada está por celebrar hasta que acaba el día de su última convocatoria, que es la segunda si la hay: hasta entonces sigue en el portal y en el filtro **Por celebrar**, y la lista no avisa de que está sin marcar. Se puede marcar como celebrada desde la primera. En el formulario, una **X** vacía el campo, y lo mismo en **Último día para proponer puntos**. Celebrada o desconvocada, la segunda ya no cuenta. Al actualizar el módulo, las asambleas que ya existen se quedan sin ella y no se avisa a nadie.
- Desconvocar es una acción aparte con confirmación y casilla obligatoria. El formulario no desconvoca. Una asamblea desconvocada se puede volver a convocar desde su formulario. Borrar también pide la casilla y, si la asamblea tiene actas, avisa de que pierden el vínculo y siguen en **Documentos**.
- Una asamblea solo puede estar celebrada si ya ha empezado: ni se marca antes ni, una vez celebrada, se le pone una fecha futura.
- En `/transparencia`, tras las normas, el bloque **Próxima asamblea** muestra las asambleas convocadas del primer día que tenga alguna desde hoy (en la zona del sitio), ordenadas por hora: normalmente una, a veces una ordinaria y a continuación una extraordinaria. La que espera a una segunda convocatoria otro día sale con ellas hasta que ese día acaba. De cada una enseña un recuadro con la fecha y hora, la segunda convocatoria si la hay, el lugar o el enlace, **Añadir al calendario** (Google, Outlook y un fichero `.ics`) y **Leer la convocatoria**, solo si sigue siendo una convocatoria publicada, y a su lado, o debajo en pantallas estrechas, el orden del día. Sin asamblea convocada, el bloque no aparece.
- A continuación, el bloque **Asambleas celebradas** muestra las marcadas como celebradas: la última desplegada y las anteriores plegadas por año (el de la zona del sitio), de la más reciente a la más antigua. Las desconvocadas no salen nunca, y sin ninguna celebrada el bloque no aparece.
  - De cada una enseña fecha y hora, lugar, orden del día, la convocatoria mientras siga publicada y todas sus actas publicadas, con su estado y la descarga de siempre. Las actas siguen también en la lista de documentos.
  - Sin acta publicada dice "El acta todavía no está disponible", haya borrador o no: ni la página ni la fecha del bloque dejan ver que existe uno.
  - Ni la segunda convocatoria ni el enlace para asistir en línea se envían ya. Si la asamblea fue solo en línea, el lugar dice "En línea".
- **Añadir acta**, en la ficha y en la lista de asambleas, abre el alta de un documento con el tipo y la asamblea ya elegidos. Se ofrece en las celebradas y en las que ya han empezado y siguen convocadas, a quien puede subir documentos. Los valores de la dirección (`tipo` y `asamblea`) se comprueban en el servidor: una asamblea que no existe o está desconvocada no se elige, y la página lo dice.
- La lista de asambleas avisa de las de días pasados que siguen como convocadas, con un enlace a las cinco más recientes y otro a la lista filtrada si hay más: mientras nadie las marque como celebradas, los socios no las ven. Marcarlas no envía ningún aviso.
- **Último día para proponer puntos** es opcional: hasta ese día, incluido, las propuestas de los socios son para esa asamblea (ver el apartado Propuestas para el orden del día). No puede ser posterior al día de la asamblea, y cambiarlo no avisa a nadie ni mueve la fecha del bloque.
- El fichero `.ics` (`/transparencia/asambleas/{id}/calendario.ics`) es solo para socios, solo de asambleas convocadas y nunca se guarda en caché. Las asambleas no aparecen en el calendario público.
- El fichero lleva un número de versión (`SEQUENCE`) que sube con cada cambio de fecha, hora, segunda convocatoria, lugar o enlace, y la fecha de la última modificación, así que al importarlo de nuevo el calendario actualiza el evento. Si se desconvoca una asamblea, quien ya la importó conserva el evento en su calendario hasta que lo borre. El aviso a los socios le dice que no se celebra.

## Solicitudes a la junta

Con **Preguntar a la junta**, un socio pide un documento que no está publicado o información sobre la asociación. El formulario es uno solo, sin elegir un tipo: dice qué necesita y, si quiere, añade más detalles. No se le pregunta para qué, y la ayuda solo pide que explique el motivo si solicita datos de otras personas. Cada socio ve solo las suyas, con un límite de 5 por hora y 20 al día por cuenta.

Las suyas salen en **Tus solicitudes**, que no aparece mientras no haya hecho ninguna:

- Cada una es una fila con lo que pidió, el día en que la envió, el día en que se le respondió si ya tiene respuesta, y su estado. Al pulsarla se abren los detalles y la respuesta. La primera sale abierta si ya tiene respuesta.
- Primero van las pendientes, de la última enviada a la primera, y después las respondidas, de la última respuesta a la primera. Así, una solicitud antigua que se contesta hoy sale en la primera página, que es a la que lleva el aviso.
- Se ven todas, de cinco en cinco. El servidor corta las páginas: `/transparencia?solicitudes=2` da la segunda, y una que no existe lleva a la última. Al enviar una nueva se vuelve a la primera.
- Al pasar de página, el navegador pide solo esa lista y el servidor no calcula nada más del portal. Lo escrito en un formulario abierto se conserva, salvo que la sesión haya caducado: entonces se va a la página para iniciarla.
- Si la web ha cambiado de versión desde que se abrió la página, o la persona ya no es socia, la lista dice que hay que recargarla y no lo hace sola, para no perder lo escrito.

En *Asociación → Transparencia → Solicitudes*, quien gestiona el portal responde a lo que piden los socios con **Atender** o **Rechazar**, siempre con un texto que el socio lee en el portal (quien ya no lo sea, en el correo). Cerrar una solicitud es definitivo: después la respuesta no se puede cambiar ni la solicitud volver a abrirse, así que el diálogo lo dice y pide marcar una casilla. El número de pendientes sale en el menú, y el portal no envía ficheros.

## Propuestas para el orden del día

Con **Recibir propuestas de los socios** encendido en los ajustes, cada socio puede sugerir a la junta un punto para el orden del día y recibe una respuesta por escrito. Es una sugerencia: no sustituye al procedimiento ni a los plazos que marquen los estatutos. La página lo dice y enlaza a los estatutos si hay una versión vigente.

- **Cuándo**: siempre que el interruptor esté encendido, aunque no haya ninguna asamblea convocada, porque el orden del día suele fijarse en la convocatoria.
- **Para qué asamblea**: la decide el servidor al enviarla y la página lo dice antes. Es la primera asamblea convocada que aún no ha empezado, mientras no haya pasado su último día para proponer puntos. Sin asamblea convocada, o pasado ese día, es para una próxima asamblea. Nunca se rechaza un envío por la fecha.
  - El último día es opcional y se incluye entero. Si es el mismo de la asamblea, se admiten propuestas hasta que empiece.
  - Con **Próxima asamblea** oculto en los ajustes no se nombra ninguna, tampoco en las ya enviadas: solo dicen qué día se enviaron.
  - La propuesta sigue diciendo para cuál era si después se desconvoca o se borra, y añade "(desconvocada)" en los dos casos, menos si se borró una vez celebrada. Si cambia de fecha, dice la nueva.
- **Qué se escribe**: el punto, en una línea y con el máximo de un punto del orden del día (300 caracteres), y el motivo (1000). Es texto sin formato, limpiado en el servidor. Límite de 5 propuestas por hora y 20 al día por cuenta, aparte del de las solicitudes.
- **Respuesta**: en *Asociación → Transparencia → Propuestas*, quien gestiona el portal acepta o rechaza cada una con una respuesta escrita y una casilla obligatoria. Es definitivo, y si dos personas cierran la misma, gana la primera. Aceptarla no cambia ninguna asamblea: el punto se añade a mano al orden del día, y el diálogo lo recuerda.
- **Quién la ve**: quien la hizo, en el portal, y quien gestiona el portal, en el panel. Nadie más. No sale en la búsqueda del sitio ni dice a quien la hizo quién le respondió.
- **Avisos**: en la campana y por correo, a quien gestiona el portal cuando llega y a quien la hizo cuando se cierra, sin el motivo ni la respuesta (salvo a quien ya no es socio, ver "Avisos a los socios"). Quien gestiona el portal no recibe aviso de las suyas. Tienen su propio interruptor en los ajustes de la cuenta, que ve siempre quien gestiona el portal, los socios mientras se reciben propuestas y quien haya hecho alguna, aunque ya no sea socio o el interruptor esté apagado: sin él, el enlace de baja de ese correo no funcionaría. Al cerrarla, los avisos de los demás quedan leídos.
- **Tus propuestas** funciona como **Tus solicitudes**: las mismas filas, el mismo orden y las mismas páginas, con `?propuestas=2`.
- **Con el interruptor apagado** el servidor no admite propuestas nuevas, y quien ya hizo alguna la sigue viendo con su respuesta.

## Junta directiva

En *Asociación → Transparencia → Junta directiva* se apuntan los cargos: nombre del cargo, nombre para mostrar, cuenta del sitio (opcional), inicio, fin y orden.

- El portal muestra los que están en vigor hoy, en la zona horaria del sitio. El último día cuenta. Los pasados y los futuros solo se ven en el panel.
- El nombre enlaza al perfil público solo si quien mira puede verlo.
- Un cargo no da ningún permiso.

## Avisos a los socios

Los avisos llegan a la campana y por correo, cada tipo con su interruptor en los ajustes de la cuenta:

- **Documentos y normas publicados**: la campana, activa por defecto, y el correo, apagado hasta que cada persona lo encienda, con la opción de recibirlo en el resumen diario.
- **Convocatoria de asambleas**: la campana y el correo, activos por defecto. No sustituye a la convocatoria que marquen los estatutos, y el correo lo dice.
- **Solicitudes a la junta**: la campana y el correo, activos por defecto. Avisa a quien gestiona el portal cuando un socio hace una solicitud, y a quien la hizo cuando la junta responde. Quien gestiona el portal no recibe aviso de las suyas. Ven su interruptor los socios, quien gestiona el portal y quien hizo alguna solicitud aunque ya no sea socio, porque se le avisa igual de la respuesta y tiene que poder darse de baja del correo.
- **Propuestas para el orden del día**: la campana y el correo, activos por defecto (ver su apartado).

El aviso de que la junta ha respondido a una solicitud o a una propuesta enlaza al portal y no lleva la respuesta. Lo que se manda a la junta solo lo leen los socios en el portal, así que a quien ha dejado de serlo le llega de otra forma:

- El correo trae la respuesta entera, como texto sin formato, y no enlaza al portal. Se lee de la base de datos al entregarlo: nunca espera en la cola.
- La campana le lleva a sus avisos y le dice que la respuesta va en el correo o, si tiene ese correo desactivado, que se la pida a la junta.
- Si es socio o no se pregunta al core en cada entrega. Si no se puede saber, no sale nada y se reintenta durante unas dos horas. Agotados los intentos, la entrega queda entre los trabajos fallidos, cifrada, y la respuesta sigue guardada.
- Si la plataforma detiene ese correo, por ejemplo porque se ha agotado el límite de envíos, no sale ni se reintenta. La respuesta se puede leer en el panel, en la columna **Respuesta**, para dársela a quien la pida.

Qué se avisa y cuándo:

- **Documentos y normas**: la primera vez que se publica un documento, al publicar una propuesta de estatutos o normas y al entrar en vigor una versión. El aviso sale diez minutos después de la última publicación (una hora después de la primera, como mucho) y reúne todo lo publicado en ese rato. Lo que se despublica, se retira o se borra antes de salir se queda fuera, y si no queda nada no hay aviso. Como nadie llegó a enterarse, si se publica de nuevo sí se avisa. Registrar una versión ya derogada no avisa.
- **Asambleas**: al convocar, al cambiar la fecha, la hora, la segunda convocatoria, el lugar o el enlace para asistir en línea y al desconvocar. Sale diez minutos después del último cambio y cuenta solo cómo ha quedado: convocar y desconvocar en ese rato no avisa de nada. Si la asamblea empieza antes de que acabe la espera, sale al momento. Borrar una asamblea por celebrar que los socios ya conocen se avisa como desconvocatoria. Una asamblea que ya ha empezado no avisa. Con segunda convocatoria, el límite es el inicio de la última: la que conocían los socios o la que queda tras el cambio, la que sea más tarde. Así se enteran si se añade, se adelanta o se quita después de empezar la primera, o si se desconvoca entre las dos, aunque el aviso del último cambio esté todavía esperando. Marcarla como celebrada no avisa. Desconvocarla o borrarla después tampoco, salvo que la primera convocatoria que conocían los socios aún no haya empezado. Si se desconvoca o se marca como celebrada por error y se vuelve a convocar, se avisa de lo que sea distinto de lo último que se les contó. Límite conocido: si se añade una segunda, se desconvoca y se quita esa segunda antes de que salga ningún aviso, los socios que la vieron en el portal no se enteran de que ya no se celebra.
- El aviso dice el tipo y el título, o el tipo, la fecha, la segunda convocatoria, el lugar y lo que ha cambiado, y enlaza a `/transparencia` o, el de un documento, a donde se ve (abajo). Nunca lleva ficheros, ni la dirección de una descarga, ni el enlace para asistir en línea. Los datos se leen al entregarlo: uno que llega tarde da la fecha y el lugar de ahora.
- **A dónde lleva el de documentos**: con más de diez publicados, el portal solo enseña los más recientes. Por eso, el aviso de un documento abre la página de documentos con su tipo y su año ya elegidos, por la página de la lista en la que está. El de varios del mismo tipo la abre con ese tipo, y con el año si lo comparten: si son muchos, puede que haya que pasar página para verlos todos. El año es el mismo que el del filtro. Con diez o menos, con normas o con documentos de varios tipos, lleva al portal. Vale para la campana, el correo, el resumen diario y las notificaciones del navegador, y se decide al entregar cada uno.
  - En la campana, los avisos sin leer se juntan en una fila, que lleva a lo que todos comparten: el tipo y el año, solo el tipo o el portal. Una fila que ya llevaba al portal sigue llevando ahí hasta que se lee. Si la persona tiene 100 avisos sin leer o más y la fila no está entre los 100 más nuevos, también lleva al portal.
  - Si no se puede decidir, lleva al portal y queda en el registro de la aplicación. El aviso sale igual.
  - Los ya entregados no cambian. Si después el documento se retira o cambia de tipo, la página se abre sin error, y si se oculta el bloque **Documentos**, se abre el portal.
- **Sin avisar**: al publicar, convocar, cambiar, desconvocar o borrar hay una casilla para no avisar. Lo guardado así cuenta como ya avisado y queda en el registro de la aplicación, solo con ids. Si al guardar así una asamblea convocada ya había un aviso esperando, sale igual, con los cambios incluidos, y al momento si con ellos la asamblea empieza antes de que acabe la espera. Al desconvocarla o borrarla así no sale ninguno, tampoco el que esperaba.
- Un bloque oculto en los ajustes no genera avisos nuevos. Las normas no se pueden ocultar, así que esto no les afecta. Ocultar un bloque no retira los avisos ya entregados: no despublica nada, y los documentos se siguen abriendo desde su enlace.
- Los reciben quienes son socios en el momento del envío, según el core, por lotes y en cola. Al entregar cada aviso se comprueba otra vez que la persona sigue siendo socia y que lo anunciado sigue visible. Quien recibe el resumen diario y deja de ser socio antes de que salga recibe la línea que se guardó cuando aún lo era. Si no se puede saber quién es socio no se envía nada y se reintenta.
- Al despublicar o borrar un documento, al retirar o borrar una propuesta y al borrar una asamblea se quitan también los avisos que los nombraban, de la campana y del resumen diario pendiente. Se conserva solo el que dice que una asamblea está desconvocada.
- Si el aviso retirado reunía varias publicaciones, se quita entero. Cuando salió hace menos de 48 horas, las demás que siguen visibles se avisan de nuevo, con su espera de diez minutos, y la despublicada o retirada avisa cuando se vuelva a publicar: quien no lo había leído no se queda sin saberlo, y quien ya tenía el correo puede recibirlo repetido. Si es más antiguo, no se vuelve a avisar de nada. Lo publicado sin avisar sigue sin avisarse.
- Quien silencia una asamblea no recibe nada más de ella, tampoco si se borra. Al empezar su última convocatoria se olvidan los silencios y los avisos de una asamblea borrada.

Si la cola falla, `transparency:resume-notices` (cada cinco minutos) recupera los avisos que se quedaron por el camino, sin repetir los que siguen en marcha. Los de documentos y normas, y cualquier envío a medias, se abandonan a las 48 horas. El de una asamblea sale, aunque sea tarde, mientras no haya empezado su última convocatoria: la segunda si la hay, si no la primera. De un envío en curso se guardan la última cuenta a la que ha llegado, los ids de lo que anuncia y, en los cambios y las desconvocatorias, el tipo, la fecha, la segunda convocatoria y el lugar que conocían los socios. Se borra al terminar o a las 48 horas. Tras un corte, alguien puede recibir un aviso repetido: se prefiere a que se quede sin él. Si falla el de una sola cuenta, se registra y los demás siguen.

## Datos personales

El módulo ofrece tres fuentes al contrato de datos personales del core. El core las usa al borrar los datos de una cuenta y, en las versiones que lo ofrecen, al preparar la copia de los datos de una persona:

| Fuente | Qué guarda | Al borrar la cuenta |
|---|---|---|
| `transparency.document-requests` | Las solicitudes a la junta de la persona: qué pidió, los detalles que dio, cuándo, el estado y la respuesta de la junta. De quien atiende solicitudes, el resultado y la fecha de cada una | Las suyas se borran, con sus avisos y silencios. Las que atendió se quedan, sin decir quién lo hizo |
| `transparency.agenda-proposals` | Las propuestas de la persona para el orden del día: el punto, el motivo, para qué asamblea, cuándo, el estado y la respuesta de la junta. De quien las atiende, el resultado y la fecha de cada una | Las suyas se borran, con sus avisos y silencios. Las que atendió se quedan, sin decir quién lo hizo |
| `transparency.board-positions` | Los cargos en la junta enlazados a su cuenta: cargo, nombre publicado y fechas | Se quita el enlace al momento y el nombre se conserva un tiempo |

- **Quién cerró una solicitud o una propuesta** no sale en la copia de quien la hizo. En la suya, quien la cerró ve solo el resultado y la fecha: nunca de quién era, qué pedía ni qué se respondió. Si se borra la cuenta de quien la cerró, la solicitud o la propuesta y su respuesta se quedan y solo se suelta ese vínculo.
- **El nombre de un cargo** se conserva mientras la persona siga en él y, después, el tiempo que marque **Conservación de exsocios** en *Sistema → Configuración → Privacidad*, contado desde la fecha de fin. Al cumplirse se borra: el portal y el panel dicen "Nombre borrado", en el idioma de quien lee, y se quedan el cargo y las fechas. No se puede volver a escribir en ese cargo ni enlazarle una cuenta.
  - Si la administración desactiva **Conservación de exsocios**, ningún nombre se borra: se conservan sin fecha de fin y el panel y quien borra su cuenta lo leen así. El resto de la cuenta se borra igual. Al volver a activarlo, se borran en la siguiente pasada los que ya hayan cumplido el plazo.
  - Un cargo sin fecha de fin no caduca hasta que se le pone.
  - Mientras espera, el panel lo marca como **Pendiente de borrarse** y dice qué día se borrará, o que será en la próxima pasada diaria si ya toca. La fecha de fin se puede corregir hasta entonces. El borrado no tiene vuelta atrás. Si la fecha de fin que se escribe lo borraría en la próxima pasada diaria, hay que aceptarlo con una casilla antes de guardar.
  - Corregir una errata no cambia nada. Si el cargo pasa a llevar el nombre de otra persona, la casilla **El nombre es de otra persona** hace que el nuevo no caduque.
  - Como el enlace se quita al borrar la cuenta, el cargo solo recuerda que su nombre está pendiente de borrarse, nunca de quién era. Por eso, borrar dos veces la misma cuenta no encuentra nada la segunda vez.
  - A quien va a borrar su cuenta se le dice hasta qué día queda su nombre. Un cargo sin fecha de fin se cuenta como si lo dejara hoy. Si tiene alguno así, se le dice "al menos hasta" (`retainedAtLeastUntil()`), aunque el día lo dé otro cargo que acaba más tarde.
  - Un nombre que nunca estuvo enlazado a una cuenta borrada no caduca solo: se cambia o se borra desde el panel.
  - Límite conocido: si se borra una cuenta para siempre mientras el módulo está apagado, la base de datos quita el enlace sin que el módulo se entere, y el nombre se queda sin caducidad. Anonimizarla, que es lo que hace el panel, sí se recupera al volver a encenderlo.
  - Borrar un nombre no mueve la fecha "Actualizado el …" de la junta.
- **`transparency:sweep-anonymized`** (cada día a las 03:00) borra los nombres cuyo plazo se ha cumplido y pasa las mismas fuentes por las cuentas que se anonimizaron con el módulo apagado. Lee el plazo en cada pasada. Con el plazo desactivado no borra ningún nombre y hace lo demás. Si no se puede leer, esa pasada no borra nada, y tampoco se puede borrar mientras tanto una cuenta con cargos.
- **Las subvenciones no tienen fuente.** El organismo y la finalidad son texto libre de la asociación y no están unidos a ninguna cuenta, así que borrar una no los cambia. Si nombran a alguien, se corrigen desde el panel.
- **Los avisos de solicitudes y de propuestas** esperan cifrados en la cola, porque llevan el nombre público de quien las hace y lo que escribió.
- **Los envíos de avisos a los socios no tienen fuente propia.** `transparency_notice_deliveries.delivered_through` guarda el id de la última cuenta a la que ha llegado un envío en curso, solo para seguir por la siguiente si se corta. No dice nada de esa persona y la fila se borra al terminar o, como mucho, a las 48 horas (si el módulo se apaga a medias, en cuanto se vuelve a encender).

### Política de privacidad

Lo que la política de privacidad del sitio dice del portal está en `src/Infrastructure/Legal/TransparencyPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Subvenciones

En *Asociación → Transparencia → Subvenciones* se registran las subvenciones y ayudas públicas que ha recibido la asociación: organismo que la concede, programa o finalidad, año, importe concedido, importe cobrado (opcional), importe devuelto (opcional) y la resolución (opcional, un documento del archivo). Se gestiona con el mismo permiso que el resto del portal.

- Los importes son siempre en euros y se escriben con coma o punto para los céntimos (`1234,56`), sin separador de miles. Se guardan como céntimos enteros, leídos cifra a cifra al guardar, sin pasar por decimales de coma flotante. El importe concedido tiene que ser mayor que cero. El cobrado puede ser cero, pero no mayor que el concedido.
- En `/transparencia` los socios ven el bloque **Subvenciones y ayudas públicas** por año, del más reciente al más antiguo, con el total concedido de cada año y el total cobrado si alguna ficha lo tiene. Lo devuelto sale en una línea aparte, solo si lo hay, y no se resta de lo cobrado. Sin fichas, el bloque no aparece.
- La resolución solo se enlaza mientras ese documento está publicado, y se descarga como los demás documentos.
- **Desde la tesorería.** Si algún módulo ofrece las subvenciones concedidas por el contrato del core (DavidMRGaona/GuildForge#1026), como la tesorería, se pueden traer sin escribirlas otra vez:
  - **Ninguna sale sola.** Quien lleva el portal las elige una a una y revisa el organismo, la finalidad y el año, porque los textos de las cuentas pueden nombrar a personas. Con el bloque en **Público** hay que marcar una casilla. Si ya hay una con el mismo importe, o del mismo organismo y año, se avisa.
  - Una escrita a mano se puede enlazar: conserva sus textos, su año y su resolución, y toma los importes. La misma de la tesorería no puede estar dos veces.
  - Solo los importes siguen a la tesorería: cada hora y con el botón **Actualizar importes**. Un cambio de textos allí no llega aquí.
  - **Lo cobrado se puede escribir a mano**, para cuando falte algo en la tesorería y no se pueda completar allí. Desde su versión 1.2.0, la tesorería incluye lo que llegó antes de su primer ejercicio si alguien lo ha escrito en la ficha, en **Cobrado antes**, y lo que llega por un pendiente de la apertura si se ha elegido allí. El panel avisa si dice que no se ha cobrado nada, o menos de lo que ya estaba escrito, que entonces se conserva. Vacío, el portal no dice nada de lo cobrado. Lo concedido y lo devuelto siguen a la tesorería.
  - Si la tesorería no responde, está desactivada o se ha desinstalado, no cambia nada: el portal enseña lo que tiene guardado y nunca le pregunta. Pasadas 24 horas sin leerla, dice de qué día son los importes, salvo lo cobrado si se escribió a mano. El panel lo avisa, y **Llevar a mano** funciona siempre.
  - Si la tesorería dice que ya no está concedida, o se ha borrado, deja de verse en el portal y queda señalada en el panel.
- Este bloque ordena la información para los socios. Por sí solo no cumple la obligación de publicidad de la Ley 38/2003, General de Subvenciones, tampoco si se hace público.

## Comandos y planificador

| Comando | Qué hace |
|---|---|
| `transparency:refresh-grants` | Actualiza los importes de las subvenciones que siguen a la tesorería. Si no se puede leer, no cambia nada y lo dice, sin fallar: el core ya lo avisa una vez al día. El planificador lo lanza cada hora |
| `transparency:resume-notices` | Recupera los avisos a los socios que se quedaron por el camino. El planificador lo lanza cada cinco minutos |
| `transparency:sweep-anonymized` | Borra los nombres de cargos cuyo plazo se ha cumplido y completa las cuentas anonimizadas con el módulo apagado. El planificador lo lanza cada día a las 03:00 (zona de visualización) |
| `knowledge:lint --module=transparency` | Valida las guías de ayuda del módulo |

## Ayuda

El módulo trae sus guías en `resources/knowledge/es/`: las del panel, para quien gestiona el portal, y las del sitio, solo para socios. Las páginas del panel tienen **Ayuda sobre esta pantalla**. En el portal, en sus bloques con guía propia y en las páginas de normas hay un botón **?**. Compruébalas con:

```bash
php artisan knowledge:lint --module=transparency
```
