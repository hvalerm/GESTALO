<?php
function crearBaseTemporalPrueba(): PDO
{
    $puerto = filter_var(getenv('GESTALO_TEST_DB_PORT'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $usuario = getenv('GESTALO_TEST_DB_USER');
    $password = getenv('GESTALO_TEST_DB_PASS');
    if ($puerto === false || $usuario === false || $usuario === '' || $password === false || $password === '') {
        throw new RuntimeException('Configura GESTALO_TEST_DB_PORT, GESTALO_TEST_DB_USER y GESTALO_TEST_DB_PASS para MySQL de prueba.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=' . $puerto . ';charset=utf8mb4', $usuario, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $base = 'gestalo_test_fixture_' . bin2hex(random_bytes(12));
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
    $pdo->exec('CREATE TABLE estancias (idEstancia INT, idEmpresa INT, idAlojamiento INT, estado VARCHAR(20), checkIn DATETIME, checkOut DATETIME)');
    $pdo->exec('CREATE TABLE plataformas (idPlataforma INT PRIMARY KEY AUTO_INCREMENT, nombrePlataforma VARCHAR(50) NOT NULL)');
    $pdo->exec('CREATE TABLE empresas_plataformas (idEmpresa INT NOT NULL, idPlataforma INT NOT NULL, habilitado BOOLEAN NOT NULL DEFAULT 1, PRIMARY KEY (idEmpresa, idPlataforma), FOREIGN KEY (idEmpresa) REFERENCES empresas (idEmpresa), FOREIGN KEY (idPlataforma) REFERENCES plataformas (idPlataforma))');
    $pdo->exec('CREATE VIEW vw_gestalo_empresas AS SELECT idEmpresa FROM empresas');
    $pdo->exec('CREATE VIEW vw_gestalo_modulos AS SELECT em.idEmpresa, em.habilitado, em.licenciaExpira, m.nombreModulo FROM empresas_modulos em INNER JOIN modulos m ON m.idModulo = em.idModulo');
    $pdo->exec('CREATE VIEW vw_gestalo_inmuebles AS SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, esAlojamiento, eliminado, fechaEliminacion FROM inmuebles');
    $pdo->exec('CREATE VIEW vw_gestalo_alojamientos AS SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda, precio, disponible, habilitado, descripcion, eliminado, fechaEliminacion FROM alojamientos');
    $pdo->exec('CREATE VIEW vw_gestalo_estancias AS SELECT idEstancia, idEmpresa, idAlojamiento, estado, checkIn, checkOut FROM estancias');
    $pdo->exec('CREATE VIEW vw_gestalo_plataformas AS SELECT idPlataforma, nombrePlataforma FROM plataformas');
    $pdo->exec('CREATE VIEW vw_gestalo_empresas_plataformas AS SELECT idEmpresa, idPlataforma, habilitado FROM empresas_plataformas');
    $pdo->exec('CREATE PROCEDURE sp_gestalo_bloquear_plataformas() SELECT idPlataforma, nombrePlataforma FROM plataformas ORDER BY idPlataforma FOR UPDATE');
    $pdo->exec('CREATE PROCEDURE sp_gestalo_bloquear_empresa(IN p_idEmpresa INT) SELECT idEmpresa FROM empresas WHERE idEmpresa = p_idEmpresa FOR UPDATE');
    return $pdo;
}

function instantaneaPrueba(PDO $pdo): array
{
    return [
        $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
    ];
}
