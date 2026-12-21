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
