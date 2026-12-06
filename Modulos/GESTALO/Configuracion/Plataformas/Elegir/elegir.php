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
$confirmacion = gestaloLeerDecision('plataformas_elegir', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_plataformas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_plataformas'][$idEmpresa]);

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'plataformas_elegir', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloGuardarPlataformas($pdo, $idEmpresa, $_POST['plataformas'], $confirmacion['antes']);
                $_SESSION['gestalo_plataformas'][$idEmpresa] = $confirmacion['sinCambios']
                    ? 'No hay cambios que guardar.' : 'Las plataformas se guardaron correctamente.';
                $parametros = ['empresa' => $idEmpresa];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                header('Location: elegir.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron guardar las plataformas: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron guardar las plataformas. Inténtalo más tarde.';
        }
    }
}

$plataformas = [];
$seleccion = [];
try {
    $plataformas = gestaloListarPlataformas(getGestaloPDO(), $idEmpresa);
    if ($metodo === 'POST' && $error === '') {
        $seleccion = gestaloValidarPlataformas($_POST['plataformas'] ?? [], $plataformas);
    } else {
        foreach ($plataformas as $plataforma) {
            if ($plataforma['habilitado'] === 1) {
                $seleccion[] = $plataforma['idPlataforma'];
            }
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar el catálogo de plataformas: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar las plataformas. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Elegir plataformas | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 800px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        fieldset { border: 1px solid #dce4e8; border-radius: 8px; padding: 16px; }
        legend { font-weight: 600; }
        .opcion { display: block; padding: 8px 0; overflow-wrap: anywhere; }
        input[type=checkbox] { width: 18px; height: 18px; vertical-align: middle; margin-right: 8px; }
        button { margin-top: 20px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { filter: brightness(.9); }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Elegir plataformas</h1>
    <p class="contexto-empresa">Realizando cambios a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p>Selecciona las plataformas que utiliza esta empresa.</p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif (!$plataformas): ?>
        <p>No hay plataformas disponibles. Contacta al administrador.</p>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <fieldset>
                <legend>Plataformas disponibles</legend>
                <?php foreach ($plataformas as $plataforma): ?>
                    <label class="opcion">
                        <input type="checkbox" name="plataformas[]" value="<?= $h($plataforma['idPlataforma']) ?>"<?= in_array($plataforma['idPlataforma'], $seleccion, true) ? ' checked' : '' ?>>
                        <?= $h($plataforma['nombrePlataforma']) ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit">Guardar plataformas</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
