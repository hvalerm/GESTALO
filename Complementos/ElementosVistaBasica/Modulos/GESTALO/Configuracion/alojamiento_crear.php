<?php
require_once __DIR__ . '/../Nucleo/util/db.php';
require_once __DIR__ . '/../Nucleo/util/consultas.php';
require_once __DIR__ . '/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo !== 'GET' && $metodo !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}

$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('alojamiento_crear', $idEmpresa, $csrf);
$nombre = is_string($_POST['nombreAlojamiento'] ?? null) ? $_POST['nombreAlojamiento'] : '';
$idInmuebleRaw = $metodo === 'POST' ? ($_POST['idInmueble'] ?? null) : ($_GET['idInmueble'] ?? null);
$idInmueble = $idInmuebleRaw === null || $idInmuebleRaw === ''
    ? null
    : filter_var($idInmuebleRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$disponible = $metodo !== 'POST' || ($_POST['disponible'] ?? null) === '1';
$habilitado = $metodo !== 'POST' || ($_POST['habilitado'] ?? null) === '1';
$checkboxesValidos = (!array_key_exists('disponible', $_POST) || $_POST['disponible'] === '1')
    && (!array_key_exists('habilitado', $_POST) || $_POST['habilitado'] === '1');
$error = $confirmacion['error'];
$exito = !empty($_SESSION['gestalo_alojamiento_creado'])
    ? 'El alojamiento se creó correctamente.'
    : '';
unset($_SESSION['gestalo_alojamiento_creado']);

if ($idInmueble === false) {
    http_response_code(400);
    $error = 'Selecciona un inmueble válido.';
}
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif (!$checkboxesValidos) {
        http_response_code(400);
        $error = 'Las opciones de disponible y habilitado no son válidas.';
    } elseif ($idInmueble === null || $idInmueble === false) {
        http_response_code(400);
        $error = 'Selecciona un inmueble para el alojamiento.';
    } else {
        try {
            $pdo = getGestaloPDO();
            $vistaPreviaInmueble = $_SESSION['gestalo_inmueble_preview'] ?? null;
            if (defined('GESTALO_VISTA_PREVIA') && GESTALO_VISTA_PREVIA
                && gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble) === null
                && is_array($vistaPreviaInmueble)
                && (int) ($vistaPreviaInmueble['idEmpresa'] ?? 0) === $idEmpresa
                && (int) ($vistaPreviaInmueble['idInmueble'] ?? 0) === $idInmueble) {
                $stmt = $pdo->prepare(
                    'INSERT INTO inmuebles
                        (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $idInmueble,
                    $idEmpresa,
                    $vistaPreviaInmueble['nombreInmueble'],
                    $vistaPreviaInmueble['direccionInmueble'],
                    $vistaPreviaInmueble['zonaHoraria'],
                    $vistaPreviaInmueble['habilitado'],
                    $vistaPreviaInmueble['eliminado'],
                ]);
            }
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'alojamiento_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloCrearAlojamiento($pdo, $idEmpresa, $idInmueble, $nombre, $disponible, $habilitado);
                if (defined('GESTALO_VISTA_PREVIA') && GESTALO_VISTA_PREVIA) {
                    $exito = 'Alojamiento de prueba creado. La vista previa utiliza datos temporales que no se conservan al terminar la solicitud.';
                    $nombre = '';
                } else {
                    $_SESSION['gestalo_alojamiento_creado'] = true;
                    $parametros = ['empresa' => $idEmpresa, 'idInmueble' => $idInmueble];
                    if (($_GET['embed'] ?? null) === '1') {
                        $parametros['embed'] = '1';
                    }
                    header('Location: alojamiento_crear.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
            }
        } catch (InvalidArgumentException | DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el alojamiento: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el alojamiento. Inténtalo más tarde o contacta al administrador.';
        }
    }
}

$inmuebles = [];
$errorInmuebles = '';
try {
    $inmuebles = gestaloListarInmueblesNoEliminados(getGestaloPDO(), $idEmpresa);
    $vistaPreviaInmueble = $_SESSION['gestalo_inmueble_preview'] ?? null;
    if (defined('GESTALO_VISTA_PREVIA') && GESTALO_VISTA_PREVIA
        && is_array($vistaPreviaInmueble)
        && (int) ($vistaPreviaInmueble['idEmpresa'] ?? 0) === $idEmpresa
        && (int) ($vistaPreviaInmueble['eliminado'] ?? 1) === 0) {
        $existeEnLista = false;
        foreach ($inmuebles as $inmuebleLista) {
            if ((int) $inmuebleLista['idInmueble'] === (int) $vistaPreviaInmueble['idInmueble']) {
                $existeEnLista = true;
                break;
            }
        }
        if (!$existeEnLista) {
            $inmuebles[] = [
                'idInmueble' => $vistaPreviaInmueble['idInmueble'],
                'nombreInmueble' => $vistaPreviaInmueble['nombreInmueble'],
                'habilitado' => $vistaPreviaInmueble['habilitado'],
            ];
        }
    }
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron cargar inmuebles para el alojamiento: ' . $e->getMessage());
    http_response_code(503);
    $errorInmuebles = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
}

if ($idInmueble !== null && $idInmueble !== false && $error === '') {
    $seleccionValida = false;
    foreach ($inmuebles as $inmuebleLista) {
        if ((int) $inmuebleLista['idInmueble'] === $idInmueble) {
            $seleccionValida = true;
            break;
        }
    }
    if (!$seleccionValida) {
        http_response_code(404);
        $error = 'El inmueble seleccionado no existe o no pertenece a esta empresa.';
    }
}
if ($error !== '' || $errorInmuebles !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear alojamiento | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { display: block; margin-top: 18px; font-weight: 600; }
        input, select { display: block; width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type=checkbox] { width: auto; margin: 0; }
        .check { display: flex; align-items: center; gap: 9px; }
        button, .boton { display: inline-block; margin-top: 24px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        button:hover, .boton:hover { background: #1a5874; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .exito { background: #eaf6ed; color: #245c31; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Alojamientos</p>
    <h1>Crear alojamiento</h1>
    <p class="contexto-empresa">Creando alojamiento a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php endif; ?>
    <?php if ($errorInmuebles !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($errorInmuebles) ?></p>
    <?php endif; ?>
    <?php if ($inmuebles): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idInmueble">Inmueble</label>
            <select id="idInmueble" name="idInmueble" required>
                <option value="">Selecciona un inmueble</option>
                <?php foreach ($inmuebles as $inmuebleLista): ?>
                    <option value="<?= $h($inmuebleLista['idInmueble']) ?>"
                        <?= (int) $inmuebleLista['idInmueble'] === $idInmueble ? 'selected' : '' ?>>
                        <?= $h($inmuebleLista['nombreInmueble']) ?>
                        <?= (int) $inmuebleLista['habilitado'] === 1 ? '' : '(Inhabilitado)' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="nombreAlojamiento">Nombre del alojamiento</label>
            <input id="nombreAlojamiento" name="nombreAlojamiento" type="text" maxlength="100" required
                   value="<?= $h($nombre) ?>">
            <label class="check" for="disponible">
                <input id="disponible" name="disponible" type="checkbox" value="1" <?= $disponible ? 'checked' : '' ?>>
                Disponible
            </label>
            <label class="check" for="habilitado">
                <input id="habilitado" name="habilitado" type="checkbox" value="1" <?= $habilitado ? 'checked' : '' ?>>
                Habilitado
            </label>
            <button type="submit">Crear alojamiento</button>
        </form>
    <?php else: ?>
        <p class="aviso">Esta empresa todavía no tiene inmuebles disponibles para asignar.</p>
        <a class="boton" href="<?= $h('inmueble_crear.php?' . http_build_query([
            'empresa' => $idEmpresa,
        ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Crear inmueble</a>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $exito : ''); ?>
</body>
</html>
