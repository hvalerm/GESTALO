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
  util/
    interacciones.php
    tarifa.php
  README.txt

La estructura y las rutas coinciden con el modulo desplegable. Cada acceso
del menu es una carpeta con su pagina principal del mismo nombre y los
archivos que solo usa ese acceso; util/interacciones.php es un recurso interno
compartido, no una pagina publica. El router permite solo las nuevas paginas
y no expone util ni mantiene las rutas antiguas de la raiz. Las opciones aun
sin implementar siguen en el menu sin carpetas ni archivos vacios.

Configuracion/util/tarifa.php comparte los campos de moneda y precio entre
los cuatro formularios. El catalogo local incluye monedas vigentes, simbolos
y paises/territorios, con filtro por codigo, simbolo o pais. Precio admite cero
y hasta dos decimales, con maximo 99999999999.99. Se guardan y confirman juntos;
la vista previa sigue usando datos ficticios, sin modificar una base real.
Nuevo alojamiento vacia moneda y precio tras mostrar el resultado bloqueado.

Los avisos de accion y empresa usan un bloque azul destacado con borde
lateral y el nombre de la empresa en texto mas grande y negrita.

Todos los listados, combos y detalles cargan solo registros no eliminados
(eliminado = 0). Los alojamientos requieren tambien un inmueble no eliminado.
Los deshabilitados siguen disponibles para su administracion. Los registros
historicos se conservan en la base, pero no se muestran en estas pantallas.

Las tablas no muestran columnas de ID. Los identificadores necesarios se
conservan en campos hidden, valores de seleccion o enlaces para operar sobre
el registro correcto; las tablas informativas no agregan campos ocultos.

Crear, habilitar/deshabilitar, guardar datos y eliminar muestran un dialogo de
confirmacion reutilizable antes de ejecutar la operacion. Aceptar valida
nuevamente los datos, CSRF y un token de sesion de un solo uso, vinculado a
accion y empresa, con expiracion de diez minutos. Cancelar no guarda.
Los tachos SVG no requieren confirmacion. El dialogo tambien permite enviar
la decision sin JavaScript. Los avisos inferiores duran cuatro segundos:
verde para acciones realizadas y rojo para cancelaciones; los errores
permanecen visibles. Las escrituras aceptadas siguen siendo temporales.

Esta carpeta representa la configuracion propia del modulo en la vista previa.
Inmuebles > Crear valida los campos, guarda en SQLite temporal y redirige al
detalle ficticio con acceso para crear un alojamiento. Alojamientos > Crear
permite seleccionar los inmuebles de prueba y marcar Disponible/Habilitado.
Incluye una descripcion opcional de hasta 2500 caracteres, validada e incluida
en la confirmacion. Tras crear o recargar se conserva visible y bloqueada.
Nuevo alojamiento vacia nombre y descripcion y conserva inmueble y casillas.
Los datos de la vista previa no se conservan al terminar cada solicitud.
La tabla de inmuebles filtra por nombre, direccion y zona horaria.
Las demas opciones sin pagina siguen mostrando construccion desde el panel.

Inmuebles > Habilitar/Deshabilitar muestra filtros y acciones por fila.
Los cambios de estado son temporales en la vista previa y se pierden al
recargar; no modifican una base de datos real.

Alojamientos > Habilitar/Deshabilitar utiliza el mismo flujo, con filtros
por nombre de alojamiento e inmueble y acciones por fila. Sus cambios
tambien son temporales y no modifican la disponibilidad.

Inmuebles > Actualizar datos permite filtrar el combo por nombre, consultar
los alojamientos del inmueble seleccionado y editar nombre, direccion y zona
horaria. Los botones SVG de tacho limpian cada campo; el guardado rechaza
nombres en uso por otro inmueble de la empresa. Los cambios de esta pagina
se muestran en la respuesta, pero se pierden al recargar la vista previa.

Alojamientos > Actualizar datos permite filtrar los nombres del combo y
editar nombre, descripcion opcional de hasta 2500 caracteres, inmueble
asignado, Disponible y Habilitado. La descripcion se carga de la base,
se compara en la confirmacion y se guarda con el resto de los campos.
Puede vaciarse y se conserva al cancelar. A la derecha
muestra los alojamientos del inmueble actualmente asignado, actualizado
tras guardar. Los tachos SVG limpian nombre y descripcion. Tambien utiliza datos temporales
y no modifica una base de datos real.

Inmuebles > Eliminar muestra filtros, Actualizar inmuebles y enlaces al detalle.
El detalle presenta los datos y, a la derecha, los alojamientos con Eliminar
en rojo por fila. Cada eliminacion individual requiere confirmacion.
Eliminar inmueble ofrece primero trasladar sus alojamientos no eliminados a
otro inmueble de la empresa o eliminarlos junto con el inmueble. El combo
de destino tiene filtro y un tacho para limpiarlo. Cada alternativa abre
una confirmacion final; sin alojamientos no eliminados se abre directamente.
Cancelar no escribe. Los inmuebles destino pueden estar deshabilitados,
pero no eliminados ni ser el inmueble de origen.
La operacion es transaccional y logica: conserva los registros historicos ya
eliminados y comprueba nuevamente los datos confirmados bajo bloqueo antes
de escribir. Trasladar conserva nombres, disponibilidad y habilitacion.
Los resultados se muestran solo en la respuesta actual; se pierden en la
siguiente solicitud y nunca modifican la base de produccion.

Alojamientos > Eliminar lista los registros no eliminados con filtros por
nombre e inmueble y Actualizar alojamientos. Seleccionar muestra su ficha
y el inmueble asignado a la derecha. Eliminar alojamiento, en rojo, requiere
confirmacion previa. Cancelar no escribe; Aceptar elimina logicamente solo
ese alojamiento, conservando el inmueble, los demas alojamientos y los registros
relacionados. Reutiliza CSRF, token de un solo uso y comprobacion de los datos
confirmados dentro de la transaccion. No ofrece eliminar inmuebles ni traslado.
La vista previa oculta la ficha eliminada en la respuesta actual, pero sus
cambios siguen siendo temporales y se pierden en la siguiente solicitud.
