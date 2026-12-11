<?php
require_once __DIR__ . '/consultas.php';

function gestaloPrepararEliminacionInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || !in_array($modo, ['solo', 'todos', 'trasladar'], true)
        || ($modo !== 'trasladar' && $idDestino !== null)) {
        throw new InvalidArgumentException('La opción de eliminación no es válida.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $destino = null;
    if ($modo === 'trasladar') {
        if ((int) $inmueble['esAlojamiento'] === 1) {
            throw new DomainException('Este inmueble se alquila completo: debe eliminarse junto con su alojamiento, sin trasladarlo.');
        }
        if ($idDestino === null || $idDestino < 1 || $idDestino === $idInmueble) {
            throw new InvalidArgumentException('Selecciona otro inmueble para trasladar los alojamientos.');
        }
        $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino, $bloquear);
        if ($destino === null || (int) $destino['eliminado'] !== 0) {
            throw new DomainException('El inmueble destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        if ((int) $destino['esAlojamiento'] === 1) {
            throw new DomainException('El inmueble destino se alquila completo y no admite otros alojamientos.');
        }
    }
    $stmt = $pdo->prepare(
        'SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado
         FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 ORDER BY idAlojamiento'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $alojamientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($modo === 'solo' && $alojamientos) {
        throw new DomainException('El inmueble tiene alojamientos. Elige trasladarlos o eliminarlos junto con él.');
    }
    return ['inmueble' => $inmueble, 'alojamientos' => $alojamientos, 'destino' => $destino];
}

function gestaloPrepararEliminacionAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, $bloquear);
    if ($alojamiento === null || (int) $alojamiento['eliminado'] !== 0
        || (int) $alojamiento['idInmueble'] !== $idInmueble) {
        throw new DomainException('El alojamiento no existe, fue eliminado o no está asignado a este inmueble.');
    }
    if ((int) $inmueble['esAlojamiento'] === 1) {
        throw new DomainException('Este alojamiento representa el inmueble completo y no puede eliminarse por separado. Elimina la unidad desde el inmueble.');
    }
    return ['inmueble' => $inmueble, 'alojamiento' => $alojamiento];
}

function gestaloBloquearEmpresaParaEliminar(PDO $pdo, int $idEmpresa): void
{
    gestaloBloquearEmpresa($pdo, $idEmpresa);
}

function gestaloTareasPendientesPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    $sql = "SELECT idTarea, idEstancia, fechaYHora, descripcion, estado
            FROM vw_gestalo_personal_tarea
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')
            ORDER BY idTarea";
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tareas as &$tarea) {
        $tarea['idTarea'] = (string) $tarea['idTarea'];
        $tarea['idEstancia'] = (string) $tarea['idEstancia'];
    }
    return $tareas;
}

function gestaloPrepararEliminacionPersonal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, bool $bloquear = false
): array {
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $tareas = gestaloTareasPendientesPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    $idsTareas = array_map(static fn(array $tarea): string => $tarea['idTarea'], $tareas);
    $idsEnviados = array_map('strval', array_keys($asignaciones));
    sort($idsTareas, SORT_NUMERIC);
    sort($idsEnviados, SORT_NUMERIC);
    if ($idsTareas !== $idsEnviados) {
        throw new DomainException('Las tareas cambiaron o la selección está incompleta. Solicita nuevamente la eliminación.');
    }
    $destinos = [];
    $normalizadas = [];
    foreach ($tareas as $tarea) {
        $idTarea = $tarea['idTarea'];
        $valor = $asignaciones[$idTarea];
        if (!is_string($valor)) {
            throw new InvalidArgumentException('La asignación de tareas no es válida.');
        }
        if ($valor === '') {
            $normalizadas[$idTarea] = '';
            continue;
        }
        $idDestino = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idDestino === false || $idDestino === $idPersonal) {
            throw new InvalidArgumentException('Selecciona otro personal o Sin asignar.');
        }
        $normalizadas[$idTarea] = (string) $idDestino;
        $destinos[(string) $idDestino] = null;
    }
    ksort($destinos, SORT_NUMERIC);
    foreach ($destinos as $idDestino => $_) {
        $destino = gestaloBuscarPersonal($pdo, $idEmpresa, (int) $idDestino, $bloquear);
        if ($destino === null) {
            throw new DomainException('Un destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        $destinos[$idDestino] = $destino;
    }
    return ['personal' => $personal, 'tareas' => $tareas, 'destinos' => $destinos, 'asignaciones' => $normalizadas];
}

function gestaloEliminarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionPersonal($pdo, $idEmpresa, $idPersonal, $asignaciones, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos o las tareas cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $habilitar = $pdo->prepare('UPDATE vw_gestalo_personal SET habilitado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND habilitado = 0');
        foreach ($actuales['destinos'] as $idDestino => $destino) {
            if ($destino['habilitado'] === '0') {
                $habilitar->execute([$idEmpresa, (int) $idDestino]);
                if ($habilitar->rowCount() !== 1) {
                    throw new DomainException('No se pudo habilitar el personal de destino.');
                }
            }
        }
        $reasignar = $pdo->prepare("UPDATE vw_gestalo_personal_tarea SET idPersonal = ?
            WHERE idEmpresa = ? AND idTarea = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')");
        foreach ($actuales['asignaciones'] as $idTarea => $destino) {
            $reasignar->execute([$destino === '' ? null : (int) $destino, $idEmpresa, (int) $idTarea, $idPersonal]);
            if ($reasignar->rowCount() !== 1) {
                throw new DomainException('No se pudo reasignar una tarea. Solicita nuevamente la eliminación.');
            }
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal SET eliminado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idPersonal]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el personal seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloEliminarInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, $modo, $idDestino, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        if ($modo === 'trasladar') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET idInmueble = ? WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idDestino, $idEmpresa, $idInmueble]);
        } elseif ($modo === 'todos') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idEmpresa, $idInmueble]);
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_inmuebles SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el inmueble seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloEliminarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_alojamientos SET eliminado = 1
             WHERE idEmpresa = ? AND idInmueble = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idEmpresa, $idInmueble, $idAlojamiento]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el alojamiento seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
