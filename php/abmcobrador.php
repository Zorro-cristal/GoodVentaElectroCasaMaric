<?php

use function CasaMaric\Codificacion\aLatin1;
use function CasaMaric\Codificacion\aUtf8;

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/verificar_navegador.php';
require_once dirname(__DIR__) . '/php_system/codificacion.php';

if (verificar_navegador($_POST['useru'] ?? '', $_POST['navegador'] ?? '', $_POST['passu'] ?? '') !== 'ok') {
    echo json_encode([1 => 'UI']);
    exit;
}
if (($_POST['funt'] ?? '') !== 'buscarvista') {
    echo json_encode([1 => 'error']);
    exit;
}

$mysqli = conectar_al_servidor();
$stmt = $mysqli->prepare("SELECT c.cod_cobrador, p.nombre_persona, p.telefono
    FROM cobrador c JOIN persona p ON p.cod_persona = c.cod_cobrador
    JOIN zona z ON z.idzona = c.idzona
    WHERE c.estado = 'Activo' AND CONCAT(p.nombre_persona, ' ', z.nombre) LIKE ?
    ORDER BY p.nombre_persona");
$busqueda = '%' . aLatin1($_POST['buscar'] ?? '') . '%';
$stmt->bind_param('s', $busqueda);
$stmt->execute();
$resultado = $stmt->get_result();
$pagina = '';
while ($fila = $resultado->fetch_assoc()) {
    $id = (int) $fila['cod_cobrador'];
    $nombre = htmlspecialchars(aUtf8($fila['nombre_persona']), ENT_QUOTES, 'UTF-8');
    $telefono = htmlspecialchars(aUtf8($fila['telefono']), ENT_QUOTES, 'UTF-8');
    $pagina .= "<table class='tableRegistroSearch'><tr id='tbSelecRegistro' onclick='obtenerdatosvistacobrador(this)'>
        <td id='td_id' style='display:none'>$id</td>
        <td id='td_datos_1'>$nombre</td><td id='td_datos_2'>$telefono</td></tr></table>";
}
echo json_encode([1 => 'exito', 2 => $pagina, 3 => $resultado->num_rows]);
