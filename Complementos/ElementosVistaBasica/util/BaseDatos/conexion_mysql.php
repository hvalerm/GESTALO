<?php
function conexionVistaPrevia(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('CREATE TABLE modulos (idModulo INTEGER PRIMARY KEY, nombreModulo TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE empresas_modulos (idEmpresa INTEGER, idModulo INTEGER, habilitado INTEGER, licenciaExpira TEXT)');
    $pdo->exec('CREATE TABLE empresas (idEmpresa INTEGER PRIMARY KEY)');
    $pdo->exec('INSERT INTO empresas VALUES (1)');
    $pdo->exec('CREATE TABLE inmuebles (idInmueble INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER, nombreInmueble TEXT, direccionInmueble TEXT, zonaHoraria TEXT, habilitado INTEGER DEFAULT 1, eliminado INTEGER DEFAULT 0, esAlojamiento INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec("CREATE TABLE alojamientos (idAlojamiento INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, disponible INTEGER, habilitado INTEGER, eliminado INTEGER DEFAULT 0, descripcion TEXT NOT NULL DEFAULT '', tipoMoneda TEXT NOT NULL DEFAULT 'PEN', precio TEXT NOT NULL DEFAULT '0.00')");
    $pdo->exec('CREATE TABLE estancias (idEstancia INTEGER, idEmpresa INTEGER, idAlojamiento INTEGER, estado TEXT, checkIn TEXT, checkOut TEXT)');
    $pdo->exec('CREATE VIEW vw_gestalo_estancias AS SELECT idEstancia, idEmpresa, idAlojamiento, estado, checkIn, checkOut FROM estancias');
    $pdo->exec("INSERT INTO modulos VALUES (1, 'GESTALO')");
    $pdo->exec("INSERT INTO empresas_modulos VALUES (1, 1, 1, '9999-12-31')");
    $pdo->exec("INSERT INTO inmuebles (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado) VALUES
        (1, 1, 'Casa de ejemplo', 'Calle de prueba 1', 'America/Lima', 1, 0),
        (2, 1, 'Edificio de ejemplo', 'Calle de prueba 2', 'America/Lima', 1, 0)");
    $pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES
        (1, 1, 1, 'Habitación 1', 1, 1, 0),
        (2, 1, 1, 'Habitación 2', 0, 1, 0),
        (3, 1, 2, 'Habitación 3', 1, 1, 0)");
    $inmueble = $_SESSION['gestalo_inmueble_preview'] ?? null;
    if (is_array($inmueble) && (int) ($inmueble['esAlojamiento'] ?? 0) === 1
        && (int) $inmueble['idEmpresa'] === 1 && (int) $inmueble['eliminado'] === 0) {
        $alojamiento = $_SESSION['gestalo_inmueble_preview_alojamiento'] ?? null;
        if (!is_array($alojamiento) || (int) $alojamiento['idInmueble'] !== (int) $inmueble['idInmueble']) {
            throw new RuntimeException('La unidad de vista previa no tiene sus datos de alojamiento.');
        }
        if (!isset($alojamiento['tipoMoneda'], $alojamiento['precio'])) {
            throw new RuntimeException('La unidad de vista previa anterior no contiene moneda y precio. Reinicia la sesion de vista previa.');
        }
        $stmt = $pdo->prepare('INSERT INTO inmuebles
            (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, esAlojamiento, eliminado)
            VALUES (?, ?, ?, ?, ?, ?, 1, 0)');
        $stmt->execute([$inmueble['idInmueble'], 1, $inmueble['nombreInmueble'], $inmueble['direccionInmueble'],
            $inmueble['zonaHoraria'], $inmueble['habilitado']]);
        $stmt = $pdo->prepare('INSERT INTO alojamientos
            (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, descripcion, disponible, habilitado, tipoMoneda, precio, eliminado)
            VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, 0)');
        $stmt->execute([$alojamiento['idAlojamiento'], $inmueble['idInmueble'], $alojamiento['nombreAlojamiento'],
            $alojamiento['descripcion'], $alojamiento['disponible'], $alojamiento['habilitado'], $alojamiento['tipoMoneda'], $alojamiento['precio']]);
    }
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Lima'));
    $utc = new DateTimeZone('UTC');
    $reserva = $pdo->prepare("INSERT INTO estancias VALUES (1, 1, 1, 'reservada', ?, ?)");
    $reserva->execute([
        $hoy->modify('+3 days')->setTimezone($utc)->format('Y-m-d H:i:s'),
        $hoy->modify('+6 days')->setTimezone($utc)->format('Y-m-d H:i:s'),
    ]);
    $estancia = $pdo->prepare("INSERT INTO estancias VALUES (2, 1, 2, 'en curso', ?, ?)");
    $estancia->execute([
        $hoy->modify('-1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        $hoy->modify('+2 days')->setTimezone($utc)->format('Y-m-d H:i:s'),
    ]);
    return $pdo;
}

function crearConexionPDO(string $nombre, string $zonaHoraria): PDO
{
    if ($nombre !== 'vista_previa' || $zonaHoraria !== '+00:00') {
        throw new RuntimeException('Configuracion no valida para la vista previa.');
    }
    return conexionVistaPrevia();
}
