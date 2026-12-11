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
    $disponibles = [];
    foreach ($catalogo as $plataforma) {
        if (!gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
            $disponibles[] = $plataforma['idPlataforma'];
        }
    }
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

function gestaloCompletarSeleccionPlataformas(array $ids, array $catalogo): array
{
    foreach ($catalogo as $plataforma) {
        if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma']) && $plataforma['habilitado'] === 1) {
            $ids[] = $plataforma['idPlataforma'];
        }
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
            if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
                continue;
            }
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

function gestaloPlataformasRecienSeleccionadas(array $catalogo, array $seleccion): array
{
    $ids = gestaloValidarPlataformas($seleccion, $catalogo);
    $idsRecientes = [];
    foreach ($catalogo as $plataforma) {
        $idPlataforma = (int) $plataforma['idPlataforma'];
        if ((int) $plataforma['habilitado'] !== 1
            && in_array($idPlataforma, $ids, true)
            && !gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
            $idsRecientes[] = $idPlataforma;
        }
    }
    return $idsRecientes;
}

function gestaloPlataformasHabilitadas(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare('SELECT p.idPlataforma, p.nombrePlataforma
        FROM vw_gestalo_plataformas p
        INNER JOIN vw_gestalo_empresas_plataformas ep ON ep.idPlataforma = p.idPlataforma
        WHERE ep.idEmpresa = ? AND ep.habilitado = 1 ORDER BY p.nombrePlataforma, p.idPlataforma');
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloPlataformasConfiguracionPendiente(PDO $pdo, int $idEmpresa, array $plataformas): array
{
    $revisar = array_filter($plataformas, static fn(array $plataforma): bool =>
        !gestaloEsPlataformaDirecta($plataforma['nombrePlataforma']));
    if (!$revisar) {
        return [];
    }
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa o plataforma indicada no es válida.');
    }

    $stmt = $pdo->prepare('SELECT ep.idPlataforma, c.idConfiguracion, c.modalidadCobro, c.porcentaje,
        c.monto, c.moneda, c.frecuenciaCobro, c.metodoPagoCargo, c.referenciaPagoExterna,
        c.vigenteDesde, c.vigenteHasta, c.condiciones
        FROM vw_gestalo_empresas_plataformas ep
        INNER JOIN vw_gestalo_plataformas p ON p.idPlataforma = ep.idPlataforma
        LEFT JOIN vw_gestalo_empresas_plataformas_configuracion c
            ON c.idEmpresa = ep.idEmpresa AND c.idPlataforma = ep.idPlataforma
        WHERE ep.idEmpresa = ? AND ep.habilitado = 1');
    $stmt->execute([$idEmpresa]);
    $configuraciones = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $configuraciones[(int) $fila['idPlataforma']][] = $fila;
    }

    $pendientes = [];
    foreach ($revisar as $plataforma) {
        $id = (int) $plataforma['idPlataforma'];
        $filas = $configuraciones[$id] ?? [];
        if (!$filas) {
            throw new DomainException('Plataforma ' . $plataforma['nombrePlataforma'] . ': La plataforma no está habilitada para esta empresa.');
        }
        if (count($filas) > 1) {
            throw new DomainException('Plataforma ' . $plataforma['nombrePlataforma'] . ': Esta plataforma tiene varias configuraciones. Contacta al administrador antes de modificarla.');
        }
        $configuracion = $filas[0];
        if ($configuracion['idConfiguracion'] === null) {
            $pendientes[] = $id;
            continue;
        }
        foreach ($configuracion as $campo => $valor) {
            if ($valor === null) {
                $configuracion[$campo] = '';
            }
        }
        try {
            gestaloValidarConfiguracionPlataforma($configuracion);
        } catch (InvalidArgumentException $e) {
            $pendientes[] = $id;
        }
    }
    return $pendientes;
}

function gestaloEsPlataformaDirecta(string $nombre): bool
{
    return mb_strtolower(trim($nombre), 'UTF-8') === 'directo';
}

function gestaloExigirPlataformaConfigurable(array $plataforma): void
{
    if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
        throw new DomainException('La configuración de la plataforma Directo es de solo lectura.');
    }
}

function gestaloMetodosPagoCargo(): array
{
    return [
        'descuento_liquidacion' => 'Descuento de liquidación',
        'cargo_automatico_tarjeta' => 'Cargo automático a tarjeta',
        'transferencia_manual' => 'Transferencia manual',
        'otro' => 'Otro',
    ];
}

function gestaloDatosConfiguracionPlataforma(PDO $pdo, int $idEmpresa, int $idPlataforma, bool $bloquear = false): array
{
    if ($idEmpresa < 1 || $idPlataforma < 1) {
        throw new InvalidArgumentException('La empresa o plataforma indicada no es válida.');
    }
    if ($bloquear) {
        $catalogo = $pdo->query('CALL sp_gestalo_bloquear_plataformas()');
        $plataformas = $catalogo->fetchAll(PDO::FETCH_ASSOC);
        $catalogo->closeCursor();
        $stmt = $pdo->prepare('SELECT idPlataforma FROM vw_gestalo_empresas_plataformas
            WHERE idEmpresa = ? AND idPlataforma = ? AND habilitado = 1 FOR UPDATE');
        $stmt->execute([$idEmpresa, $idPlataforma]);
        $habilitada = $stmt->fetchColumn() !== false;
        $plataforma = false;
        foreach ($plataformas as $fila) {
            if ($habilitada && (int) $fila['idPlataforma'] === $idPlataforma) {
                $plataforma = $fila;
                break;
            }
        }
    } else {
        $stmt = $pdo->prepare('SELECT p.idPlataforma, p.nombrePlataforma
            FROM vw_gestalo_empresas_plataformas ep
            INNER JOIN vw_gestalo_plataformas p ON p.idPlataforma = ep.idPlataforma
            WHERE ep.idEmpresa = ? AND ep.idPlataforma = ? AND ep.habilitado = 1');
        $stmt->execute([$idEmpresa, $idPlataforma]);
        $plataforma = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if ($plataforma === false) {
        throw new DomainException('La plataforma no está habilitada para esta empresa.');
    }
    $stmt = $pdo->prepare('SELECT idConfiguracion, modalidadCobro, porcentaje, monto, moneda,
        frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna, vigenteDesde, vigenteHasta, condiciones
        FROM vw_gestalo_empresas_plataformas_configuracion
        WHERE idEmpresa = ? AND idPlataforma = ? ORDER BY idConfiguracion'
        . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$idEmpresa, $idPlataforma]);
    $configuraciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($configuraciones) > 1) {
        throw new DomainException('Esta plataforma tiene varias configuraciones. Contacta al administrador antes de modificarla.');
    }
    return ['plataforma' => $plataforma, 'configuracion' => $configuraciones[0] ?? null];
}

function gestaloValidarConfiguracionPlataforma(array $entrada): array
{
    $campos = ['modalidadCobro', 'porcentaje', 'monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta', 'condiciones'];
    $datos = [];
    foreach ($campos as $campo) {
        $valor = $entrada[$campo] ?? '';
        if (!is_string($valor)) {
            throw new InvalidArgumentException('Los datos de configuración no son válidos.');
        }
        $datos[$campo] = trim($valor);
    }
    $frecuencias = ['porcentaje' => ['por_reserva'], 'monto_fijo' => ['por_reserva'],
        'suscripcion' => ['mensual', 'anual'], 'gratuito' => ['']];
    $modalidad = $datos['modalidadCobro'];
    if (!isset($frecuencias[$modalidad]) || !in_array($datos['frecuenciaCobro'], $frecuencias[$modalidad], true)) {
        throw new InvalidArgumentException('La frecuencia no corresponde a la modalidad de cobro.');
    }
    if ($datos['metodoPagoCargo'] !== '' && !array_key_exists($datos['metodoPagoCargo'], gestaloMetodosPagoCargo())) {
        throw new InvalidArgumentException('El método de pago del cargo no es válido.');
    }
    if ($modalidad === 'gratuito' && ($datos['metodoPagoCargo'] !== '' || $datos['referenciaPagoExterna'] !== '')) {
        throw new InvalidArgumentException('La modalidad gratuita no admite datos de pago del cargo.');
    }
    if (mb_strlen($datos['referenciaPagoExterna'], 'UTF-8') > 120) {
        throw new InvalidArgumentException('La referencia de pago externa no puede superar 120 caracteres.');
    }
    if ($modalidad === 'porcentaje') {
        if (!preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,4})?\z/', $datos['porcentaje'])) {
            throw new InvalidArgumentException('Ingresa un porcentaje mayor que 0 y hasta 100, con un máximo de cuatro decimales.');
        }
        [$entero, $decimal] = array_pad(explode('.', $datos['porcentaje'], 2), 2, '');
        $entero = (int) $entero;
        $decimal = str_pad($decimal, 4, '0');
        if ($entero > 100 || ($entero === 100 && $decimal !== '0000') || ($entero === 0 && $decimal === '0000')) {
            throw new InvalidArgumentException('El porcentaje debe ser mayor que 0 y no superar 100.');
        }
        $datos['porcentaje'] = $entero . '.' . $decimal;
    } elseif ($datos['porcentaje'] !== '') {
        throw new InvalidArgumentException('El porcentaje no corresponde a la modalidad seleccionada.');
    }
    if (in_array($modalidad, ['suscripcion', 'monto_fijo'], true)) {
        $datos['monto'] = gestaloValidarPrecio($datos['monto']);
        if ($datos['monto'] === '0.00') {
            throw new InvalidArgumentException('El monto debe ser mayor que 0.');
        }
        $datos['moneda'] = gestaloValidarTipoMoneda($datos['moneda']);
    } elseif ($datos['monto'] !== '' || $datos['moneda'] !== '') {
        throw new InvalidArgumentException('El monto y la moneda no corresponden a la modalidad seleccionada.');
    }
    foreach (['vigenteDesde', 'vigenteHasta'] as $campo) {
        if ($datos[$campo] !== '') {
            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $datos[$campo]);
            if ($fecha === false || $fecha->format('Y-m-d') !== $datos[$campo] || $datos[$campo] < '1000-01-01') {
                throw new InvalidArgumentException('La fecha de vigencia no es válida.');
            }
        }
    }
    if ($datos['vigenteDesde'] !== '' && $datos['vigenteHasta'] !== '' && $datos['vigenteHasta'] < $datos['vigenteDesde']) {
        throw new InvalidArgumentException('La fecha final no puede ser anterior a la fecha de inicio.');
    }
    if (mb_strlen($datos['condiciones'], 'UTF-8') > 500) {
        throw new InvalidArgumentException('Las condiciones no pueden superar 500 caracteres.');
    }
    foreach ($datos as $campo => $valor) {
        if ($valor === '') $datos[$campo] = null;
    }
    return $datos;
}

function gestaloGuardarConfiguracionPlataforma(PDO $pdo, int $idEmpresa, int $idPlataforma, array $entrada, array $confirmados): void
{
    $datos = gestaloValidarConfiguracionPlataforma($entrada);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma, true);
        gestaloExigirPlataformaConfigurable($actuales['plataforma']);
        if ($actuales !== $confirmados) {
            throw new DomainException('La plataforma o su configuración cambió desde la confirmación. Solicita nuevamente el guardado.');
        }
        if ($actuales['configuracion'] === null) {
            $stmt = $pdo->prepare('INSERT INTO vw_gestalo_empresas_plataformas_configuracion
                (idEmpresa, idPlataforma, modalidadCobro, porcentaje, monto, moneda, frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna, vigenteDesde, vigenteHasta, condiciones)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$idEmpresa, $idPlataforma, ...array_values($datos)]);
        } elseif (array_intersect_key($actuales['configuracion'], $datos) !== $datos) {
            $stmt = $pdo->prepare('UPDATE vw_gestalo_empresas_plataformas_configuracion
                SET modalidadCobro = ?, porcentaje = ?, monto = ?, moneda = ?, frecuenciaCobro = ?,
                    metodoPagoCargo = ?, referenciaPagoExterna = ?, vigenteDesde = ?, vigenteHasta = ?, condiciones = ?
                WHERE idEmpresa = ? AND idPlataforma = ? AND idConfiguracion = ?');
            $stmt->execute([...array_values($datos), $idEmpresa, $idPlataforma, $actuales['configuracion']['idConfiguracion']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
