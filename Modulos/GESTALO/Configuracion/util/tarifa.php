<?php
require_once __DIR__ . '/../../Nucleo/util/monedas.php';

function gestaloCamposTarifa(string $moneda, string $precio, string $sufijo = '', bool $bloqueado = false, bool $obligatorio = true): void
{
    $h = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $id = 'tipoMoneda' . $sufijo;
    $idPrecio = 'precio' . $sufijo;
    ?>
    <label for="<?= $h('filtro' . $id) ?>">Filtrar monedas por código, símbolo o país</label>
    <input id="<?= $h('filtro' . $id) ?>" type="search" aria-controls="<?= $h($id) ?>" autocomplete="off" <?= $bloqueado ? 'disabled' : '' ?>>
    <label for="<?= $h($id) ?>">Tipo de moneda</label>
    <select id="<?= $h($id) ?>" name="<?= $h($id) ?>" <?= $obligatorio ? 'required' : '' ?> <?= $bloqueado ? 'disabled' : '' ?>>
        <option value="">Selecciona una moneda</option>
        <?php foreach (gestaloMonedas() as $codigo => $datos): ?>
            <option value="<?= $h($codigo) ?>" <?= $codigo === $moneda ? 'selected' : '' ?>><?= $h($codigo . ' - ' . $datos['simbolo'] . ' - ' . implode(', ', $datos['paises'])) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="<?= $h($idPrecio) ?>">Precio</label>
    <input id="<?= $h($idPrecio) ?>" name="<?= $h($idPrecio) ?>" type="number" min="0" max="99999999999.99" step="0.01"
        inputmode="decimal" <?= $obligatorio ? 'required' : '' ?> value="<?= $h($precio) ?>" <?= $bloqueado ? 'disabled' : '' ?>>
    <script>
    (() => {
        const combo = document.getElementById(<?= json_encode($id) ?>);
        const filtro = document.getElementById(<?= json_encode('filtro' . $id) ?>);
        const opciones = Array.from(combo.options, opcion => opcion.cloneNode(true));
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        filtro.addEventListener('input', () => {
            const seleccionado = combo.value;
            const texto = normalizar(filtro.value.trim());
            combo.replaceChildren(...opciones.filter(opcion => opcion.value === '' || normalizar(opcion.textContent).includes(texto))
                .map(opcion => opcion.cloneNode(true)));
            combo.value = Array.from(combo.options).some(opcion => opcion.value === seleccionado) ? seleccionado : '';
        });
    })();
    </script>
    <?php
}
