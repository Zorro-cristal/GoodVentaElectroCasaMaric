<?php

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/verificar_navegador.php';
require_once __DIR__ . '/mobile_venta_segura.php';

$usuario = isset($_POST['useru']) && is_string($_POST['useru']) ? $_POST['useru'] : '';
$token = isset($_POST['passu']) && is_string($_POST['passu']) ? str_replace('=', '+', $_POST['passu']) : '';
$navegador = isset($_POST['navegador']) && is_string($_POST['navegador']) ? utf8_decode($_POST['navegador']) : '';
if ($usuario === '' || $token === '' || verificar_navegador($usuario, $navegador, $token) !== 'ok') {
    cm_operacion_responder(array('1' => 'UI'));
}
if (!isset($_POST['funt']) || $_POST['funt'] !== 'nuevo') {
    cm_operacion_responder(array('1' => 'error', 'mensaje' => 'Operación de venta inválida.'));
}

cm_venta_responder_seguro(function () use ($usuario) {
    return cm_venta_movil_guardar($usuario, $_POST);
});
