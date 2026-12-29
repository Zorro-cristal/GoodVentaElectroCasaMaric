<?php

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/sesiones.php';

cerrar_sesion($_POST['useru'] ?? '', $_POST['passu'] ?? '', 'Sistema');
echo json_encode([1 => 'exito']);
