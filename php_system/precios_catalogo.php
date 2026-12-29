<?php

use function CasaMaric\Codificacion\aUtf8;

require_once __DIR__ . '/codificacion.php';

function buscarListaDetallePrecioProductos($producto, $local, $formatoJson)
{
    $mysqli = conectar_al_servidor();
    $hoy = date('Y-m-d');
    $stmt = $mysqli->prepare("SELECT DISTINCT pp.cod_detalle_listado_precio_producto AS codigo,
            pp.descripcion, pp.precio, pp.preciocuota, pp.descuento, pp.Cuota
        FROM detalle_listado_precio_producto pp
        JOIN detalle_listado_precio dp ON dp.cod_detalle_listado_precio = pp.cod_detalle_listado_precioFK
        JOIN lista_precio_producto lp ON lp.cod_lista_precio_producto = dp.cod_lista_precio_productoFK
        JOIN local_lista_precio ll ON ll.cod_lista_precio_productoFK = lp.cod_lista_precio_producto
        WHERE lp.estado = 'Activo' AND pp.cod_producto = ? AND ll.cod_localFK = ?
          AND ll.accion = 'SI' AND lp.fecha_hasta >= ?
        ORDER BY pp.Cuota, pp.cod_detalle_listado_precio_producto");
    $stmt->bind_param('sss', $producto, $local, $hoy);
    $stmt->execute();
    $precios = $stmt->get_result();
    $esLista = $precios->num_rows > 0;
    if (!$esLista) {
        $stmt = $mysqli->prepare('SELECT iddetallesprecio AS codigo, descripcion, precio, preciocuota,
                preciocuota AS descuento FROM detallesprecio WHERE cod_producto = ? ORDER BY Cuota');
        $stmt->bind_param('s', $producto);
        $stmt->execute();
        $precios = $stmt->get_result();
    }

    $filas = [];
    $pagina = '';
    $estilo = 'tableRegistroSearch';
    while ($fila = $precios->fetch_assoc()) {
        $descripcion = aUtf8($fila['descripcion']);
        $cuota = number_format((float) $fila['preciocuota'], 0, ',', '.');
        $total = number_format((float) $fila['precio'], 0, ',', '.');
        $descuento = number_format((float) $fila['descuento'], 0, ',', '.');
        if ($formatoJson) {
            $filas[] = [
                'codigo' => (string) $fila['codigo'],
                'origen' => $esLista ? 'lista_precio' : 'detalle_precio',
                'descripcion' => $descripcion,
                'precio_cuota' => (float) $fila['preciocuota'], 'precio_cuota_formateado' => $cuota,
                'precio' => (float) $fila['precio'], 'precio_formateado' => $total,
                'descuento' => (float) $fila['descuento'], 'descuento_formateado' => $descuento,
            ];
            continue;
        }

        $descripcion = htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8');
        $estilo = CargarStyleTable($estilo);
        $pagina .= "<table class='$estilo' border='1' cellspacing='1' cellpadding='5'>";
        if ($esLista) {
            $pagina .= "<tr id='tbSelecRegistro'><td id='td_datos_2' style='width:50%'>$descripcion</td>
                <td id='td_datos_8' style='width:25%'>$cuota</td><td id='td_datos_7' style='display:none'>$total</td>
                <td id='td_datos_7' style='width:25%'>$descuento</td></tr>";
        } else {
            $pagina .= "<tr><td style='width:50%'>$descripcion</td><td style='width:25%'>$cuota</td>
                <td style='width:25%'>$descuento</td></tr>";
        }
        $pagina .= '</table>';
    }
    echo json_encode([1 => 'exito', 2 => $formatoJson ? $filas : $pagina, 3 => $precios->num_rows]);
    exit;
}
