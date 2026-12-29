<?php

use function CasaMaric\Codificacion\aLatin1;

require_once dirname(__DIR__) . '/php_system/codificacion.php';
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/php_system/sesiones.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $login = aLatin1($_POST['user'] ?? '');
    $clave = aLatin1($_POST['pass'] ?? '');
    $navegador = aLatin1($_POST['navegador'] ?? '');
    if ($login === '' || $clave === '') {
        $respuesta = [1 => 'UI'];
    } else {
        $mysqli = conectar_al_servidor();
        $stmt = $mysqli->prepare("SELECT cod_cobrador FROM cobrador WHERE estado = 'Activo' AND usu = ? AND con = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('ss', $login, $clave);
        $respuesta = iniciar_sesion($mysqli, $stmt, $navegador, 'App');
    }
} catch (Throwable $error) {
    error_log('Error al iniciar sesión: ' . $error->getMessage());
    http_response_code(500);
    $respuesta = [1 => 'error'];
}
echo $respuesta[1] === 'UI' ? 'UI' : json_encode($respuesta);
