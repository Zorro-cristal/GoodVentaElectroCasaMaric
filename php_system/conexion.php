<?php

require_once __DIR__ . '/listado_estructurado.php';
require_once __DIR__ . '/operacion_segura.php';

function conectar_al_servidor()
{
    if (isset($GLOBALS['cm_operacion_db'])) {
        return $GLOBALS['cm_operacion_db'];
    }
    $config = require '/etc/goodventa-casamaric/database.php';
    $mysqli = new mysqli($config['host'], $config['user'], $config['password'], $config['database']);
    $mysqli->set_charset('latin1');
    return $mysqli;
}
