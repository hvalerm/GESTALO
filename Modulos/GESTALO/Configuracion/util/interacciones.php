<?php
require_once __DIR__ . '/../../Nucleo/util/confirmaciones.php';

function gestaloMostrarInteracciones(?array $estado, string $mensaje = '', ?array $seleccionEliminacion = null): void
{
    $pendiente = $estado['pendiente'] ?? null;
    $cancelada = $estado['cancelada'] ?? false;
    if ($cancelada) {
        $mensaje = 'Acción cancelada. No se realizaron cambios.';
    }
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
    <style>
        .gestalo-modal-fondo { position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,.6); }
        .gestalo-dialogo { position: fixed; inset: 0; margin: auto; width: min(620px, calc(100% - 32px)); max-height: calc(100dvh - 32px); overflow: auto; padding: 24px; border: 0; border-radius: 12px; color: #1b2a35; background: #fff; opacity: 1; animation: gestalo-abrir .25s ease-out; }
        .gestalo-dialogo::backdrop { background: rgba(0,0,0,.6); }
        .gestalo-dialogo.cerrando { animation: gestalo-cerrar .25s ease-in forwards; }
        .gestalo-dialogo h2 { margin-top: 0; }
        .gestalo-dialogo dl { display: block; margin: 20px 0; }
        .gestalo-dialogo dt { font-weight: 700; margin-top: 12px; }
        .gestalo-dialogo dd { margin: 5px 0 0; overflow-wrap: anywhere; }
        .gestalo-dialogo .decisiones { display: flex; justify-content: flex-end; gap: 12px; flex-wrap: wrap; }
        .gestalo-dialogo button { margin: 0; padding: 11px 18px; border: 0; border-radius: 7px; font: inherit; font-weight: 600; color: #fff; background: #236d8e; cursor: pointer; }
        .gestalo-dialogo button[value=cancelar] { background: #526977; }
        .gestalo-dialogo button:focus-visible { outline: 3px solid #123f57; outline-offset: 3px; }
        .gestalo-dialogo label { display: block; margin: 16px 0 7px; font-weight: 600; }
        .gestalo-dialogo input, .gestalo-dialogo select { width: 100%; min-width: 0; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        .gestalo-filtro-destino { display: flex; gap: 8px; align-items: center; }
        .gestalo-filtro-destino button { flex-shrink: 0; padding: 11px; }
        .gestalo-filtro-destino svg { display: block; width: 22px; height: 22px; }
        .gestalo-opciones-eliminacion .decisiones { flex-direction: column; margin-top: 20px; }
        .gestalo-dialogo button[value=todos], #gestalo-limpiar-filtro { background: #b52b2b; }
        .gestalo-dialogo button:disabled { opacity: .6; cursor: not-allowed; }
        .gestalo-notificacion { position: fixed; z-index: 1100; bottom: 20px; left: 50%; width: max-content; max-width: calc(100% - 32px); padding: 14px 20px; border-radius: 8px; background: #24743b; color: #fff; text-align: center; overflow-wrap: anywhere; pointer-events: none; animation: gestalo-aviso 4s ease-in-out forwards; }
        .gestalo-procesando { background: #236d8e; animation: none; transform: translateX(-50%); }
        .gestalo-notificacion.cancelada { background: #b52b2b; }
        @keyframes gestalo-abrir { from { transform: scale(.85); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        @keyframes gestalo-cerrar { to { transform: scale(.85); opacity: 0; } }
        @keyframes gestalo-aviso { 0% { transform: translate(-50%, calc(100% + 20px)); opacity: 0; } 12.5%, 87.5% { transform: translate(-50%, 0); opacity: 1; } 100% { transform: translate(-50%, calc(100% + 20px)); opacity: 0; visibility: hidden; } }
        @keyframes gestalo-aviso-reducido { 0%, 99% { transform: translate(-50%, 0); opacity: 1; } 100% { transform: translate(-50%, 0); opacity: 0; visibility: hidden; } }
        @media (prefers-reduced-motion: reduce) { .gestalo-dialogo, .gestalo-dialogo.cerrando { animation-duration: .001s; } .gestalo-notificacion:not(.gestalo-procesando) { animation-name: gestalo-aviso-reducido; } }
    </style>
    <?php if ($pendiente !== null): ?>
        <div class="gestalo-modal-fondo">
            <dialog open class="gestalo-dialogo" aria-modal="true" aria-labelledby="gestalo-titulo" aria-describedby="gestalo-pregunta">
                <h2 id="gestalo-titulo"><?= $h($pendiente['titulo']) ?></h2>
                <p id="gestalo-pregunta">¿Deseas confirmar esta acción?</p>
                <?php if ($pendiente['sinCambios']): ?><p>No hay cambios en los datos. Aceptar no realizará modificaciones.</p><?php endif; ?>
                <dl>
                    <?php foreach ($pendiente['detalles'] as $detalle): ?>
                        <dt><?= $h($detalle['etiqueta']) ?></dt>
                        <dd>
                            <?php if (array_key_exists('anterior', $detalle)): ?>Anterior: <?= $h($detalle['anterior']) ?><br>Nuevo: <?php endif; ?>
                            <?= $h($detalle['nuevo']) ?>
                        </dd>
                    <?php endforeach; ?>
                </dl>
                <form method="post" class="gestalo-decision">
                    <input type="hidden" name="empresa" value="<?= $h($pendiente['empresa']) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="gestalo_token" value="<?= $h($pendiente['token']) ?>">
                    <div class="decisiones">
                        <button type="submit" name="gestalo_decision" value="aceptar">Aceptar</button>
                        <button type="submit" name="gestalo_decision" value="cancelar" autofocus>Cancelar</button>
                    </div>
                </form>
            </dialog>
        </div>
    <?php elseif ($seleccionEliminacion !== null): ?>
        <div class="gestalo-modal-fondo">
            <dialog open class="gestalo-dialogo" aria-modal="true" aria-labelledby="gestalo-titulo" aria-describedby="gestalo-pregunta">
                <h2 id="gestalo-titulo">Eliminar inmueble con alojamientos</h2>
                <p id="gestalo-pregunta">Al eliminar <strong><?= $h($seleccionEliminacion['nombre']) ?></strong>
                    se eliminarán lógicamente sus <?= $h($seleccionEliminacion['cantidad']) ?> alojamientos no eliminados,
                    a menos que los cambies a otro inmueble.</p>
                <form method="post" class="gestalo-decision gestalo-opciones-eliminacion">
                    <input type="hidden" name="empresa" value="<?= $h($seleccionEliminacion['empresa']) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="tipo" value="inmueble">
                    <input type="hidden" name="idInmueble" value="<?= $h($seleccionEliminacion['idInmueble']) ?>">
                    <label for="gestalo-filtro-destino">Filtrar nombres de inmuebles</label>
                    <div class="gestalo-filtro-destino">
                        <input id="gestalo-filtro-destino" type="search" maxlength="100" aria-controls="gestalo-destino" autocomplete="off">
                        <button id="gestalo-limpiar-filtro" type="button" title="Borrar filtro" aria-label="Borrar filtro">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                        </button>
                    </div>
                    <label for="gestalo-destino">Inmueble destino de esta empresa</label>
                    <select id="gestalo-destino" name="idDestino">
                        <option value="">Selecciona otro inmueble</option>
                        <?php foreach ($seleccionEliminacion['destinos'] as $destino): ?>
                            <option value="<?= $h($destino['idInmueble']) ?>"><?= $h($destino['nombreInmueble']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="gestalo-error-destino" role="alert" hidden>Selecciona un inmueble destino para trasladar los alojamientos.</p>
                    <?php if (!$seleccionEliminacion['destinos']): ?><p>No hay otro inmueble no eliminado en esta empresa para recibir los alojamientos.</p><?php endif; ?>
                    <div class="decisiones">
                        <button type="submit" name="modo" value="trasladar" <?= !$seleccionEliminacion['destinos'] ? 'disabled' : '' ?>>Cambiar alojamientos a inmueble seleccionado y eliminar este inmueble</button>
                        <button type="submit" name="modo" value="todos">Eliminar con todos los alojamientos</button>
                        <button type="submit" name="modo" value="cancelar" autofocus>Cancelar</button>
                    </div>
                </form>
            </dialog>
        </div>
    <?php endif; ?>
    <?php if ($mensaje !== ''): ?>
        <div class="gestalo-notificacion<?= $cancelada ? ' cancelada' : '' ?>" role="status" aria-live="polite"><?= $h($mensaje) ?></div>
    <?php endif; ?>
    <div id="gestalo-procesando" class="gestalo-notificacion gestalo-procesando" role="status" aria-live="polite" hidden>
        Procesando, por favor espere...
    </div>
    <script>
        const avisoProcesandoGestalo = document.getElementById('gestalo-procesando');
        document.addEventListener('submit', evento => {
            if (!(evento.target instanceof HTMLFormElement)) return;
            setTimeout(() => {
                if (!evento.defaultPrevented) avisoProcesandoGestalo.hidden = false;
            }, 1000);
        }, true);
        window.addEventListener('pageshow', () => { avisoProcesandoGestalo.hidden = true; });
        const dialogoGestalo = document.querySelector('.gestalo-dialogo');
        if (dialogoGestalo) {
            dialogoGestalo.removeAttribute('open');
            dialogoGestalo.showModal();
            dialogoGestalo.parentElement.style.background = 'transparent';
            const formulario = dialogoGestalo.querySelector('form');
            const cancelar = formulario.querySelector('[value="cancelar"]');
            cancelar.focus();
            const destino = formulario.querySelector('#gestalo-destino');
            if (destino) {
                const filtro = formulario.querySelector('#gestalo-filtro-destino');
                const opciones = Array.from(destino.options, opcion => opcion.cloneNode(true));
                const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
                filtro.addEventListener('input', () => {
                    const seleccionado = destino.value;
                    destino.replaceChildren(...opciones.filter(opcion => opcion.value === '' || normalizar(opcion.textContent).includes(normalizar(filtro.value.trim())))
                        .map(opcion => opcion.cloneNode(true)));
                    destino.value = Array.from(destino.options).some(opcion => opcion.value === seleccionado) ? seleccionado : '';
                });
                formulario.querySelector('#gestalo-limpiar-filtro').addEventListener('click', () => {
                    filtro.value = '';
                    filtro.dispatchEvent(new Event('input', { bubbles: true }));
                    filtro.focus();
                });
                destino.addEventListener('change', () => { formulario.querySelector('#gestalo-error-destino').hidden = true; });
            }
            let cerrando = false;
            let enviar = false;
            formulario.addEventListener('submit', evento => {
                if (enviar) return;
                evento.preventDefault();
                if (cerrando) return;
                const boton = evento.submitter || cancelar;
                if (destino && boton.value === 'trasladar' && destino.value === '') {
                    formulario.querySelector('#gestalo-error-destino').hidden = false;
                    destino.focus();
                    return;
                }
                cerrando = true;
                formulario.querySelectorAll('button').forEach(elemento => { elemento.disabled = true; });
                const terminar = () => {
                    if (enviar) return;
                    enviar = true;
                    boton.disabled = false;
                    formulario.requestSubmit(boton);
                };
                dialogoGestalo.addEventListener('animationend', evento => {
                    if (evento.target === dialogoGestalo && evento.animationName === 'gestalo-cerrar') terminar();
                });
                dialogoGestalo.classList.add('cerrando');
                setTimeout(terminar, 1000);
            });
            dialogoGestalo.addEventListener('cancel', evento => {
                evento.preventDefault();
                if (!cerrando) formulario.requestSubmit(cancelar);
            });
        }
        document.querySelectorAll('.gestalo-notificacion:not(.gestalo-procesando)').forEach(aviso => {
            aviso.addEventListener('animationend', () => aviso.remove(), { once: true });
            setTimeout(() => aviso.remove(), 4000);
        });
    </script>
    <?php
}
