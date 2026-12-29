<?php

use function CasaMaric\Codificacion\aLatin1;

require_once __DIR__ . '/codificacion.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/sesiones.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $login = aLatin1($_POST['user'] ?? '');
    $clave = aLatin1($_POST['pass'] ?? '');
    $local = aLatin1($_POST['local'] ?? '');
    $navegador = aLatin1($_POST['navegador'] ?? '');
    if ($login === '' || $clave === '') {
        $respuesta = [1 => 'UI'];
    } else {
        $mysqli = conectar_al_servidor();
        $stmt = $mysqli->prepare("SELECT cod_usuario FROM usuario WHERE estado = 'Activo' AND login = ? AND password = ? AND cod_localFK = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('sss', $login, $clave, $local);
        $respuesta = iniciar_sesion($mysqli, $stmt, $navegador, 'Sistema');
    }
} catch (Throwable $error) {
    error_log('Error al iniciar sesión: ' . $error->getMessage());
    http_response_code(500);
    $respuesta = [1 => 'error'];
}
echo json_encode($respuesta);
