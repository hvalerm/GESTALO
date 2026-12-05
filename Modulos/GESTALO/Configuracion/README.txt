Configuracion de GESTALO

Los avisos de accion y empresa usan un bloque azul destacado con borde
lateral y el nombre de la empresa en texto mas grande y negrita.

Todos los listados, combos y detalles cargan solo registros no eliminados
(eliminado = 0). Los alojamientos requieren tambien un inmueble no eliminado.
Los deshabilitados siguen disponibles para su administracion. Los registros
historicos se conservan en la base, pero no se muestran en estas pantallas.

Las tablas no muestran columnas de ID. Los identificadores necesarios se
conservan en campos hidden, valores de seleccion o enlaces para operar sobre
el registro correcto; las tablas informativas no agregan campos ocultos.

Crear, habilitar/deshabilitar, guardar datos y eliminar requieren confirmacion previa.
Nucleo/util/confirmaciones.php valida sin escribir y conserva los datos y los
detalles en la sesion mediante un token aleatorio de un solo uso, vinculado
a la accion y empresa. El token expira en diez minutos. Aceptar vuelve a
validar permisos (mediante la pagina), CSRF, campos y datos presentados.
Datos alterados, confirmaciones repetidas o cambios desde la confirmacion
se rechazan explicitamente. Cancelar conserva el formulario y no guarda.
No hay confirmacion para los tachos SVG.

interacciones.php presenta el dialogo modal con Cancelar enfocado, fondo
bloqueado, animaciones de 0,25 segundos y movimiento reducido. La decision
se envia tras cerrar, con un limite de un segundo si no termina la animacion.
Sin JavaScript, Aceptar y Cancelar se envian directamente.
Los resultados usan un aviso inferior no bloqueante de cuatro segundos,
verde para acciones realizadas y rojo para cancelaciones. Los errores
siguen visibles en la pagina. Los resultados redirigidos se consumen una vez.

inmueble_crear.php crea inmuebles con nombre, direccion, zona horaria y estado
habilitado. Tras el alta redirige a inmueble_detalle.php, que muestra los datos
guardados y permite ir a crear un alojamiento para ese inmueble. El formulario
tambien lista los inmuebles de la empresa con filtros por nombre, direccion y
zona horaria.

alojamiento_crear.php es el formulario compartido por el acceso de
Configuracion > Alojamientos > Crear y por el boton en el detalle del inmueble.
Permite seleccionar un inmueble no eliminado de la empresa, ingresar el nombre
del alojamiento y marcar Disponible y Habilitado.

Ambos registros requieren que la empresa ya tenga su correspondencia en
gestalo.empresas. Cada pagina privada valida requerirSesion(), la empresa y la
habilitacion exacta de GESTALO mediante empresaModulo('GESTALO'). Las paginas
embebidas conservan embed=1 en sus enlaces y redirecciones.

inmueble_habilitar.php muestra la empresa, los filtros y el listado de sus
inmuebles. Cada fila no eliminada permite Habilitar (verde) o Deshabilitar
(rojo) mediante POST con CSRF, segun el estado actual. El cambio afecta
unicamente al inmueble de esa empresa y conserva los filtros y embed al
redirigir. Actualizar inmuebles vuelve a consultar el listado.

alojamiento_habilitar.php aplica el mismo flujo a alojamientos. Muestra la
empresa, filtros por nombre de alojamiento e inmueble y Actualizar
alojamientos. Cada fila permite Habilitar (verde) o Deshabilitar (rojo) segun
su estado, sin modificar disponible ni el estado del inmueble. Los registros
eliminados no se cargan. Las consultas incluyen alojamientos
deshabilitados para poder volver a habilitarlos.

inmueble_actualizar.php permite filtrar los nombres del combo y seleccionar
un inmueble no eliminado de la empresa. A la derecha muestra sus alojamientos
(incluidos deshabilitados, pero nunca eliminados).
Debajo permite editar nombre, direccion y zona horaria; cada boton con SVG
de tacho limpia solo su campo. Guardar datos valida los campos obligatorios
y el nombre unico por empresa, excluyendo el propio inmueble. Crear y editar
usan la misma validacion y bloquean la empresa dentro de una transaccion para
evitar nombres duplicados entre solicitudes concurrentes. No cambia los
estados ni las asignaciones. El guardado usa POST con CSRF y redireccion 303
conservando empresa, inmueble seleccionado y embed.

alojamiento_actualizar.php sigue el mismo flujo con un combo filtrable de
alojamientos no eliminados, incluidos los deshabilitados. A la derecha muestra
los alojamientos del inmueble actualmente asignado, con su estado.
Permite editar nombre, inmueble asignado, Disponible y Habilitado. El tacho
SVG limpia el nombre. El inmueble destino debe existir, no estar eliminado
y pertenecer a la misma empresa; puede estar inhabilitado, como al crear.
Guardar usa POST con CSRF, transaccion y redireccion 303 conservando empresa,
alojamiento y embed. Tras guardar una reasignacion, la tabla muestra el nuevo
inmueble; cambiar el combo de destino sin guardar no modifica la asignacion.

inmueble_eliminar.php lista los inmuebles de la empresa con filtros y Actualizar
inmuebles. Seleccionar un registro no eliminado abre inmueble_eliminar_detalle.php,
con sus datos y los alojamientos asignados a la derecha. Eliminar en una fila
solicita confirmacion y elimina logicamente solo ese alojamiento.

Eliminar inmueble solicita confirmacion final directamente si no tiene
alojamientos no eliminados. Si tiene uno o mas, primero ofrece trasladarlos a
otro inmueble de la empresa o eliminarlos junto con el inmueble. El destino
no puede ser el origen ni estar eliminado; puede estar deshabilitado.
El combo tiene filtro por nombre y un tacho que limpia solo el filtro.
Cada alternativa abre una segunda confirmacion con los registros afectados.
Cancelar cualquiera de los dialogos no escribe.

Nucleo/util/eliminaciones.php realiza el traslado o la eliminacion logica dentro
de una transaccion. Solo cambia eliminado a 1 o idInmueble al trasladar; no hay
DELETE fisico. Incluye alojamientos deshabilitados, pero conserva los registros
historicos ya eliminados sin trasladarlos. Antes de escribir vuelve a comprobar,
bajo bloqueo, los datos confirmados; cambios concurrentes se rechazan y cualquier
fallo revierte toda la operacion. La pagina valida permisos y CSRF en cada POST.
Las redirecciones 303 conservan empresa y embed; la eliminacion individual vuelve
al detalle y la del inmueble vuelve al listado, con un aviso consumido una vez.
La vista previa muestra los cambios en la respuesta actual, sin conservarlos
en la siguiente solicitud ni modificar la base de produccion.

alojamiento_eliminar.php lista los alojamientos no eliminados de la empresa,
incluidos los deshabilitados, con filtros por nombre e inmueble y Actualizar
alojamientos. Seleccionar abre alojamiento_eliminar_detalle.php con los datos
del alojamiento y su inmueble a la derecha. El boton rojo Eliminar alojamiento
solicita confirmacion previa y reutiliza la eliminacion logica individual,
con CSRF, token de un solo uso y comprobacion transaccional de los datos.
Solo cambia eliminado a 1: conserva el inmueble, otros alojamientos y registros
relacionados. No hay traslado ni eliminacion conjunta de inmuebles en este
acceso. Aceptar redirige con 303 al listado y muestra un aviso una sola vez;
Cancelar conserva la ficha sin cambios. La vista previa sigue siendo temporal
y no vuelve a mostrar los datos del alojamiento eliminado tras aceptar.
