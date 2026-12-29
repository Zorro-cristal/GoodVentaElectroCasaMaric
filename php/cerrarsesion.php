<?php

require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/php_system/sesiones.php';

cerrar_sesion($_POST['useru'] ?? '', $_POST['passu'] ?? '', 'App');
echo json_encode([1 => 'exito']);
