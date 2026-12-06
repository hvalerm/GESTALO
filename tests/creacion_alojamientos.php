<?php
$base = $argv[1] ?? 'http://127.0.0.1:8141';
if (preg_match('~\Ahttp://(?:127\.0\.0\.1|localhost):[0-9]+\z~', $base) !== 1) {
    throw new InvalidArgumentException('Usa la URL HTTP del servidor local de vista previa, con su puerto.');
}
$ruta = '/Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/MisPropiedades/';
$cookie = '';

function comprobarCreacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function solicitarCreacion(string $pagina, ?array $datos = null): array
{
    global $base, $ruta, $cookie;
    $opciones = [
        'method' => $datos === null ? 'GET' : 'POST',
        'header' => "Cookie: $cookie\r\n",
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 10,
    ];
    if ($datos !== null) {
        $opciones['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $opciones['content'] = http_build_query($datos);
    }
    $html = file_get_contents($base . $ruta . $pagina, false, stream_context_create(['http' => $opciones]));
    comprobarCreacion($html !== false, 'No se pudo consultar la vista previa.');
    $codigo = 0;
    $destino = '';
    foreach ($http_response_header as $cabecera) {
        if (preg_match('~^HTTP/\S+ ([0-9]+)~', $cabecera, $coincidencias)) {
            $codigo = (int) $coincidencias[1];
        } elseif (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $cabecera, $coincidencias)) {
            $cookie = $coincidencias[1];
        } elseif (stripos($cabecera, 'Location: ') === 0) {
            $destino = substr($cabecera, 10);
        }
    }
    return ['html' => $html, 'codigo' => $codigo, 'destino' => $destino];
}

function elementoCreacion(string $html, string $consulta): DOMElement
{
    $documento = new DOMDocument();
    $errores = libxml_use_internal_errors(true);
    try {
        $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
        $elemento = (new DOMXPath($documento))->query($consulta)->item(0);
        comprobarCreacion($elemento instanceof DOMElement, 'No se encontro el elemento: ' . $consulta);
        return $elemento;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($errores);
    }
}

function decidirCreacion(array $respuesta, string $pagina, string $decision): array
{
    comprobarCreacion($respuesta['codigo'] === 200, 'No se abrio la confirmacion.');
    return solicitarCreacion($pagina, [
        'empresa' => '1',
        'csrf' => elementoCreacion($respuesta['html'], '//input[@name="csrf"]')->getAttribute('value'),
        'gestalo_token' => elementoCreacion($respuesta['html'], '//input[@name="gestalo_token"]')->getAttribute('value'),
        'gestalo_decision' => $decision,
    ]);
}

$pagina = 'Alojamientos/Crear/crear.php?empresa=1&idInmueble=1&embed=1';
$inicial = solicitarCreacion($pagina);
comprobarCreacion($inicial['codigo'] === 200 && str_contains($inicial['html'], 'Empresa de prueba'),
    'Inicia el servidor de vista previa antes de ejecutar esta prueba.');
$csrf = elementoCreacion($inicial['html'], '//input[@name="csrf"]')->getAttribute('value');
foreach (['Inmuebles/Crear/crear.php', 'Inmuebles/Habilitar/habilitar.php', 'Inmuebles/Actualizar/actualizar.php',
    'Inmuebles/Eliminar/eliminar.php', 'Inmuebles/Crear/detalle.php?idInmueble=1',
    'Inmuebles/Eliminar/detalle.php?idInmueble=1', 'Alojamientos/Crear/crear.php',
    'Alojamientos/Habilitar/habilitar.php', 'Alojamientos/Actualizar/actualizar.php', 'Alojamientos/Eliminar/eliminar.php',
    'Alojamientos/Eliminar/detalle.php?idAlojamiento=1'] as $acceso) {
    $respuesta = solicitarCreacion($acceso . (str_contains($acceso, '?') ? '&' : '?') . 'empresa=1&embed=1');
    comprobarCreacion($respuesta['codigo'] === 200 && str_contains($respuesta['html'], 'Empresa de prueba'),
        'La pagina reorganizada no carga: ' . $acceso);
    comprobarCreacion(elementoCreacion($respuesta['html'], '//link[@rel="icon"]')->getAttribute('href') === '../../../../img/SIM.png',
        'El favicon no apunta a la imagen del modulo desde: ' . $acceso);
}
$descripcion = "Informacion <prueba>\nSegunda linea & detalles.";
$datos = ['empresa' => '1', 'csrf' => $csrf, 'idInmueble' => '1', 'nombreAlojamiento' => 'Suite <prueba>',
    'tipoMoneda' => 'USD', 'precio' => '1234.50',
    'descripcionAlojamiento' => ' ' . $descripcion . ' ', 'habilitado' => '1'];
$tarifasInvalidas = [
    ['tipoMoneda' => 'ZZZ', 'precio' => '1'], ['tipoMoneda' => 'PEN', 'precio' => '-0.01'],
    ['tipoMoneda' => 'USD', 'precio' => '0.001'], ['tipoMoneda' => 'USD', 'precio' => '100000000000'],
    ['tipoMoneda' => ['PEN'], 'precio' => '1'], ['tipoMoneda' => 'PEN', 'precio' => ['1']],
];
foreach ($tarifasInvalidas as $tarifa) {
    $rechazada = solicitarCreacion($pagina, array_replace($datos, $tarifa));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'Crear alojamiento confirma una moneda o precio invalidos.');
}
foreach ([str_repeat('á', 2501), ['texto alterado']] as $descripcionInvalida) {
    $rechazada = solicitarCreacion($pagina, array_replace($datos, ['descripcionAlojamiento' => $descripcionInvalida]));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'La descripcion invalida no se rechaza antes de confirmar.');
}
$cancelada = decidirCreacion(solicitarCreacion($pagina, $datos), $pagina, 'cancelar');
comprobarCreacion(!elementoCreacion($cancelada['html'], '//input[@id="nombreAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($cancelada['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === $descripcion
    && !elementoCreacion($cancelada['html'], '//textarea[@id="descripcionAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($cancelada['html'], '//button[@id="nuevoAlojamiento"]')->hasAttribute('disabled'),
    'Cancelar bloquea el nombre o habilita Nuevo alojamiento.');
$creada = decidirCreacion(solicitarCreacion($pagina, $datos), $pagina, 'aceptar');
comprobarCreacion($creada['codigo'] === 200
    && elementoCreacion($creada['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value') === 'Suite <prueba>'
    && elementoCreacion($creada['html'], '//input[@id="nombreAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($creada['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === $descripcion
    && elementoCreacion($creada['html'], '//textarea[@id="descripcionAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($creada['html'], '//select[@id="tipoMoneda"]/option[@selected]')->getAttribute('value') === 'USD'
    && elementoCreacion($creada['html'], '//input[@id="precio"]')->getAttribute('value') === '1234.50'
    && str_contains($creada['html'], 'Informacion &lt;prueba&gt;')
    && elementoCreacion($creada['html'], '//button[@id="crearAlojamiento"]')->hasAttribute('disabled')
    && !elementoCreacion($creada['html'], '//button[@id="nuevoAlojamiento"]')->hasAttribute('disabled')
    && !elementoCreacion($creada['html'], '//input[@id="disponible"]')->hasAttribute('checked')
    && elementoCreacion($creada['html'], '//input[@id="habilitado"]')->hasAttribute('checked'),
    'La creacion no conserva los datos o los estados de los controles.');
$recarga = solicitarCreacion($pagina);
comprobarCreacion(elementoCreacion($recarga['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value') === 'Suite <prueba>'
    && elementoCreacion($recarga['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === $descripcion
    && elementoCreacion($recarga['html'], '//button[@id="crearAlojamiento"]')->hasAttribute('disabled'),
    'Recargar pierde el resultado de la creacion.');
$otra = solicitarCreacion('Alojamientos/Crear/crear.php?empresa=1&idInmueble=2');
comprobarCreacion(elementoCreacion($otra['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value') === ''
    && elementoCreacion($otra['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === ''
    && elementoCreacion($otra['html'], '//button[@id="nuevoAlojamiento"]')->hasAttribute('disabled'),
    'Se muestran datos creados para otro inmueble.');
$invalida = solicitarCreacion($pagina . '&nuevo[]=1');
comprobarCreacion($invalida['codigo'] === 400, 'Se acepta una solicitud Nuevo alterada.');
$nueva = solicitarCreacion($pagina . '&nuevo=1');
comprobarCreacion(elementoCreacion($nueva['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value') === ''
    && elementoCreacion($nueva['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === ''
    && !elementoCreacion($nueva['html'], '//textarea[@id="descripcionAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($nueva['html'], '//input[@id="precio"]')->getAttribute('value') === ''
    && !elementoCreacion($nueva['html'], '//input[@id="nombreAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($nueva['html'], '//button[@id="nuevoAlojamiento"]')->hasAttribute('disabled')
    && !elementoCreacion($nueva['html'], '//input[@id="disponible"]')->hasAttribute('checked')
    && elementoCreacion($nueva['html'], '//option[@selected]')->getAttribute('value') === '1',
    'Nuevo no vacia el nombre, desbloquea los controles o conserva el inmueble y las casillas.');

$editarAlojamiento = 'Alojamientos/Actualizar/actualizar.php?empresa=1&idAlojamiento=1&embed=1';
$formularioEdicion = solicitarCreacion($editarAlojamiento);
$datosEditarAlojamiento = ['empresa' => '1', 'csrf' => $csrf, 'idAlojamiento' => '1',
    'tipoMoneda' => elementoCreacion($formularioEdicion['html'], '//select[@id="tipoMoneda"]/option[@selected]')->getAttribute('value'),
    'precio' => elementoCreacion($formularioEdicion['html'], '//input[@id="precio"]')->getAttribute('value'),
    'idInmueble' => elementoCreacion($formularioEdicion['html'], '//select[@id="idInmueble"]/option[@selected]')->getAttribute('value'),
    'nombreAlojamiento' => elementoCreacion($formularioEdicion['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value'),
    'descripcionAlojamiento' => elementoCreacion($formularioEdicion['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent];
foreach (['disponible', 'habilitado'] as $campo) {
    if (elementoCreacion($formularioEdicion['html'], '//input[@id="' . $campo . '"]')->hasAttribute('checked')) {
        $datosEditarAlojamiento[$campo] = '1';
    }
}
$sinCambios = decidirCreacion(solicitarCreacion($editarAlojamiento, $datosEditarAlojamiento), $editarAlojamiento, 'aceptar');
comprobarCreacion(str_contains($sinCambios['html'], 'No hay cambios que guardar.'),
    'La descripcion provoca un cambio al guardar los mismos datos.');
$datosEditarAlojamiento['descripcionAlojamiento'] = "Descripcion <editada>\nSegunda linea.";
$datosEditarAlojamiento['tipoMoneda'] = 'JPY';
$datosEditarAlojamiento['precio'] = '99999999999.99';
foreach ($tarifasInvalidas as $tarifa) {
    $rechazada = solicitarCreacion($editarAlojamiento, array_replace($datosEditarAlojamiento, $tarifa));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'Editar alojamiento confirma una moneda o precio invalidos.');
}
foreach ([str_repeat('á', 2501), ['texto alterado']] as $descripcionInvalida) {
    $rechazada = solicitarCreacion($editarAlojamiento, array_replace($datosEditarAlojamiento, ['descripcionAlojamiento' => $descripcionInvalida]));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'Editar no rechaza la descripcion invalida antes de confirmar.');
}
$canceladaEdicionAlojamiento = decidirCreacion(solicitarCreacion($editarAlojamiento, $datosEditarAlojamiento), $editarAlojamiento, 'cancelar');
comprobarCreacion(elementoCreacion($canceladaEdicionAlojamiento['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent
    === $datosEditarAlojamiento['descripcionAlojamiento'], 'Cancelar pierde la descripcion editada.');
$guardadaEdicionAlojamiento = decidirCreacion(solicitarCreacion($editarAlojamiento, $datosEditarAlojamiento), $editarAlojamiento, 'aceptar');
comprobarCreacion($guardadaEdicionAlojamiento['codigo'] === 200
    && str_contains($guardadaEdicionAlojamiento['html'], 'Los datos del alojamiento se guardaron correctamente.')
    && elementoCreacion($guardadaEdicionAlojamiento['html'], '//input[@id="precio"]')->getAttribute('value') === '99999999999.99'
    && elementoCreacion($guardadaEdicionAlojamiento['html'], '//select[@id="tipoMoneda"]/option[@selected]')->getAttribute('value') === 'JPY'
    && elementoCreacion($guardadaEdicionAlojamiento['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent
        === $datosEditarAlojamiento['descripcionAlojamiento']
    && str_contains($guardadaEdicionAlojamiento['html'], 'Descripcion &lt;editada&gt;'),
    'Editar no guarda un cambio solo de descripcion o interpreta su contenido como HTML.');

$inmueble = 'Inmuebles/Crear/crear.php?empresa=1&embed=1';
$formulario = solicitarCreacion($inmueble);
comprobarCreacion(!elementoCreacion($formulario['html'], '//input[@id="esAlojamiento"]')->hasAttribute('checked'),
    'Es tambien un alojamiento empieza marcado.');
$datosInmueble = [
    'empresa' => '1',
    'csrf' => elementoCreacion($formulario['html'], '//input[@name="csrf"]')->getAttribute('value'),
    'nombreInmueble' => 'Inmueble <nuevo>',
    'direccionInmueble' => 'Calle de prueba',
    'zonaHoraria' => 'America/Lima',
    'habilitado' => '1',
];
$creado = decidirCreacion(solicitarCreacion($inmueble, $datosInmueble), $inmueble, 'aceptar');
comprobarCreacion($creado['codigo'] === 303, 'Crear inmueble no redirige a su ficha.');
comprobarCreacion(str_starts_with($creado['destino'], 'detalle.php?'), 'El alta no apunta a la nueva ficha.');
$ficha = solicitarCreacion('Inmuebles/Crear/' . $creado['destino']);
$enlace = elementoCreacion($ficha['html'], '//a[contains(@href, "../../Alojamientos/Crear/crear.php")]')->getAttribute('href');
$alojamiento = solicitarCreacion(substr($enlace, strlen('../../')));
comprobarCreacion($alojamiento['codigo'] === 200 && str_contains($alojamiento['html'], 'Inmueble creado:')
    && str_contains($alojamiento['html'], 'Inmueble &lt;nuevo&gt;')
    && str_contains(elementoCreacion($alojamiento['html'], '//option[@selected]')->textContent, 'Inmueble <nuevo>'),
    'No se identifica de forma segura el inmueble recien creado.');
$datosUnidad = $datosInmueble + ['esAlojamiento' => '1', 'nombreAlojamiento' => 'Alojamiento completo',
    'tipoMonedaAlojamiento' => 'EUR', 'precioAlojamiento' => '123.45',
    'descripcionAlojamiento' => 'Descripcion <segura>', 'disponibleAlojamiento' => '1', 'habilitadoAlojamiento' => '1'];
$datosUnidad['nombreInmueble'] = 'Unidad HTTP';
foreach ($tarifasInvalidas as $tarifa) {
    $rechazada = solicitarCreacion($inmueble, array_replace($datosUnidad, [
        'tipoMonedaAlojamiento' => $tarifa['tipoMoneda'], 'precioAlojamiento' => $tarifa['precio']]));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'Crear inmueble completo confirma una tarifa invalida.');
}
$sinNombre = solicitarCreacion($inmueble, array_replace($datosUnidad, ['nombreAlojamiento' => '']));
comprobarCreacion($sinNombre['codigo'] === 422 && !str_contains($sinNombre['html'], 'name="gestalo_token"'),
    'El alojamiento vacio no se rechaza antes de confirmar la unidad.');
$canceladaUnidad = decidirCreacion(solicitarCreacion($inmueble, $datosUnidad), $inmueble, 'cancelar');
comprobarCreacion(elementoCreacion($canceladaUnidad['html'], '//input[@id="esAlojamiento"]')->hasAttribute('checked')
    && elementoCreacion($canceladaUnidad['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === 'Descripcion <segura>',
    'Cancelar pierde el check o los campos de la unidad.');
$unidad = decidirCreacion(solicitarCreacion($inmueble, $datosUnidad), $inmueble, 'aceptar');
comprobarCreacion($unidad['codigo'] === 303, 'La unidad no redirige a su ficha.');
$fichaUnidad = solicitarCreacion('Inmuebles/Crear/' . $unidad['destino']);
comprobarCreacion($fichaUnidad['codigo'] === 200
    && str_contains($fichaUnidad['html'], 'Alojamiento del inmueble completo')
    && str_contains($fichaUnidad['html'], 'Alojamiento completo')
    && str_contains($fichaUnidad['html'], 'Descripcion &lt;segura&gt;')
    && !str_contains($fichaUnidad['html'], 'Crear alojamiento para este inmueble'),
    'La ficha omite el alojamiento unico, interpreta HTML o permite crear otro.');
parse_str((string) parse_url($unidad['destino'], PHP_URL_QUERY), $parametrosUnidad);
$idUnidad = $parametrosUnidad['idInmueble'];
$editar = 'Inmuebles/Actualizar/actualizar.php?empresa=1&idInmueble=' . $idUnidad . '&embed=1';
$fichaEdicion = solicitarCreacion($editar);
comprobarCreacion($fichaEdicion['codigo'] === 200
    && elementoCreacion($fichaEdicion['html'], '//input[@id="esAlojamiento"]')->hasAttribute('disabled')
    && elementoCreacion($fichaEdicion['html'], '//input[@id="esAlojamiento"]')->hasAttribute('checked')
    && elementoCreacion($fichaEdicion['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === 'Descripcion <segura>',
    'La edicion no carga el alojamiento o permite cambiar el tipo.');
$datosEditar = ['empresa' => '1', 'csrf' => $datosUnidad['csrf'], 'idInmueble' => $idUnidad,
    'tipoMonedaAlojamiento' => 'USD', 'precioAlojamiento' => '456.78',
    'nombreInmueble' => 'Unidad editada HTTP', 'direccionInmueble' => 'Direccion editada', 'zonaHoraria' => 'Europe/Madrid',
    'nombreAlojamiento' => 'Alojamiento editado HTTP', 'descripcionAlojamiento' => 'Descripcion editada', 'disponibleAlojamiento' => '1'];
foreach ($tarifasInvalidas as $tarifa) {
    $rechazada = solicitarCreacion($editar, array_replace($datosEditar, [
        'tipoMonedaAlojamiento' => $tarifa['tipoMoneda'], 'precioAlojamiento' => $tarifa['precio']]));
    comprobarCreacion($rechazada['codigo'] === 422 && !str_contains($rechazada['html'], 'name="gestalo_token"'),
        'Editar inmueble completo confirma una tarifa invalida.');
}
$canceladaEdicion = decidirCreacion(solicitarCreacion($editar, $datosEditar), $editar, 'cancelar');
comprobarCreacion(elementoCreacion($canceladaEdicion['html'], '//input[@id="nombreAlojamiento"]')->getAttribute('value') === 'Alojamiento editado HTTP',
    'Cancelar la edicion pierde los campos del alojamiento.');
$guardadaEdicion = decidirCreacion(solicitarCreacion($editar, $datosEditar), $editar, 'aceptar');
comprobarCreacion($guardadaEdicion['codigo'] === 200
    && elementoCreacion($guardadaEdicion['html'], '//input[@id="precioAlojamiento"]')->getAttribute('value') === '456.78'
    && elementoCreacion($guardadaEdicion['html'], '//select[@id="tipoMonedaAlojamiento"]/option[@selected]')->getAttribute('value') === 'USD'
    && str_contains($guardadaEdicion['html'], '<caption>Unidad editada HTTP</caption>')
    && str_contains($guardadaEdicion['html'], '<td>Alojamiento editado HTTP</td>')
    && !elementoCreacion($guardadaEdicion['html'], '//input[@id="habilitadoAlojamiento"]')->hasAttribute('checked'),
    'Guardar no actualiza conjuntamente los campos y la tabla.');
$tipoAlterado = solicitarCreacion($editar, $datosEditar + ['esAlojamiento' => '0']);
comprobarCreacion($tipoAlterado['codigo'] === 422 && !str_contains($tipoAlterado['html'], 'name="gestalo_token"'),
    'Una solicitud alterada puede cambiar el tipo.');
$extra = solicitarCreacion('Alojamientos/Crear/crear.php?empresa=1&idInmueble=' . $idUnidad);
comprobarCreacion($extra['codigo'] === 409 && str_contains($extra['html'], 'No admite otros alojamientos.'),
    'El formulario permite otro alojamiento en el inmueble completo.');
$eliminarUnidad = 'Inmuebles/Eliminar/detalle.php?empresa=1&idInmueble=' . $idUnidad . '&embed=1';
$fichaEliminar = solicitarCreacion($eliminarUnidad);
comprobarCreacion($fichaEliminar['codigo'] === 200 && str_contains($fichaEliminar['html'], 'Se elimina con el inmueble')
    && !str_contains($fichaEliminar['html'], 'name="idAlojamiento"'),
    'La ficha permite eliminar el alojamiento de la unidad por separado.');
$listaAlojamientos = solicitarCreacion('Alojamientos/Eliminar/eliminar.php?empresa=1&embed=1');
$enlaceUnidad = elementoCreacion($listaAlojamientos['html'], '//tr[td[text()="Alojamiento completo"]]//a')->getAttribute('href');
$detalleAlojamiento = solicitarCreacion('Alojamientos/Eliminar/' . $enlaceUnidad);
parse_str((string) parse_url($enlaceUnidad, PHP_URL_QUERY), $parametrosAlojamiento);
$editarUnidadAlojamiento = solicitarCreacion('Alojamientos/Actualizar/actualizar.php?' . http_build_query($parametrosAlojamiento));
comprobarCreacion(elementoCreacion($editarUnidadAlojamiento['html'], '//textarea[@id="descripcionAlojamiento"]')->textContent === 'Descripcion <segura>',
    'Editar alojamiento no carga la descripcion existente de la base.');
$enlaceInmueble = elementoCreacion($detalleAlojamiento['html'],
    '//a[contains(@href, "../../Inmuebles/Eliminar/detalle.php")]')->getAttribute('href');
$destinoInmueble = solicitarCreacion(substr($enlaceInmueble, strlen('../../')));
comprobarCreacion($destinoInmueble['codigo'] === 200
    && str_contains($destinoInmueble['html'], 'Se elimina con el inmueble'),
    'El alojamiento completo no enlaza al inmueble en su nueva carpeta.');
$decisionUnidad = solicitarCreacion($eliminarUnidad, [
    'empresa' => '1', 'csrf' => $datosUnidad['csrf'], 'tipo' => 'inmueble', 'idInmueble' => $idUnidad, 'modo' => 'todos',
]);
comprobarCreacion($decisionUnidad['codigo'] === 200
    && str_contains($decisionUnidad['html'], 'name="gestalo_token"')
    && !str_contains($decisionUnidad['html'], 'Cambiar alojamientos a inmueble seleccionado'),
    'Eliminar la unidad no confirma directamente el borrado conjunto.');
echo "Pruebas del formulario de creacion de alojamientos: correctas.\n";
