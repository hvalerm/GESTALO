<?php

const GESTALO_ICONO_INMUEBLE = 'M2 11 12 3l10 8-1.3 1.6L20 12v9h-6v-6h-4v6H4v-9l-.7.6z';

function gestaloModuloHabilitado(PDO $pdo, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT m.nombreModulo
         FROM empresas_modulos em
         INNER JOIN modulos m ON m.idModulo = em.idModulo
         WHERE em.idEmpresa = ? AND em.habilitado = 1 AND DATE(em.licenciaExpira) >= CURRENT_DATE'
    );
    $stmt->execute([$idEmpresa]);
    return in_array('GESTALO', $stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

function gestaloValidarDatosInmueble(int $idEmpresa, string $nombre, string $direccion, string $zonaHoraria): array
{
    $nombre = trim($nombre);
    $direccion = trim($direccion);
    if ($idEmpresa < 1
        || $nombre === ''
        || mb_strlen($nombre, 'UTF-8') > 100
        || $direccion === ''
        || mb_strlen($direccion, 'UTF-8') > 255) {
        throw new InvalidArgumentException('Completa un nombre y una dirección válidos.');
    }
    if (!in_array($zonaHoraria, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new InvalidArgumentException('Selecciona una zona horaria válida.');
    }
    return [$nombre, $direccion, $zonaHoraria];
}

function gestaloComprobarNombreInmueble(PDO $pdo, int $idEmpresa, string $nombre, ?int $idExcluir = null): void
{
    // Para escribir, el llamador bloquea primero la empresa dentro de su transaccion.
    $bloqueo = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $sql = 'SELECT 1 FROM inmuebles WHERE idEmpresa = ? AND nombreInmueble = ?';
    $parametros = [$idEmpresa, $nombre];
    if ($idExcluir !== null) {
        $sql .= ' AND idInmueble <> ?';
        $parametros[] = $idExcluir;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1' . $bloqueo);
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ese nombre de inmueble ya está en uso. Ingresa otro.');
    }
}

function gestaloCrearInmueble(
    PDO $pdo,
    int $idEmpresa,
    string $nombre,
    string $direccion,
    string $zonaHoraria,
    bool $habilitado = true
): int
{
    [$nombre, $direccion, $zonaHoraria] = gestaloValidarDatosInmueble($idEmpresa, $nombre, $direccion, $zonaHoraria);
    $pdo->beginTransaction();
    try {
        $bloqueoEmpresa = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare('SELECT idEmpresa FROM empresas WHERE idEmpresa = ?' . $bloqueoEmpresa);
        $stmt->execute([$idEmpresa]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
        }

        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre);

        $stmt = $pdo->prepare(
            'INSERT INTO inmuebles (idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$idEmpresa, $nombre, $direccion, $zonaHoraria, $habilitado ? 1 : 0]);
        $idInmueble = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $idInmueble;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $nombre, string $direccion, string $zonaHoraria
): void {
    [$nombre, $direccion, $zonaHoraria] = gestaloValidarDatosInmueble($idEmpresa, $nombre, $direccion, $zonaHoraria);
    if ($idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }
    $pdo->beginTransaction();
    try {
        $bloqueo = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare('SELECT idEmpresa FROM empresas WHERE idEmpresa = ?' . $bloqueo);
        $stmt->execute([$idEmpresa]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
        }
        $stmt = $pdo->prepare(
            'SELECT idInmueble FROM inmuebles WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0' . $bloqueo
        );
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
        }
        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre, $idInmueble);
        $stmt = $pdo->prepare(
            'UPDATE inmuebles SET nombreInmueble = ?, direccionInmueble = ?, zonaHoraria = ?
             WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
        );
        $stmt->execute([$nombre, $direccion, $zonaHoraria, $idEmpresa, $idInmueble]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarInmuebles(PDO $pdo, int $idEmpresa, string $nombre = '', string $direccion = '', string $zonaHoraria = ''): array
{
    if ($idEmpresa < 1
        || mb_strlen($nombre, 'UTF-8') > 100
        || mb_strlen($direccion, 'UTF-8') > 255
        || mb_strlen($zonaHoraria, 'UTF-8') > 64) {
        throw new InvalidArgumentException('Los filtros de inmuebles no son válidos.');
    }

    $sql = 'SELECT idInmueble, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado
            FROM inmuebles
            WHERE idEmpresa = ? AND eliminado = 0';
    $parametros = [$idEmpresa];
    foreach ([
        'nombreInmueble' => trim($nombre),
        'direccionInmueble' => trim($direccion),
        'zonaHoraria' => trim($zonaHoraria),
    ] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $sql .= ' ORDER BY nombreInmueble, idInmueble';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado
         FROM inmuebles WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    return $inmueble === false ? null : $inmueble;
}

function gestaloCambiarHabilitadoInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }

    $stmt = $pdo->prepare(
        'UPDATE inmuebles SET habilitado = ?
         WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $estado = $habilitado ? 1 : 0;
    $stmt->execute([$estado, $idEmpresa, $idInmueble, $estado]);
    if ($stmt->rowCount() === 0) {
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
        if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
            throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarInmueblesNoEliminados(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }

    $stmt = $pdo->prepare(
        'SELECT idInmueble, nombreInmueble, habilitado
         FROM inmuebles
         WHERE idEmpresa = ? AND eliminado = 0
         ORDER BY nombreInmueble, idInmueble'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloValidarDatosAlojamiento(int $idEmpresa, int $idInmueble, string $nombre): string
{
    $nombre = trim($nombre);
    if ($idEmpresa < 1 || $idInmueble < 1 || $nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Completa un nombre y un inmueble válidos.');
    }
    return $nombre;
}

function gestaloCrearAlojamiento(
    PDO $pdo,
    int $idEmpresa,
    int $idInmueble,
    string $nombre,
    bool $disponible,
    bool $habilitado
): int {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    $pdo->beginTransaction();
    try {
        $bloqueo = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare('SELECT idEmpresa FROM empresas WHERE idEmpresa = ?' . $bloqueo);
        $stmt->execute([$idEmpresa]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
        }

        $stmt = $pdo->prepare(
            'SELECT idInmueble FROM inmuebles
             WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0' . $bloqueo
        );
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El inmueble no existe o no pertenece a esta empresa.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO alojamientos (idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa,
            $idInmueble,
            $nombre,
            $disponible ? 1 : 0,
            $habilitado ? 1 : 0,
        ]);
        $idAlojamiento = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $idAlojamiento;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloBuscarDatosAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.idEmpresa, a.idInmueble, a.nombreAlojamiento,
                a.disponible, a.habilitado, a.eliminado, i.nombreInmueble
         FROM alojamientos a
         INNER JOIN inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ? AND a.eliminado = 0 AND i.eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloActualizarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, int $idInmueble, string $nombre, bool $disponible, bool $habilitado
): void {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    if ($idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $pdo->beginTransaction();
    try {
        $bloqueo = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare('SELECT idEmpresa FROM empresas WHERE idEmpresa = ?' . $bloqueo);
        $stmt->execute([$idEmpresa]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
        }
        $stmt = $pdo->prepare(
            'SELECT idInmueble FROM inmuebles WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0' . $bloqueo
        );
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
        }
        $stmt = $pdo->prepare(
            'SELECT idAlojamiento FROM alojamientos WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0' . $bloqueo
        );
        $stmt->execute([$idEmpresa, $idAlojamiento]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
        $stmt = $pdo->prepare(
            'UPDATE alojamientos SET idInmueble = ?, nombreAlojamiento = ?, disponible = ?, habilitado = ?
             WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idInmueble, $nombre, $disponible ? 1 : 0, $habilitado ? 1 : 0, $idEmpresa, $idAlojamiento]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarEstadosAlojamientos(
    PDO $pdo, int $idEmpresa, string $nombre = '', string $inmueble = '', ?int $idInmueble = null
): array
{
    if ($idEmpresa < 1 || mb_strlen($nombre, 'UTF-8') > 100 || mb_strlen($inmueble, 'UTF-8') > 100
        || ($idInmueble !== null && $idInmueble < 1)) {
        throw new InvalidArgumentException('Los filtros de alojamientos no son válidos.');
    }

    $sql = 'SELECT a.idAlojamiento, a.idInmueble, a.nombreAlojamiento, a.disponible, a.habilitado, a.eliminado,
                   i.nombreInmueble
            FROM alojamientos a
            INNER JOIN inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
            WHERE a.idEmpresa = ? AND a.eliminado = 0 AND i.eliminado = 0';
    $parametros = [$idEmpresa];
    if ($idInmueble !== null) {
        $sql .= ' AND a.idInmueble = ?';
        $parametros[] = $idInmueble;
    }
    foreach (['a.nombreAlojamiento' => trim($nombre), 'i.nombreInmueble' => trim($inmueble)] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloCambiarHabilitadoAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $estado = $habilitado ? 1 : 0;
    $stmt = $pdo->prepare(
        'UPDATE alojamientos SET habilitado = ?
         WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $stmt->execute([$estado, $idEmpresa, $idAlojamiento, $estado]);
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM alojamientos WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idAlojamiento]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarAlojamientos(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT i.idInmueble, i.nombreInmueble, a.idAlojamiento,
                a.nombreAlojamiento, a.disponible
         FROM inmuebles i
         INNER JOIN alojamientos a
             ON a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
         WHERE i.idEmpresa = ? AND i.habilitado = 1 AND i.eliminado = 0
             AND a.habilitado = 1 AND a.eliminado = 0
         ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListasMenu(array $alojamientos, ?int $idEmpresa = null): array
{
    $grupos = ['disponibles' => [], 'ocupados' => []];
    foreach ($alojamientos as $alojamiento) {
        $disponible = (string) $alojamiento['disponible'];
        if ($disponible !== '0' && $disponible !== '1') {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no valida.');
        }
        $tipo = $disponible === '1' ? 'disponibles' : 'ocupados';
        $idInmueble = (int) $alojamiento['idInmueble'];
        $idAlojamiento = (int) $alojamiento['idAlojamiento'];
        if (!isset($grupos[$tipo][$idInmueble])) {
            $grupos[$tipo][$idInmueble] = [
                $alojamiento['nombreInmueble'], [], null, 'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
            ];
        }
        $grupos[$tipo][$idInmueble][1][] = [
            $alojamiento['nombreAlojamiento'],
            null,
            '../Modulos/GESTALO/Nucleo/calendario.php?id=' . $idAlojamiento
                . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
            'alojamiento-' . $idAlojamiento,
        ];
    }

    return [
        'disponibles' => array_values($grupos['disponibles']),
        'ocupados' => array_values($grupos['ocupados']),
    ];
}

function gestaloBuscarAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.nombreAlojamiento, a.disponible,
                i.nombreInmueble, i.zonaHoraria
         FROM alojamientos a
         INNER JOIN inmuebles i
             ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ?
             AND a.habilitado = 1 AND a.eliminado = 0
             AND i.habilitado = 1 AND i.eliminado = 0'
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloReservasCalendario(PDO $pdo, int $idEmpresa, int $idAlojamiento, DateTimeZone $zona): array
{
    $stmt = $pdo->prepare(
        "SELECT entradaPrevista, salidaPrevista
         FROM estancias
         WHERE idEmpresa = ? AND idAlojamiento = ? AND estado IN ('reservada', 'en curso')
         ORDER BY entradaPrevista, idEstancia"
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $utc = new DateTimeZone('UTC');
    $reservas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $estancia) {
        $entrada = $estancia['entradaPrevista'];
        $salida = $estancia['salidaPrevista'];
        if (!is_string($entrada) || !is_string($salida)) {
            throw new UnexpectedValueException('Una estancia activa no tiene fechas previstas.');
        }
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $entrada, $utc);
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $salida, $utc);
        if ($inicio === false || $fin === false
            || $inicio->format('Y-m-d H:i:s') !== $entrada
            || $fin->format('Y-m-d H:i:s') !== $salida
            || $fin <= $inicio) {
            throw new UnexpectedValueException('Una estancia activa tiene fechas invalidas.');
        }
        $diaInicio = $inicio->setTimezone($zona)->format('Y-m-d');
        $diaFin = $fin->setTimezone($zona)->format('Y-m-d');
        if ($diaFin <= $diaInicio) {
            throw new UnexpectedValueException('Una estancia activa no ocupa al menos una noche.');
        }
        $reservas[] = ['inicio' => $diaInicio, 'fin' => $diaFin];
    }
    return $reservas;
}
