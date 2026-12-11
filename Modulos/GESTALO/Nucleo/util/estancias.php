<?php

function gestaloMensajeErrorInterfazEstancias(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta de estancias. Contacta al administrador para revisar el registro de errores.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida no es válida o su DEFINER no tiene los permisos necesarios. Contacta al administrador.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para estancias. Contacta al administrador.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para esta operación.';
    }
    return 'No se pudieron cargar o guardar los datos de la estancia.';
}

function gestaloMensajeErrorConexionEstancias(RuntimeException $error): string
{
    $mensaje = $error->getMessage();
    if (in_array($mensaje, [
        'Falta configurar DB_NAME_GESTALO.',
        'Falta configurar DB_HOST.',
        'Falta configurar DB_PORT.',
        'Falta configurar DB_USER.',
        'Falta configurar DB_PASS.',
        'DB_PORT debe ser un puerto válido.',
    ], true)) {
        return $mensaje;
    }
    return 'No se pudieron cargar o guardar los datos de la estancia.';
}

function gestaloListarEstancias(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT e.idEstancia, e.idAlojamiento, e.idHuespedTitular, e.previstoCheckIn,
                e.previstoCheckOut, e.checkIn, e.checkOut, e.estado,
                COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                COALESCE(h.nombres, \'\') AS nombres,
                COALESCE(h.apellidos, \'\') AS apellidos
         FROM vw_gestalo_estancias e
         LEFT JOIN vw_gestalo_alojamientos a
           ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
         LEFT JOIN vw_gestalo_huespedes h
           ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
         WHERE e.idEmpresa = ?
         ORDER BY COALESCE(e.previstoCheckIn, e.checkIn) DESC, e.idEstancia DESC'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, bool $bloquear = false): ?array
{
    $sql = 'SELECT e.idEstancia, e.idEmpresa, e.idAlojamiento, e.idHuespedTitular,
                   e.previstoCheckIn, e.previstoCheckOut, e.checkIn, e.checkOut, e.estado,
                   COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                   COALESCE(h.nombres, \'\') AS nombres,
                   COALESCE(h.apellidos, \'\') AS apellidos
            FROM vw_gestalo_estancias e
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
            LEFT JOIN vw_gestalo_huespedes h
              ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
            WHERE e.idEmpresa = ? AND e.idEstancia = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila === false ? null : $fila;
}

function gestaloParsearFechaEstancia(?string $valor, string $campo): ?string
{
    if ($valor === null || trim($valor) === '') {
        return null;
    }
    $valor = trim($valor);
    $formatos = ['Y-m-d\TH:i', 'Y-m-d H:i:s'];
    $fecha = false;
    foreach ($formatos as $formato) {
        $candidata = DateTimeImmutable::createFromFormat($formato, $valor, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        if ($candidata !== false
            && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0))
            && $candidata->format($formato) === $valor) {
            $fecha = $candidata;
            break;
        }
    }
    if (!$fecha) {
        throw new InvalidArgumentException('La fecha de ' . $campo . ' no es válida.');
    }
    return $fecha->format('Y-m-d H:i:s');
}

function gestaloValidarRangoEstancia(?string $entrada, ?string $salida, string $prefijo): void
{
    if ($entrada !== null && $salida !== null && $salida <= $entrada) {
        throw new InvalidArgumentException('La salida ' . $prefijo . ' debe ser posterior a la entrada ' . $prefijo . '.');
    }
}

function gestaloFechaSqlEstancia(?string $valor): ?DateTimeImmutable
{
    if ($valor === null) {
        return null;
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor, new DateTimeZone('UTC'));
    $errores = DateTimeImmutable::getLastErrors();
    if ($fecha === false
        || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
        || $fecha->format('Y-m-d H:i:s') !== $valor) {
        return null;
    }
    return $fecha;
}

function gestaloReservaCancelable(array $estancia, ?DateTimeImmutable $ahora = null): bool
{
    if (($estancia['estado'] ?? null) !== 'reservada') {
        return false;
    }
    $entrada = gestaloFechaSqlEstancia(is_string($estancia['previstoCheckIn'] ?? null) ? $estancia['previstoCheckIn'] : null);
    $salida = gestaloFechaSqlEstancia(is_string($estancia['previstoCheckOut'] ?? null) ? $estancia['previstoCheckOut'] : null);
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    return $entrada !== null && $salida !== null && $salida > $entrada && $entrada > $ahora;
}

function gestaloEstanciaAnulable(array $estancia): bool
{
    return in_array($estancia['estado'] ?? null, ['en curso', 'finalizada'], true);
}

function gestaloModificarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, array $datos): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        if (in_array($actual['estado'], ['cancelada', 'anulada'], true)) {
            throw new DomainException('Una estancia cancelada o anulada no puede modificarse.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET previstoCheckIn = ?, previstoCheckOut = ?, checkIn = ?, checkOut = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([
            $datos['previstoCheckIn'], $datos['previstoCheckOut'],
            $datos['checkIn'], $datos['checkOut'], $idEmpresa, $idEstancia,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloConfirmarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        if ($actual['estado'] !== 'reservada'
            || $actual['previstoCheckIn'] === null || $actual['previstoCheckOut'] === null) {
            throw new DomainException('Solo se puede confirmar una reserva con ambos previstos completos.');
        }
        if ($actual['previstoCheckOut'] <= $actual['previstoCheckIn']) {
            throw new DomainException('El previsto check-out debe ser posterior al previsto check-in.');
        }
        $stmt = $pdo->prepare(
            'SELECT idEstancia
             FROM vw_gestalo_estancias
             WHERE idEmpresa = ? AND idAlojamiento = ? AND idEstancia <> ?
               AND estado IN (\'reservada\', \'en curso\')
               AND COALESCE(checkIn, previstoCheckIn) < ?
               AND COALESCE(checkOut, previstoCheckOut) > ?
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([
            $idEmpresa,
            (int) $actual['idAlojamiento'],
            $idEstancia,
            $actual['previstoCheckOut'],
            $actual['previstoCheckIn'],
        ]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('El rango previsto se solapa con otra reserva o estancia activa.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET checkIn = previstoCheckIn, checkOut = previstoCheckOut, estado = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute(['en curso', $idEmpresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarEstadoEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, string $estado): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        $permitido = $estado === 'cancelada'
            ? gestaloReservaCancelable($actual)
            : $estado === 'anulada'
                && gestaloEstanciaAnulable($actual);
        if (!$permitido) {
            throw new DomainException('La estancia no admite la acción solicitada en su estado actual.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias SET estado = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([$estado, $idEmpresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
