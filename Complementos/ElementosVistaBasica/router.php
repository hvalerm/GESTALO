<?php
// Solo se exponen las rutas necesarias para la vista previa local.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$permitidas = [
    '/Complementos/ElementosVistaBasica/ModoAnfitrion/vistaAnfitrion.php' => __DIR__ . '/ModoAnfitrion/vistaAnfitrion.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Nucleo/calendario.php' => __DIR__ . '/Modulos/GESTALO/Nucleo/calendario.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_detalle.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_detalle.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/alojamiento_crear.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/alojamiento_crear.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_crear.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_crear.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_habilitar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_habilitar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_actualizar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_actualizar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_eliminar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_eliminar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/inmueble_eliminar_detalle.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/inmueble_eliminar_detalle.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/alojamiento_habilitar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/alojamiento_habilitar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/alojamiento_actualizar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/alojamiento_actualizar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/alojamiento_eliminar.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/alojamiento_eliminar.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/alojamiento_eliminar_detalle.php' => __DIR__ . '/Modulos/GESTALO/Configuracion/alojamiento_eliminar_detalle.php',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Nucleo/calendario.js' => __DIR__ . '/Modulos/GESTALO/Nucleo/calendario.js',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Nucleo/calendario.css' => __DIR__ . '/Modulos/GESTALO/Nucleo/calendario.css',
    '/Complementos/ElementosVistaBasica/Modulos/GESTALO/img/SIM.png' => __DIR__ . '/Modulos/GESTALO/img/SIM.png',
    '/Complementos/ElementosVistaBasica/img/OpenDoors.png' => __DIR__ . '/img/OpenDoors.png',
    '/Complementos/ElementosVistaBasica/img/SIM.png' => __DIR__ . '/img/SIM.png',
];
if (!is_string($path) || !isset($permitidas[$path])) {
    http_response_code(404);
    exit('Recurso no disponible en la vista previa.');
}
$archivo = $permitidas[$path];
if (str_ends_with($archivo, '.php')) {
    if (str_starts_with($path, '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/')) {
        define('GESTALO_VISTA_PREVIA', true);
    }
    require $archivo;
} else {
    $tipos = ['html' => 'text/html; charset=UTF-8', 'js' => 'text/javascript', 'css' => 'text/css', 'png' => 'image/png'];
    header('Content-Type: ' . $tipos[pathinfo($archivo, PATHINFO_EXTENSION)]);
    readfile($archivo);
}
