<?php
require_once __DIR__ . '/../../Nucleo/util/nacionalidades.php';
require_once __DIR__ . '/combo.php';

function gestaloCampoNacionalidad(?string $valor, ?string $anterior = null): void
{
    gestaloComboFiltrable('nacionalidad', 'Nacionalidad', gestaloNacionalidades(), $valor ?? '',
        $anterior, false, 'Opcional. Se guarda la nacionalidad y el país seleccionados.',
        'Filtrar por nacionalidad o país');
}

function gestaloCamposNacionalidadNacimiento(?string $nacionalidad, ?string $fecha, ?string $anterior = null): void
{
    ?>
    <div class="gestalo-combo-pareja">
        <?php gestaloCampoNacionalidad($nacionalidad, $anterior); ?>
        <label for="fechaNacimiento">Fecha de nacimiento</label>
        <input id="fechaNacimiento" name="fechaNacimiento" type="date" value="<?= htmlspecialchars($fecha ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    </div>
    <?php
}
