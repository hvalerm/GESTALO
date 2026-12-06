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
         FROM alojamientos WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 ORDER BY idAlojamiento'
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
    $stmt = $pdo->prepare('SELECT idEmpresa FROM empresas WHERE idEmpresa = ?'
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
    $stmt->execute([$idEmpresa]);
    if ($stmt->fetchColumn() === false) {
        throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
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
                'UPDATE alojamientos SET idInmueble = ? WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idDestino, $idEmpresa, $idInmueble]);
        } elseif ($modo === 'todos') {
            $stmt = $pdo->prepare(
                'UPDATE alojamientos SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idEmpresa, $idInmueble]);
        }
        $stmt = $pdo->prepare('UPDATE inmuebles SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0');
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
            'UPDATE alojamientos SET eliminado = 1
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
