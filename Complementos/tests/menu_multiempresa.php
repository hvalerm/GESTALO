<?php
$raiz = dirname(__DIR__);
require_once $raiz . '/ElementosVistaBasica/util/BaseDatos/conexion_mysql.php';
putenv('DB_NAME_MODULO=vista_previa');
$pdo = conexionVistaPrevia();
$pdo->exec("INSERT INTO inmuebles (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado)
    VALUES (3, 2, 'Inmueble empresa dos', 'Calle de prueba 3', 'America/Lima', 1, 0)");
$pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES (4, 2, 3, 'Alojamiento empresa dos', 1, 1, 0)");
$construirMenu = require $raiz . '/ElementosVistaBasica/Modulos/GESTALO/menuLateral.php';
$_SESSION['empresa_id'] = 999;

$modulo = ['idModulo' => 1, 'nombreModulo' => 'GESTALO', 'idEmpresa' => 1, 'multiempresa' => true];
$primera = $construirMenu($modulo, 'OpenDoors');
$modulo['idEmpresa'] = 2;
$segunda = $construirMenu($modulo, 'OpenDoors');
$primeraOtraVez = $construirMenu(array_replace($modulo, ['idEmpresa' => 1]), 'OpenDoors');
$disponiblesUna = $primera['principal'][2][1][1][0][1];
$disponiblesDos = $segunda['principal'][2][1][1][0][1];
if ($disponiblesUna[0][0] !== 'Casa de ejemplo'
    || count($disponiblesDos) !== 1
    || $disponiblesDos[0][0] !== 'Inmueble empresa dos'
    || $disponiblesDos[0][1][0][0] !== 'Alojamiento empresa dos'
    || $primeraOtraVez !== $primera) {
    throw new RuntimeException('Los menús de empresas distintas se mezclan.');
}
if (str_contains($disponiblesDos[0][1][0][2], 'empresa=')) {
    throw new RuntimeException('El anfitrión debe añadir la empresa en modo multiempresa.');
}
$crearInmueble = $primera['configuracion'][1][0][1][0][1][0];
if ($crearInmueble[0] !== 'Crear'
    || $crearInmueble[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Crear/crear.php') {
    throw new RuntimeException('El acceso Crear inmueble no apunta a su formulario.');
}
$habilitarInmueble = $primera['configuracion'][1][0][1][0][1][1];
if ($habilitarInmueble[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Habilitar/habilitar.php') {
    throw new RuntimeException('El acceso Habilitar/Deshabilitar inmueble no apunta a su página.');
}
$crearAlojamiento = $primera['configuracion'][1][0][1][1][1][0];
$actualizarInmueble = $primera['configuracion'][1][0][1][0][1][2];
if ($actualizarInmueble[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/actualizar.php') {
    throw new RuntimeException('El acceso Actualizar datos de inmueble no apunta a su formulario.');
}
$eliminarInmueble = $primera['configuracion'][1][0][1][0][1][3];
if ($eliminarInmueble[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Eliminar/eliminar.php') {
    throw new RuntimeException('El acceso Eliminar inmueble no apunta a su listado.');
}
if ($crearAlojamiento[0] !== 'Crear'
    || $crearAlojamiento[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Crear/crear.php') {
    throw new RuntimeException('El acceso Crear alojamiento no apunta a su formulario.');
}
$habilitarAlojamiento = $primera['configuracion'][1][0][1][1][1][1];
$actualizarAlojamiento = $primera['configuracion'][1][0][1][1][1][2];
$eliminarAlojamiento = $primera['configuracion'][1][0][1][1][1][3];
if ($eliminarAlojamiento[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Eliminar/eliminar.php') {
    throw new RuntimeException('El acceso Eliminar alojamiento no apunta a su listado.');
}
if ($actualizarAlojamiento[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Actualizar/actualizar.php') {
    throw new RuntimeException('El acceso Actualizar datos de alojamiento no apunta a su formulario.');
}
if ($habilitarAlojamiento[2] !== '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Habilitar/habilitar.php') {
    throw new RuntimeException('El acceso Habilitar/Deshabilitar alojamiento no apunta a su página.');
}
foreach ([$crearInmueble, $habilitarInmueble, $actualizarInmueble, $eliminarInmueble,
    $crearAlojamiento, $habilitarAlojamiento, $actualizarAlojamiento, $eliminarAlojamiento] as $acceso) {
    $rutaModulo = substr($acceso[2], strlen('../Modulos/GESTALO/'));
    foreach ([$raiz . '/ElementosVistaBasica/Modulos/GESTALO/', dirname($raiz) . '/Modulos/GESTALO/'] as $directorio) {
        if (!is_file($directorio . $rutaModulo)) {
            throw new RuntimeException('El acceso del menu apunta a una pagina inexistente: ' . $acceso[2]);
        }
    }
}
$modulo['multiempresa'] = false;
$unica = $construirMenu($modulo, 'OpenDoors');
if (!str_contains($unica['principal'][2][1][1][0][1][0][1][0][2], '&empresa=2')) {
    throw new RuntimeException('El enlace de empresa única no conserva la empresa.');
}
echo "Pruebas de menús multiempresa: correctas.\n";
