Configuracion de GESTALO

Estructura segun los submenus
----------------------------
Configuracion/
  MisPropiedades/
    Inmuebles/
      Crear/
        crear.php
        detalle.php
      Habilitar/
        habilitar.php
      Actualizar/
        actualizar.php
      Eliminar/
        eliminar.php
        detalle.php
    Alojamientos/
      Crear/
        crear.php
      Habilitar/
        habilitar.php
      Actualizar/
        actualizar.php
      Eliminar/
        eliminar.php
        detalle.php
  Plataformas/
    Elegir/
      elegir.php
  util/
    interacciones.php
    tarifa.php
  README.txt

Cada acceso del menu es una carpeta dentro de su submenu, con su pagina
principal del mismo nombre y los archivos que solo usa ese acceso (fichas,
recursos propios). util contiene recursos compartidos internos
y debe estar protegido contra acceso HTTP directo, igual que Nucleo/util.
Los submenus aun sin implementar siguen declarados sin ruta en menuLateral.php;
no tienen carpetas ni paginas vacias. Solo se usan las rutas nuevas, sin
compatibilidad con las paginas antiguas de la raiz. Al desplegar, retirar
esas paginas antiguas y recargar el menu del anfitrion.

Configuracion/util/tarifa.php comparte moneda y precio entre Crear/Actualizar
alojamientos y Crear/Actualizar inmuebles que se alquilan completos.
El catalogo local incluye monedas de curso legal vigentes, simbolo y paises/
territorios, con filtro por codigo, simbolo o pais. El precio es obligatorio,
no negativo y de hasta dos decimales (maximo 99999999999.99), sin flotantes.
Ambos valores forman parte de las confirmaciones y del guardado transaccional.
Tras crear alojamiento quedan bloqueados; Nuevo alojamiento los vacia.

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

util/interacciones.php presenta el dialogo modal con Cancelar enfocado, fondo
bloqueado, animaciones de 0,25 segundos y movimiento reducido. La decision
se envia tras cerrar, con un limite de un segundo si no termina la animacion.
Sin JavaScript, Aceptar y Cancelar se envian directamente.
Los resultados usan un aviso inferior no bloqueante de cuatro segundos,
verde para acciones realizadas y rojo para cancelaciones. Los errores
siguen visibles en la pagina. Los resultados redirigidos se consumen una vez.

MisPropiedades/Inmuebles/Crear/crear.php crea inmuebles con nombre, direccion, zona horaria y estado
habilitado. Tras el alta redirige a detalle.php en la misma carpeta, que muestra los datos
guardados y permite ir a crear un alojamiento para ese inmueble. El formulario
tambien lista los inmuebles de la empresa con filtros por nombre, direccion y
zona horaria.

MisPropiedades/Alojamientos/Crear/crear.php es el formulario compartido por el acceso de
Configuracion > Mis propiedades > Alojamientos > Crear y por el boton en el detalle del inmueble.
Permite seleccionar un inmueble no eliminado de la empresa, ingresar el nombre
del alojamiento y marcar Disponible y Habilitado.
Incluye una descripcion opcional de hasta 2500 caracteres, guardada en
alojamientos.descripcion e incluida en la confirmacion. Tras crear o recargar,
se conserva visible y bloqueada junto al nombre. Nuevo alojamiento vacia
nombre y descripcion, y mantiene el inmueble y las casillas guardadas.

Ambos registros requieren que la empresa ya tenga su correspondencia en
gestalo.empresas. Cada pagina privada valida requerirSesion(), la empresa y la
habilitacion exacta de GESTALO mediante empresaModulo('GESTALO'). Las paginas
embebidas conservan embed=1 en sus enlaces y redirecciones.

Mis plataformas > Elegir usa Plataformas/Elegir/elegir.php, muestra el catalogo
global y permite marcar o
desmarcar varias plataformas para la empresa. Guardar exige confirmacion;
cancelar no escribe. Las seleccionadas nuevas se vinculan habilitadas y las
desmarcadas se deshabilitan sin borrar el vinculo. El guardado vuelve a
validar la seleccion y los datos confirmados en una transaccion con bloqueo.
El catalogo global no se edita desde este acceso.
El filtro de texto busca por nombre sin distinguir mayusculas ni acentos;
el tacho SVG lo limpia sin cambiar las casillas seleccionadas. Las opciones
ocultas conservan su seleccion al guardar. Sin JavaScript se muestra el
catalogo completo sin el control de filtro.

MisPropiedades/Inmuebles/Habilitar/habilitar.php muestra la empresa, los filtros y el listado de sus
inmuebles. Cada fila no eliminada permite Habilitar (verde) o Deshabilitar
(rojo) mediante POST con CSRF, segun el estado actual. El cambio afecta
unicamente al inmueble de esa empresa y conserva los filtros y embed al
redirigir. Actualizar inmuebles vuelve a consultar el listado.

MisPropiedades/Alojamientos/Habilitar/habilitar.php aplica el mismo flujo a alojamientos. Muestra la
empresa, filtros por nombre de alojamiento e inmueble y Actualizar
alojamientos. Cada fila permite Habilitar (verde) o Deshabilitar (rojo) segun
su estado, sin modificar disponible ni el estado del inmueble. Los registros
eliminados no se cargan. Las consultas incluyen alojamientos
deshabilitados para poder volver a habilitarlos.

MisPropiedades/Inmuebles/Actualizar/actualizar.php permite filtrar los nombres del combo y seleccionar
un inmueble no eliminado de la empresa. A la derecha muestra sus alojamientos
(incluidos deshabilitados, pero nunca eliminados).
Debajo permite editar nombre, direccion y zona horaria; cada boton con SVG
de tacho limpia solo su campo. Guardar datos valida los campos obligatorios
y el nombre unico por empresa, excluyendo el propio inmueble. Crear y editar
usan la misma validacion y bloquean la empresa dentro de una transaccion para
evitar nombres duplicados entre solicitudes concurrentes. No cambia los
estados ni las asignaciones. El guardado usa POST con CSRF y redireccion 303
conservando empresa, inmueble seleccionado y embed.

MisPropiedades/Alojamientos/Actualizar/actualizar.php sigue el mismo flujo con un combo filtrable de
alojamientos no eliminados, incluidos los deshabilitados. A la derecha muestra
los alojamientos del inmueble actualmente asignado, con su estado.
Permite editar nombre, descripcion opcional (hasta 2500 caracteres), inmueble
asignado, Disponible y Habilitado. Los tachos SVG limpian nombre y descripcion.
La descripcion se carga de la base, se compara en la confirmacion y se guarda
con el resto de los datos; puede vaciarse y se conserva al cancelar.
El inmueble destino debe existir, no estar eliminado
y pertenecer a la misma empresa; puede estar inhabilitado, como al crear.
Guardar usa POST con CSRF, transaccion y redireccion 303 conservando empresa,
alojamiento y embed. Tras guardar una reasignacion, la tabla muestra el nuevo
inmueble; cambiar el combo de destino sin guardar no modifica la asignacion.

Configuracion > Mis huespedes implementa Crear, Actualizar datos y
Vetar/Permitir. Las paginas siguen la jerarquia
Configuracion/MisHuespedes/{Crear,Actualizar,Vetar}/.

Crear huesped exige nombres, apellidos, tipo y numero de documento. Fecha de
nacimiento, nacionalidad, telefono, correo y direccion son opcionales salvo
que el dato enviado exceda su longitud o tenga formato invalido. Vetado inicia
en falso.

Actualizar datos muestra un combo de huespedes de la empresa y permite editar
todos los campos salvo vetado. Guardar datos conserva el identificador,
valida los campos y los datos confirmados bajo bloqueo.

Vetar/Permitir lista nombre, documento y estado de los huespedes de la empresa.
Permite alternar vetado con confirmacion, sin borrar ni modificar otros datos.
Los cambios requieren POST con CSRF y se realizan mediante la vista
vw_gestalo_huespedes dentro de una transaccion.

MisPropiedades/Inmuebles/Eliminar/eliminar.php lista los inmuebles de la empresa con filtros y Actualizar
inmuebles. Seleccionar un registro no eliminado abre detalle.php en la misma carpeta,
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

MisPropiedades/Alojamientos/Eliminar/eliminar.php lista los alojamientos no eliminados de la empresa,
incluidos los deshabilitados, con filtros por nombre e inmueble y Actualizar
alojamientos. Seleccionar abre detalle.php en la misma carpeta con los datos
del alojamiento y su inmueble a la derecha. El boton rojo Eliminar alojamiento
solicita confirmacion previa y reutiliza la eliminacion logica individual,
con CSRF, token de un solo uso y comprobacion transaccional de los datos.
Solo cambia eliminado a 1: conserva el inmueble, otros alojamientos y registros
relacionados. No hay traslado ni eliminacion conjunta de inmuebles en este
acceso. Aceptar redirige con 303 al listado y muestra un aviso una sola vez;
Cancelar conserva la ficha sin cambios.
