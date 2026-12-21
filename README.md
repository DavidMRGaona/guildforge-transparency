# Transparencia

Portal de transparencia para los socios de la asociación en la plataforma GuildForge: documentos de la asociación (estatutos, actas, cuentas, presupuestos y memorias), junta directiva, asambleas, subvenciones recibidas y solicitudes de documentación a la junta.

Ayuda a cumplir el derecho de los socios a ser informados de la composición de los órganos de gobierno, del estado de cuentas y del desarrollo de la actividad (artículo 21 de la Ley Orgánica 1/2002, reguladora del Derecho de Asociación), y a acceder a su documentación (artículo 14.2).

En desarrollo: el trabajo se sigue en las issues de este repositorio.

## Documentos

En el panel, *Asociación → Transparencia*, quien tiene el permiso «Gestionar el portal de transparencia» sube los documentos de la asociación: actas de asamblea, convocatorias, cuentas anuales, presupuestos, memorias de actividades y otros. Cada documento tiene título, tipo, fecha, ejercicio (solo cuentas, presupuestos y memorias), una descripción corta opcional y un fichero, y está en borrador o publicado. Un borrador solo se ve en el panel.

- Ficheros PDF, `.xlsx`, `.ods` o `.csv` de hasta 10 MB, sin macros. El tipo se comprueba por el contenido, nunca por el nombre, y el nombre original no se guarda.
- Se guardan en el almacén privado del core (Cloudinary con entrega privada), en la carpeta `transparency/documents/`, que la biblioteca de medios lista como «Documentos de transparencia» sin vista previa.
- Sustituir el fichero de un documento borra el anterior; borrar un documento borra también su fichero (con confirmación). Para que los socios dejen de verlo sin borrarlo, basta con despublicarlo.
- En `/transparencia` los socios ven los documentos publicados agrupados por tipo, del más reciente al más antiguo; las cuentas, los presupuestos y las memorias, por ejercicio.
- La descarga (`/transparencia/documentos/{id}`) comprueba en cada petición que el documento está publicado y que quien lo pide es socio, y la web entrega el fichero ella misma: el navegador nunca recibe una dirección del almacén. Límite de 30 descargas por minuto y 300 por hora por cuenta.

### Actas y su aprobación

- Las actas de asamblea están «Pendientes de aprobación» hasta que se aprueban, y los socios ya las pueden leer así marcadas. Cada acta puede indicar la asamblea cuya sesión recoge.
- «Aprobar» (en la tabla o en la ficha del acta) pide la fecha de aprobación, hoy o antes, y, si se quiere, la asamblea que la aprobó (nunca una desconvocada). El portal muestra entonces «Aprobada el …».
- Un acta pendiente se puede sustituir por una versión corregida: el fichero anterior se borra y no se guarda ninguna versión. Una vez aprobada, el fichero ya no se puede cambiar y el acta sigue siendo un acta.
- «Quitar aprobación» pide confirmación con casilla obligatoria y devuelve el acta a pendiente.
- Si se borra una asamblea, las actas pierden el vínculo con ella pero conservan su aprobación y su fecha.

## Búsqueda en las normas

Los artículos de los estatutos y de las normas de régimen interno se pueden buscar, solo por los socios:

- Se buscan los de la versión vigente y, si la hay, los de la propuesta; nunca los borradores ni las versiones derogadas, que se leen en su página.
- Cada artículo es un documento del buscador de la plataforma, con audiencia de socios: los socios los encuentran también en `/buscar`, en la pestaña «Normas de la asociación». Al leer los resultados se comprueba otra vez que el artículo sigue en una versión vigente o propuesta.
- El bloque «Normas de la asociación» del portal y las páginas de estatutos y normas tienen un buscador (`/transparencia/normas/buscar`, 30 búsquedas por minuto y 300 por hora por cuenta). Cada resultado abre la página en el artículo con las palabras buscadas resaltadas.
- El índice se actualiza solo con cada cambio de una versión (proponerla, retirarla, ponerla en vigor, derogarla, editarla o borrarla) y se reconstruye al habilitar o actualizar el módulo.

## Asambleas

En *Asociación → Transparencia → Asambleas* se apuntan las asambleas generales: tipo (ordinaria o extraordinaria), fecha y hora, lugar o enlace para asistir en línea (al menos uno; el enlace, solo `https://`), orden del día (hasta 30 puntos de texto sin formato), la convocatoria (un documento de tipo convocatoria del archivo, opcional) y el estado: convocada, celebrada o desconvocada.

- La fecha se escribe y se muestra en la zona horaria del sitio y se guarda como instante en la de almacenamiento.
- Desconvocar es una acción aparte con confirmación y casilla obligatoria; el formulario no desconvoca. Una asamblea desconvocada se puede volver a convocar desde su formulario. Borrar también pide la casilla.
- En `/transparencia`, tras las normas, el bloque «Próxima asamblea» muestra las asambleas convocadas del primer día que tenga alguna desde hoy (en la zona del sitio), ordenadas por hora: normalmente una, a veces una ordinaria y a continuación una extraordinaria. De cada una enseña fecha y hora, lugar o enlace, orden del día, la convocatoria solo si sigue siendo una convocatoria publicada y «Añadir al calendario» (Google, Outlook y un fichero `.ics`). Sin asamblea convocada, el bloque no aparece.
- El fichero `.ics` (`/transparencia/asambleas/{id}/calendario.ics`) es solo para socios, solo de asambleas convocadas y nunca se guarda en caché. Las asambleas no aparecen en el calendario público.
- El fichero lleva un número de versión (`SEQUENCE`) que sube con cada cambio de fecha, hora o lugar, y la fecha de la última modificación, así que al importarlo de nuevo el calendario actualiza el evento. Si se desconvoca una asamblea, quien ya la importó conserva el evento en su calendario hasta que lo borre; los avisos a los socios (#10) lo cubrirán.


## Subvenciones

En *Asociación → Transparencia → Subvenciones* se registran las subvenciones y ayudas públicas que ha recibido la asociación: organismo que la concede, programa o finalidad, año, importe concedido, importe cobrado (opcional) y la resolución (opcional, un documento del archivo). Se gestiona con el mismo permiso que el resto del portal.

- Los importes son siempre en euros y se escriben con coma o punto para los céntimos (`1234,56`), sin separador de miles. Se guardan como céntimos enteros, leídos cifra a cifra al guardar, sin pasar por decimales de coma flotante. El importe concedido tiene que ser mayor que cero; el cobrado puede ser cero. El cobrado no puede ser mayor que el concedido.
- En `/transparencia` los socios ven el bloque «Subvenciones y ayudas públicas» por año, del más reciente al más antiguo, con el total concedido de cada año y el total cobrado si alguna ficha lo tiene. Sin fichas, el bloque no aparece.
- La resolución solo se enlaza mientras ese documento está publicado; la descarga es la de los demás documentos.
- Este bloque ordena la información para los socios; por sí solo no cumple la obligación de publicidad de la Ley 38/2003, General de Subvenciones, porque no es público.
