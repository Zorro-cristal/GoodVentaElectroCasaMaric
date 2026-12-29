<?php

function conectar_al_servidor()
{
    static $config;
    if ($config === null) {
        $archivo = dirname(__DIR__) . '/php_system/conexion.local.php';
        $config = is_file($archivo) ? require $archivo : [
            'host' => 'localhost',
            'usuario' => 'root',
            'clave' => '',
            'puerto' => (int) ini_get('mysqli.default_port'),
        ];
    }

    $mysqli = new mysqli($config['host'], $config['usuario'], $config['clave'], 'syscvxco_casamaric', $config['puerto']);
    $mysqli->set_charset('latin1');
    return $mysqli;
}
