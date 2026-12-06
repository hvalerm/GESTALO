<?php
require_once __DIR__ . '/consultas.php';

function gestaloListarPlataformas(PDO $pdo, int $idEmpresa, bool $bloquear = false): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $bloqueo = $bloquear ? ' FOR UPDATE' : '';
    $catalogoStmt = $pdo->query($bloquear
        ? 'CALL sp_gestalo_bloquear_plataformas()'
        : 'SELECT idPlataforma, nombrePlataforma FROM vw_gestalo_plataformas ORDER BY idPlataforma');
    $catalogo = $catalogoStmt->fetchAll(PDO::FETCH_ASSOC);
    $catalogoStmt->closeCursor();
    $stmt = $pdo->prepare('SELECT idPlataforma, habilitado FROM vw_gestalo_empresas_plataformas WHERE idEmpresa = ? ORDER BY idPlataforma' . $bloqueo);
    $stmt->execute([$idEmpresa]);
    $estados = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $estados[(int) $fila['idPlataforma']] = (int) $fila['habilitado'];
    }
    foreach ($catalogo as &$plataforma) {
        $id = (int) $plataforma['idPlataforma'];
        $plataforma['idPlataforma'] = $id;
        $plataforma['registrada'] = array_key_exists($id, $estados);
        $plataforma['habilitado'] = $estados[$id] ?? 0;
    }
    unset($plataforma);
    return $catalogo;
}

function gestaloValidarPlataformas($seleccion, array $catalogo): array
{
    if (!is_array($seleccion) || !array_is_list($seleccion)) {
        throw new InvalidArgumentException('La selección de plataformas no es válida.');
    }
    $disponibles = array_column($catalogo, 'idPlataforma');
    $ids = [];
    foreach ($seleccion as $valor) {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($valor) || $id === false || !in_array($id, $disponibles, true) || in_array($id, $ids, true)) {
            throw new InvalidArgumentException('La selección contiene una plataforma no válida.');
        }
        $ids[] = $id;
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function gestaloGuardarPlataformas(PDO $pdo, int $idEmpresa, array $seleccion, array $confirmadas): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloListarPlataformas($pdo, $idEmpresa, true);
        if ($actuales !== $confirmadas) {
            throw new DomainException('Las plataformas cambiaron desde la confirmación. Revisa y solicita nuevamente el guardado.');
        }
        $ids = gestaloValidarPlataformas($seleccion, $actuales);
        $insertar = $pdo->prepare('INSERT INTO vw_gestalo_empresas_plataformas (idEmpresa, idPlataforma, habilitado) VALUES (?, ?, 1)');
        $actualizar = $pdo->prepare('UPDATE vw_gestalo_empresas_plataformas SET habilitado = ? WHERE idEmpresa = ? AND idPlataforma = ?');
        foreach ($actuales as $plataforma) {
            $elegida = in_array($plataforma['idPlataforma'], $ids, true) ? 1 : 0;
            if (!$plataforma['registrada'] && $elegida) {
                $insertar->execute([$idEmpresa, $plataforma['idPlataforma']]);
            } elseif ($plataforma['registrada'] && $plataforma['habilitado'] !== $elegida) {
                $actualizar->execute([$elegida, $idEmpresa, $plataforma['idPlataforma']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
