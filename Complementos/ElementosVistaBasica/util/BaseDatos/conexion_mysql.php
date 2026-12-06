<?php
function crearBaseTemporalVistaPrevia(): PDO
{
    $puerto = filter_var(getenv('GESTALO_PREVIEW_DB_PORT'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $usuario = getenv('GESTALO_PREVIEW_DB_USER');
    $password = getenv('GESTALO_PREVIEW_DB_PASS');
    if ($puerto === false || $usuario === false || $usuario === '' || $password === false || $password === '') {
        throw new RuntimeException('Configura GESTALO_PREVIEW_DB_PORT, GESTALO_PREVIEW_DB_USER y GESTALO_PREVIEW_DB_PASS para MySQL de prueba.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=' . $puerto . ';charset=utf8mb4', $usuario, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $base = 'gestalo_preview_' . bin2hex(random_bytes(12));
    $pdo->exec('CREATE DATABASE `' . $base . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    register_shutdown_function(static function () use ($pdo, $base): void {
        try {
            $pdo->exec('DROP DATABASE `' . $base . '`');
        } catch (PDOException $e) {
            error_log('GESTALO: no se pudo retirar la base temporal ' . $base . ': ' . $e->getMessage());
        }
    });
    $pdo->exec('USE `' . $base . '`');
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec('CREATE TABLE modulos (idModulo INT PRIMARY KEY, nombreModulo VARCHAR(100) NOT NULL)');
    $pdo->exec('CREATE TABLE empresas_modulos (idEmpresa INT, idModulo INT, habilitado BOOLEAN, licenciaExpira DATE)');
    $pdo->exec('CREATE TABLE empresas (idEmpresa INT PRIMARY KEY)');
    $pdo->exec("CREATE TABLE inmuebles (idInmueble INT PRIMARY KEY AUTO_INCREMENT, idEmpresa INT NOT NULL, nombreInmueble VARCHAR(100) NOT NULL, direccionInmueble VARCHAR(255) NOT NULL DEFAULT '', zonaHoraria VARCHAR(64) NOT NULL, habilitado BOOLEAN DEFAULT 1, eliminado BOOLEAN DEFAULT 0, esAlojamiento BOOLEAN NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL)");
    $pdo->exec("CREATE TABLE alojamientos (idAlojamiento INT PRIMARY KEY AUTO_INCREMENT, idEmpresa INT NOT NULL, idInmueble INT NOT NULL, nombreAlojamiento VARCHAR(100) NOT NULL, disponible BOOLEAN, habilitado BOOLEAN, eliminado BOOLEAN DEFAULT 0, descripcion VARCHAR(2500) NOT NULL DEFAULT '', tipoMoneda CHAR(3) NOT NULL DEFAULT 'PEN', precio DECIMAL(13,2) NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL)");
    $pdo->exec("CREATE TABLE estancias (idEstancia INT PRIMARY KEY, idEmpresa INT, idAlojamiento INT, idHuespedTitular INT, previstoCheckIn DATETIME, previstoCheckOut DATETIME, checkIn DATETIME, checkOut DATETIME, estado VARCHAR(20))");
    $pdo->exec('CREATE VIEW vw_gestalo_empresas AS SELECT idEmpresa FROM empresas');
    $pdo->exec('CREATE VIEW vw_gestalo_modulos AS SELECT em.idEmpresa, em.habilitado, em.licenciaExpira, m.nombreModulo FROM empresas_modulos em INNER JOIN modulos m ON m.idModulo = em.idModulo');
    $pdo->exec('CREATE VIEW vw_gestalo_inmuebles AS SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, esAlojamiento, eliminado, fechaEliminacion FROM inmuebles');
    $pdo->exec('CREATE VIEW vw_gestalo_alojamientos AS SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda, precio, disponible, habilitado, descripcion, eliminado, fechaEliminacion FROM alojamientos');
    $pdo->exec('CREATE VIEW vw_gestalo_estancias AS SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut, checkIn, checkOut, estado FROM estancias');
    $pdo->exec('CREATE PROCEDURE sp_gestalo_bloquear_empresa(IN p_idEmpresa INT) SELECT idEmpresa FROM empresas WHERE idEmpresa = p_idEmpresa FOR UPDATE');
    return $pdo;
}

function conexionVistaPrevia(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $pdo = crearBaseTemporalVistaPrevia();
    $pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1)');
    $pdo->exec("INSERT INTO modulos VALUES (1, 'GESTALO')");
    $pdo->exec("INSERT INTO empresas_modulos VALUES (1, 1, 1, '9999-12-31')");
    $pdo->exec("INSERT INTO vw_gestalo_inmuebles (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado) VALUES
        (1, 1, 'Casa de ejemplo', 'Calle de prueba 1', 'America/Lima', 1, 0),
        (2, 1, 'Edificio de ejemplo', 'Calle de prueba 2', 'America/Lima', 1, 0)");
    $pdo->exec("INSERT INTO vw_gestalo_alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES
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
        $stmt = $pdo->prepare('INSERT INTO vw_gestalo_inmuebles
            (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, esAlojamiento, eliminado)
            VALUES (?, ?, ?, ?, ?, ?, 1, 0)');
        $stmt->execute([$inmueble['idInmueble'], 1, $inmueble['nombreInmueble'], $inmueble['direccionInmueble'],
            $inmueble['zonaHoraria'], $inmueble['habilitado']]);
        $stmt = $pdo->prepare('INSERT INTO vw_gestalo_alojamientos
            (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, descripcion, disponible, habilitado, tipoMoneda, precio, eliminado)
            VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, 0)');
        $stmt->execute([$alojamiento['idAlojamiento'], $inmueble['idInmueble'], $alojamiento['nombreAlojamiento'],
            $alojamiento['descripcion'], $alojamiento['disponible'], $alojamiento['habilitado'], $alojamiento['tipoMoneda'], $alojamiento['precio']]);
    }
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Lima'));
    $utc = new DateTimeZone('UTC');
    $reserva = $pdo->prepare("INSERT INTO vw_gestalo_estancias VALUES (1, 1, 1, 'reservada', ?, ?)");
    $reserva->execute([
        $hoy->modify('+3 days')->setTimezone($utc)->format('Y-m-d H:i:s'),
        $hoy->modify('+6 days')->setTimezone($utc)->format('Y-m-d H:i:s'),
    ]);
    $estancia = $pdo->prepare("INSERT INTO vw_gestalo_estancias VALUES (2, 1, 2, 'en curso', ?, ?)");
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
