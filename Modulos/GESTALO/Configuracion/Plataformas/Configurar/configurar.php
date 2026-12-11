<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('plataforma_configurar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_configuracion_plataforma'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_configuracion_plataforma'][$idEmpresa]);
$flujoActivo = ($_GET['flujo'] ?? null) === '1' || ($_POST['flujo'] ?? null) === '1';
$colaPlataformas = is_array($_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] ?? null)
    ? $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa]
    : [];

if ($flujoActivo && ($_GET['omitir'] ?? null) === '1') {
    $colaPlataformas = array_values(array_filter(
        $colaPlataformas,
        static fn($id): bool => (int) $id !== (int) ($_GET['idPlataforma'] ?? 0)
    ));
    $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] = $colaPlataformas;
    $parametros = ['empresa' => $idEmpresa];
    if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
    if ($colaPlataformas) {
        $parametros['idPlataforma'] = (int) $colaPlataformas[0];
        $parametros['flujo'] = '1';
        header('Location: configurar.php?' . http_build_query($parametros), true, 303);
    } else {
        unset($_SESSION['gestalo_configuracion_plataformas'][$idEmpresa]);
        $_SESSION['gestalo_plataformas'][$idEmpresa] = 'Las plataformas quedaron guardadas. Puedes configurarlas después desde este acceso.';
        header('Location: ../Elegir/elegir.php?' . http_build_query($parametros), true, 303);
    }
    exit;
}

$valorId = $metodo === 'POST' ? ($_POST['idPlataforma'] ?? null) : ($_GET['idPlataforma'] ?? null);
$idPlataforma = $valorId === null ? null : filter_var($valorId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$opciones = [];
$actual = null;
$soloLectura = false;
$datos = [];
$monedas = [];
try {
    if ($error === '' && ($idPlataforma === false || ($metodo === 'POST' && $idPlataforma === null))) {
        throw new InvalidArgumentException('Selecciona una plataforma válida.');
    }
    if ($metodo === 'POST' && $error === ''
        && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    }
    $pdo = getGestaloPDO();
    $opciones = gestaloPlataformasHabilitadas($pdo, $idEmpresa);
    if ($error === '' && $idPlataforma !== null && $idPlataforma !== false) {
        $actual = gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma);
        $soloLectura = gestaloEsPlataformaDirecta($actual['plataforma']['nombrePlataforma']);
        $monedas = gestaloMonedas();
        $datos = $actual['configuracion'] ?? [];
        if ($metodo === 'POST' && !$soloLectura) {
            foreach (['modalidadCobro', 'porcentaje', 'monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta', 'condiciones'] as $campo) {
                $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
            }
        }
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            gestaloExigirPlataformaConfigurable($actual['plataforma']);
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'plataforma_configurar', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloGuardarConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma, $_POST, $confirmacion['antes']);
                $_SESSION['gestalo_configuracion_plataforma'][$idEmpresa] = $confirmacion['sinCambios']
                    ? 'No hay cambios que guardar.' : 'La configuración se guardó correctamente.';
                $parametros = ['empresa' => $idEmpresa, 'idPlataforma' => $idPlataforma];
                if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                if ($flujoActivo) {
                    $colaPlataformas = array_values(array_filter(
                        $colaPlataformas,
                        static fn($id): bool => (int) $id !== $idPlataforma
                    ));
                    $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] = $colaPlataformas;
                    if ($colaPlataformas) {
                        $parametros = ['empresa' => $idEmpresa, 'idPlataforma' => (int) $colaPlataformas[0], 'flujo' => '1'];
                        if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                        header('Location: configurar.php?' . http_build_query($parametros), true, 303);
                    } else {
                        unset($_SESSION['gestalo_configuracion_plataformas'][$idEmpresa]);
                        $_SESSION['gestalo_plataformas'][$idEmpresa] = 'Tus plataformas quedaron configuradas. ¡Todo listo para comenzar!';
                        $parametros = ['empresa' => $idEmpresa];
                        if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                        header('Location: ../Elegir/elegir.php?' . http_build_query($parametros), true, 303);
                    }
                    exit;
                }
                header('Location: configurar.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o guardar la configuración de plataforma: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o guardar la configuración. Inténtalo más tarde.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
$valor = static fn(string $campo): string => is_string($datos[$campo] ?? null) ? $datos[$campo] : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Configurar plataforma | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 90px; resize: vertical; }
        button { margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .error { margin-top: 18px; padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
        .gestalo-flujo-superior { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
        .gestalo-omitir { flex-shrink: 0; margin: 0; padding: 9px 13px; border-radius: 7px; background: #526977; color: #fff; font-weight: 700; text-decoration: none; }
        .gestalo-mensaje-bienvenida { margin: 18px 0; padding: 16px 18px; border: 1px solid #b8d9e8; border-radius: 10px; background: linear-gradient(135deg, #edf8fc, #f7fbef); color: #184a60; font-size: 1.05em; line-height: 1.5; }
        .gestalo-mensaje-bienvenida strong { display: block; margin-bottom: 4px; color: #236d8e; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <div class="gestalo-flujo-superior">
        <h1>Configurar plataforma</h1>
        <?php if ($flujoActivo && $idPlataforma !== null): ?>
            <?php
            $omitirParametros = ['empresa' => $idEmpresa, 'idPlataforma' => $idPlataforma, 'flujo' => '1', 'omitir' => '1'];
            if (($_GET['embed'] ?? null) === '1') $omitirParametros['embed'] = '1';
            ?>
            <a class="gestalo-omitir" href="configurar.php?<?= $h(http_build_query($omitirParametros)) ?>">Omitir por ahora</a>
        <?php endif; ?>
    </div>
    <?php if ($flujoActivo): ?>
        <p class="gestalo-mensaje-bienvenida"><strong>¡Tus plataformas ya están guardadas!</strong> Puedes configurarlas ahora y aprovechar cada oportunidad con tranquilidad. Si prefieres hacerlo después, también estará esperando por ti.</p>
    <?php endif; ?>
    <p class="contexto-empresa">Configurando plataformas de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label for="seleccionar-plataforma">Plataforma habilitada</label>
        <select id="seleccionar-plataforma" name="idPlataforma" required>
            <option value="">Selecciona una plataforma</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idPlataforma']) ?>"<?= (int) $opcion['idPlataforma'] === $idPlataforma ? ' selected' : '' ?>><?= $h($opcion['nombrePlataforma']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar plataforma</button></noscript>
    </form>
    <?php if ($actual !== null): ?>
        <h2><?= $h($actual['plataforma']['nombrePlataforma']) ?></h2>
        <?php if ($soloLectura): ?>
            <p>La configuración de Directo es de solo lectura.</p>
            <?php if ($actual['configuracion'] === null): ?><p>Directo no tiene configuración registrada. Contacta al administrador.</p><?php endif; ?>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idPlataforma" value="<?= $h($idPlataforma) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <?php if ($flujoActivo): ?><input type="hidden" name="flujo" value="1"><?php endif; ?>
            <fieldset<?= $soloLectura ? ' disabled' : '' ?>>
            <label for="modalidadCobro">Modalidad de cobro</label>
            <select id="modalidadCobro" name="modalidadCobro" required>
                <option value=""><?= $soloLectura ? 'Sin configurar' : 'Selecciona una modalidad' ?></option>
                <?php foreach (['porcentaje' => 'Porcentaje', 'suscripcion' => 'Suscripción', 'monto_fijo' => 'Monto fijo', 'gratuito' => 'Gratuito'] as $codigo => $nombre): ?>
                    <option value="<?= $h($codigo) ?>"<?= $valor('modalidadCobro') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                <?php endforeach; ?>
            </select>
            <div id="campo-porcentaje">
                <label for="porcentaje">Porcentaje</label>
                <input id="porcentaje" name="porcentaje" type="number" min="0.0001" max="100" step="0.0001" value="<?= $h($valor('porcentaje')) ?>">
            </div>
            <div id="campos-monto">
                <label for="monto">Monto</label>
                <input id="monto" name="monto" type="number" min="0.01" max="99999999999.99" step="0.01" value="<?= $h($valor('monto')) ?>">
                <label for="moneda">Moneda</label>
                <select id="moneda" name="moneda">
                    <option value=""><?= $soloLectura ? 'No aplica' : 'Selecciona una moneda' ?></option>
                    <?php foreach ($monedas as $codigo => $info): ?>
                        <option value="<?= $h($codigo) ?>"<?= $valor('moneda') === $codigo ? ' selected' : '' ?>><?= $h($codigo . ' - ' . $info['simbolo'] . ' - ' . implode(', ', $info['paises'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="campo-frecuencia">
                <label for="frecuenciaCobro">Frecuencia de cobro</label>
                <select id="frecuenciaCobro" name="frecuenciaCobro">
                    <option value=""><?= $soloLectura ? 'No aplica' : 'Selecciona una frecuencia' ?></option>
                    <?php foreach (['por_reserva' => 'Por reserva', 'mensual' => 'Mensual', 'anual' => 'Anual'] as $codigo => $nombre): ?>
                        <option value="<?= $h($codigo) ?>"<?= $valor('frecuenciaCobro') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p>Porcentaje y monto fijo: por reserva. Suscripción: mensual o anual. Gratuito: sin frecuencia.</p>
            <div id="campos-pago">
                <label for="metodoPagoCargo">Método de pago del cargo (opcional)</label>
                <select id="metodoPagoCargo" name="metodoPagoCargo">
                    <option value="">Sin especificar</option>
                    <?php foreach (gestaloMetodosPagoCargo() as $codigo => $nombre): ?>
                        <option value="<?= $h($codigo) ?>"<?= $valor('metodoPagoCargo') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="referenciaPagoExterna">Referencia de pago externa (opcional)</label>
                <input id="referenciaPagoExterna" name="referenciaPagoExterna" type="text" maxlength="120" value="<?= $h($valor('referenciaPagoExterna')) ?>" aria-describedby="ayuda-referencia">
                <p id="ayuda-referencia">Solo identificadores externos; no ingreses números de tarjeta ni CVV.</p>
            </div>
            <label for="vigenteDesde">Vigente desde (obligatorio para suscripción)</label>
            <input id="vigenteDesde" name="vigenteDesde" type="date" min="1000-01-01" value="<?= $h($valor('vigenteDesde')) ?>">
            <label for="vigenteHasta">Vigente hasta</label>
            <input id="vigenteHasta" name="vigenteHasta" type="date" min="1000-01-01" value="<?= $h($valor('vigenteHasta')) ?>">
            <label for="condiciones">Condiciones</label>
            <textarea id="condiciones" name="condiciones" maxlength="500"><?= $h($valor('condiciones')) ?></textarea>
            <button type="submit">Guardar configuración</button>
            </fieldset>
        </form>
    <?php elseif (!$opciones && $error === ''): ?>
        <p>Esta empresa no tiene plataformas habilitadas. Elígelas primero.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const selectorPlataforma = document.getElementById('seleccionar-plataforma');
    selectorPlataforma.addEventListener('change', () => {
        if (selectorPlataforma.value !== '') selectorPlataforma.form.requestSubmit();
    });
    const modalidad = document.getElementById('modalidadCobro');
    if (!modalidad || modalidad.matches(':disabled')) return;
    const frecuencia = document.getElementById('frecuenciaCobro');
    const porcentajes = document.getElementById('campo-porcentaje');
    const montos = document.getElementById('campos-monto');
    const campoFrecuencia = document.getElementById('campo-frecuencia');
    const camposPago = document.getElementById('campos-pago');
    const inicio = document.getElementById('vigenteDesde');
    const opciones = { porcentaje: ['por_reserva'], monto_fijo: ['por_reserva'], suscripcion: ['mensual', 'anual'], gratuito: [] };
    const actualizar = () => {
        const tipo = modalidad.value;
        const permitidas = opciones[tipo] || [];
        porcentajes.hidden = tipo !== 'porcentaje';
        montos.hidden = tipo !== 'monto_fijo' && tipo !== 'suscripcion';
        campoFrecuencia.hidden = tipo === 'gratuito' || tipo === '';
        camposPago.hidden = tipo === 'gratuito' || tipo === '';
        porcentajes.querySelectorAll('input').forEach(campo => { campo.disabled = porcentajes.hidden; campo.required = !porcentajes.hidden; });
        montos.querySelectorAll('input, select').forEach(campo => { campo.disabled = montos.hidden; campo.required = !montos.hidden; });
        frecuencia.disabled = campoFrecuencia.hidden;
        camposPago.querySelectorAll('input, select').forEach(campo => { campo.disabled = camposPago.hidden; });
        frecuencia.required = !campoFrecuencia.hidden;
        Array.from(frecuencia.options).forEach(opcion => {
            if (opcion.value !== '') {
                opcion.hidden = !permitidas.includes(opcion.value);
                opcion.disabled = opcion.hidden;
            }
        });
        if (!permitidas.includes(frecuencia.value)) frecuencia.value = permitidas.length === 1 ? permitidas[0] : '';
        inicio.required = tipo === 'suscripcion';
    };
    modalidad.addEventListener('change', actualizar);
    actualizar();
})();
</script>
</body>
</html>
