<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/interacciones.php';

function verificarConfirmacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE empresas (idEmpresa INTEGER PRIMARY KEY)');
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec('CREATE TABLE inmuebles (idInmueble INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER, nombreInmueble TEXT COLLATE NOCASE, direccionInmueble TEXT, zonaHoraria TEXT, habilitado INTEGER DEFAULT 1, eliminado INTEGER DEFAULT 0)');
$pdo->exec('CREATE TABLE alojamientos (idAlojamiento INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, disponible INTEGER DEFAULT 1, habilitado INTEGER DEFAULT 1, eliminado INTEGER DEFAULT 0)');
$pdo->exec("INSERT INTO inmuebles VALUES (1, 1, 'Casa', 'Calle 1', 'America/Lima', 1, 0), (2, 1, 'Edificio', 'Calle 2', 'America/Lima', 1, 0), (3, 2, 'Otra empresa', 'Calle 3', 'America/Lima', 1, 0)");
$pdo->exec("INSERT INTO alojamientos VALUES (1, 1, 1, 'Habitación', 1, 1, 0)");
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$csrf = $_SESSION['csrf'];
$casos = [
    'inmueble_crear' => ['nombreInmueble' => 'Casa nueva', 'direccionInmueble' => 'Calle nueva', 'zonaHoraria' => 'America/Lima', 'habilitado' => '1'],
    'alojamiento_crear' => ['idInmueble' => '1', 'nombreAlojamiento' => 'Habitación nueva', 'disponible' => '1'],
    'inmueble_habilitar' => ['idInmueble' => '1', 'habilitado' => '0'],
    'alojamiento_habilitar' => ['idAlojamiento' => '1', 'habilitado' => '0'],
    'inmueble_actualizar' => ['idInmueble' => '1', 'nombreInmueble' => 'Casa editada', 'direccionInmueble' => 'Calle editada', 'zonaHoraria' => 'Europe/Madrid'],
    'alojamiento_actualizar' => ['idAlojamiento' => '1', 'idInmueble' => '2', 'nombreAlojamiento' => 'Habitación editada', 'habilitado' => '1'],
    'inmueble_eliminar' => ['tipo' => 'inmueble', 'idInmueble' => '1', 'modo' => 'trasladar', 'idDestino' => '2'],
    'alojamiento_eliminar' => ['tipo' => 'alojamiento', 'idInmueble' => '1', 'idAlojamiento' => '1'],
];
foreach ($casos as $accion => $datos) {
    $antes = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion(!gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa'),
        'La primera solicitud permite ejecutar la acción.');
    verificarConfirmacion((int) $pdo->query('SELECT total_changes()')->fetchColumn() === $antes,
        'Preparar la confirmación escribe en la base de datos.');
    $token = $estado['pendiente']['token'];
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
    $cancelada = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($cancelada['cancelada'] && !$cancelada['aceptada']
        && (int) $pdo->query('SELECT total_changes()')->fetchColumn() === $antes,
        'Cancelar no conserva la decisión o modifica la base.');
    try {
        gestaloConfirmarProcesamiento($cancelada, $pdo, $accion, 1, 'Empresa');
        throw new RuntimeException('Una cancelación vuelve a abrir la confirmación.');
    } catch (InvalidArgumentException $e) {
        verificarConfirmacion($cancelada['pendiente'] === null, 'Cancelar crea otro diálogo.');
    }
    ob_start();
    gestaloMostrarInteracciones($cancelada);
    $html = ob_get_clean();
    verificarConfirmacion(str_contains($html, 'gestalo-notificacion cancelada') && str_contains($html, 'role="status"'),
        'La cancelación no muestra la notificación accesible roja.');

    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa');
    $token = $estado['pendiente']['token'];
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $aceptada = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($aceptada['aceptada']
        && gestaloConfirmarProcesamiento($aceptada, $pdo, $accion, 1, 'Empresa'),
        'Aceptar no recupera y vuelve a validar los datos originales.');
    verificarConfirmacion((int) $pdo->query('SELECT total_changes()')->fetchColumn() === $antes,
        'Validar la aceptación ejecuta escrituras antes del servicio de la acción.');
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $repetida = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($repetida['error'] !== '' && !$repetida['aceptada'],
        'Permite reutilizar una confirmación consumida.');
}

$_POST = $casos['inmueble_actualizar'] + ['csrf' => $csrf];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
foreach ([
    ['accion' => 'alojamiento_actualizar', 'empresa' => 1, 'csrf' => $csrf],
    ['accion' => 'inmueble_actualizar', 'empresa' => 2, 'csrf' => $csrf],
    ['accion' => 'inmueble_actualizar', 'empresa' => 1, 'csrf' => 'incorrecto'],
] as $intento) {
    $_POST = ['csrf' => $intento['csrf'], 'empresa' => (string) $intento['empresa'], 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $rechazada = gestaloLeerDecision($intento['accion'], $intento['empresa'], $csrf);
    verificarConfirmacion($rechazada['error'] !== '' && !$rechazada['aceptada'],
        'La confirmación no valida acción, empresa o CSRF.');
}
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar', 'nombreInmueble' => 'Alterado'];
verificarConfirmacion(gestaloLeerDecision('inmueble_actualizar', 1, $csrf)['error'] !== '',
    'Permite alterar los datos enviados al aceptar.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
$pdo->exec("UPDATE inmuebles SET direccionInmueble = 'Cambio concurrente' WHERE idInmueble = 1");
try {
    gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Permite aceptar datos distintos de los presentados.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'cambiaron'), 'No informa la modificación concurrente.');
}

$_POST = ['idInmueble' => '1', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Cambio concurrente', 'zonaHoraria' => 'America/Lima', 'csrf' => $csrf];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
verificarConfirmacion($estado['pendiente']['sinCambios'], 'No identifica los datos sin cambios.');
$token = $estado['pendiente']['token'];
$_SESSION['gestalo_confirmaciones'][$token]['expira'] = time() - 1;
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
verificarConfirmacion(gestaloLeerDecision('inmueble_actualizar', 1, $csrf)['error'] !== '',
    'Permite aceptar una confirmación expirada.');

$_POST = ['nombreInmueble' => 'CASA', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima'];
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_crear', 1, 'Empresa');
    throw new RuntimeException('Muestra confirmación para un nombre duplicado.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'ya está en uso'), 'No valida el duplicado antes de confirmar.');
}
$_POST = ['idInmueble' => '3', 'nombreAlojamiento' => 'Ajeno'];
try {
    gestaloDatosConfirmacion($pdo, 'alojamiento_crear', 1, 'Empresa');
    throw new RuntimeException('Muestra confirmación para un inmueble de otra empresa.');
} catch (DomainException $e) {
}
$_POST = ['tipo' => 'inmueble', 'idInmueble' => '2', 'modo' => 'solo'];
try {
    gestaloDatosConfirmacion($pdo, 'alojamiento_eliminar', 1, 'Empresa');
    throw new RuntimeException('El acceso Eliminar alojamiento permite eliminar un inmueble.');
} catch (InvalidArgumentException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'alojamiento'), 'El rechazo de otra acción no es claro.');
}
$_POST = ['nombreInmueble' => '<script>alert(1)</script>', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima'];
$estado = gestaloLeerDecision('inmueble_crear', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa');
ob_start();
gestaloMostrarInteracciones($estado);
$html = ob_get_clean();
verificarConfirmacion(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
    && !str_contains($html, '<script>alert(1)</script>'), 'El diálogo interpreta los datos como HTML.');
echo "Pruebas de confirmaciones: correctas.\n";
