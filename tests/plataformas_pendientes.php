<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';

function comprobarPendientes(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE vw_gestalo_plataformas (idPlataforma INTEGER, nombrePlataforma TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER)');
$pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas_plataformas (idEmpresa INTEGER, idPlataforma INTEGER, habilitado INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas_plataformas_configuracion (
    idConfiguracion INTEGER, idEmpresa INTEGER, idPlataforma INTEGER, modalidadCobro TEXT,
    porcentaje TEXT, monto TEXT, moneda TEXT, frecuenciaCobro TEXT, metodoPagoCargo TEXT,
    referenciaPagoExterna TEXT, vigenteDesde TEXT, vigenteHasta TEXT, condiciones TEXT
)');
$pdo->exec("INSERT INTO vw_gestalo_plataformas VALUES
    (1, 'Airbnb'), (2, 'Booking'), (3, 'Directo'), (4, 'Otra'), (5, 'Suscripcion'), (6, 'Ajena')");
$pdo->exec('INSERT INTO vw_gestalo_empresas_plataformas VALUES
    (1,1,1), (1,2,1), (1,3,1), (1,4,0), (1,5,1), (2,6,1)');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro, monto, moneda, frecuenciaCobro)
    VALUES (1,1,2,'gratuito',NULL,NULL,NULL), (2,1,5,'suscripcion','20.00',NULL,'mensual')");

$opciones = gestaloPlataformasHabilitadas($pdo, 1);
comprobarPendientes(gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones) === [1, 5],
    'Debe incluir solo plataformas habilitadas sin configuración o con datos obligatorios incompletos.');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro) VALUES (3,1,1,'gratuito')");
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET moneda = 'PEN' WHERE idConfiguracion = 2");
comprobarPendientes(gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones) === [],
    'Las configuraciones válidas no deben quedar pendientes por campos opcionales vacíos.');
$suscripcion = ['modalidadCobro' => 'suscripcion', 'monto' => '20.00', 'moneda' => 'PEN', 'frecuenciaCobro' => 'mensual'];
$sinFechas = gestaloValidarConfiguracionPlataforma($suscripcion);
comprobarPendientes($sinFechas['vigenteDesde'] === null && $sinFechas['vigenteHasta'] === null,
    'Las fechas de suscripción deben poder omitirse.');
$soloHasta = gestaloValidarConfiguracionPlataforma($suscripcion + ['vigenteHasta' => '2026-12-31']);
comprobarPendientes($soloHasta['vigenteDesde'] === null && $soloHasta['vigenteHasta'] === '2026-12-31',
    'La fecha final debe poder indicarse sin fecha inicial.');
try {
    gestaloValidarConfiguracionPlataforma($suscripcion + ['vigenteDesde' => '2026-12-31', 'vigenteHasta' => '2026-01-01']);
    throw new RuntimeException('Se aceptó una fecha final anterior al inicio.');
} catch (InvalidArgumentException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'anterior'), 'No se validó el orden de las fechas.');
}
$_POST = $suscripcion + ['idPlataforma' => '5'];
$detalles = array_column(gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'], 'etiqueta');
comprobarPendientes(in_array('Vigente desde', $detalles, true) && in_array('Vigente hasta', $detalles, true),
    'La confirmación de suscripción debe mostrar las fechas.');
$_POST = ['idPlataforma' => '1', 'modalidadCobro' => 'gratuito', 'vigenteDesde' => '2026-01-01'];
$confirmacion = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa');
$detalles = array_column($confirmacion['detalles'], 'etiqueta');
comprobarPendientes(!in_array('Vigente desde', $detalles, true) && !in_array('Vigente hasta', $detalles, true)
    && $confirmacion['datos']['vigenteDesde'] === '2026-01-01',
    'Las fechas ocultas deben conservarse sin mostrarse para otras modalidades.');
$casosModalidad = [
    [['modalidadCobro' => 'gratuito'], ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Condiciones']],
    [['modalidadCobro' => 'porcentaje', 'porcentaje' => '10', 'frecuenciaCobro' => 'por_reserva'],
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Porcentaje', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Condiciones']],
    [['modalidadCobro' => 'monto_fijo', 'monto' => '20', 'moneda' => 'PEN', 'frecuenciaCobro' => 'por_reserva'],
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Monto', 'Moneda', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Condiciones']],
    [$suscripcion,
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Monto', 'Moneda', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Vigente desde', 'Vigente hasta', 'Condiciones']],
];
foreach ($casosModalidad as [$entrada, $etiquetasEsperadas]) {
    $_POST = $entrada + ['idPlataforma' => '1'];
    $detalles = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'];
    comprobarPendientes(array_column($detalles, 'etiqueta') === $etiquetasEsperadas,
        'La confirmación incluye campos que no corresponden a la modalidad elegida.');
    foreach ($detalles as $detalle) {
        comprobarPendientes(($detalle['nuevo'] ?? '') !== 'No aplica' && ($detalle['anterior'] ?? '') !== 'No aplica',
            'Un campo aplicable vacío no debe mostrarse como No aplica.');
    }
}
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET modalidadCobro = 'porcentaje', porcentaje = '10', frecuenciaCobro = 'por_reserva', referenciaPagoExterna = 'AUT-ANTERIOR' WHERE idConfiguracion = 3");
$_POST = ['idPlataforma' => '1', 'modalidadCobro' => 'porcentaje', 'porcentaje' => '10', 'frecuenciaCobro' => 'por_reserva'];
$detalles = array_column(gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'], null, 'etiqueta');
comprobarPendientes($detalles['Referencia de pago externa']['anterior'] === 'AUT-ANTERIOR'
    && $detalles['Referencia de pago externa']['nuevo'] === 'No especificado',
    'La confirmación debe mostrar cuando se elimina un dato opcional aplicable.');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro) VALUES (4,1,2,'gratuito')");
try {
    gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones);
    throw new RuntimeException('No se informó la configuración duplicada.');
} catch (DomainException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'Booking') && str_contains($e->getMessage(), 'varias configuraciones'),
        'La configuración duplicada debe requerir intervención administrativa.');
}
echo "Pruebas de plataformas pendientes: correctas.\n";
