<?php
require_once __DIR__ . '/../Complementos/ElementosVistaBasica/util/BaseDatos/conexion_mysql.php';

function instantaneaPrueba(PDO $pdo): array
{
    return [
        $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
    ];
}
