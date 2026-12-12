<?php

require_once __DIR__ . '/../php_system/venta_casamaric_segura.php';
require_once __DIR__ . '/../php_system/pago_operacion.php';
require_once __DIR__ . '/../php_system/credito_venta_seguro.php';
require_once __DIR__ . '/pago_movil_seguro.php';

function cm_venta_movil_detalles(array $datos)
{
    $cantidad = cm_venta_id($datos, 'nrodetalle', 'los productos');
    if ($cantidad > 1000) {
        throw new DomainException('La venta tiene demasiados productos.');
    }
    $detalle = array();
    for ($i = 0; $i < $cantidad; $i++) {
        $producto = cm_venta_valor_texto(cm_venta_campo($datos, 'codProduc' . $i), 45, 'Código de producto inválido.');
        $unidades = cm_operacion_importe_local(cm_venta_campo($datos, 'cant' . $i));
        $precio = cm_venta_monto(cm_venta_campo($datos, 'precio' . $i));
        $comision = cm_operacion_importe_local(cm_venta_campo($datos, 'comision' . $i), 0);
        $subtotal = round($unidades * $precio);
        if ($producto === '' || $unidades <= 0 || $comision < 0 || $subtotal > 2147483647) {
            throw new DomainException('Revisá el producto, la cantidad y el importe.');
        }
        $detalle[] = array('listado' => cm_venta_id($datos, 'idlistado' . $i, 'el listado del producto'),
            'producto' => $producto, 'unidades' => $unidades, 'precio' => $precio,
            'subtotal' => (int)$subtotal, 'comision' => $comision);
    }
    return $detalle;
}

function cm_venta_movil_insertar_detalles($db, $ventaId, $cobrador, array $detalles)
{
    $tabla = cm_venta_fila($db, "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='listado'");
    if (!$tabla || $tabla['ENGINE'] !== 'InnoDB') {
        throw new RuntimeException('El listado de la app requiere una tabla transaccional.');
    }

    $ticket = '';
    foreach ($detalles as $detalle) {
        $asignacion = cm_venta_fila($db,
            "SELECT p.nombre_producto,p.precio_compra,l.cant-l.cantvendido AS disponible
               FROM listado l JOIN producto p ON p.cod_producto=l.cod_producto
              WHERE l.idlistado=? AND l.cod_producto=? AND l.cod_cobrador=? AND l.visible='SI' FOR UPDATE",
            array($detalle['listado'], $detalle['producto'], (string)$cobrador));
        if (!$asignacion || $detalle['unidades'] > $asignacion['disponible']) {
            throw new DomainException('Revisá la cantidad disponible del producto en tu listado.');
        }
        cm_venta_ejecutar($db, "INSERT INTO detalle_venta
            (cantidad_detalle,cod_productoFK,precio_producto,cod_ventaFK,subtotal,subPrecioCompra,estado,
             comision,detalleproducto,descuento,nroventa,comprobante,fecha,cod)
            VALUES (?, ?, ?, ?, ?, ?, 'Activo', ?, '', 0, '', '', 0, '')", array(
                $detalle['unidades'], $detalle['producto'], $detalle['precio'], $ventaId, $detalle['subtotal'],
                $asignacion['precio_compra'], $detalle['comision']))->close();
        cm_venta_ejecutar($db, 'UPDATE producto SET stock_producto=stock_producto-? WHERE cod_producto=?',
            array($detalle['unidades'], $detalle['producto']))->close();
        cm_venta_ejecutar($db, 'UPDATE listado SET cantvendido=cantvendido+? WHERE idlistado=?',
            array($detalle['unidades'], $detalle['listado']))->close();

        $nombre = htmlspecialchars(utf8_encode($asignacion['nombre_producto']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $ticket .= "<table class='tableTicket'><tr><td style='width:100%'>" . $nombre . '</td></tr></table>';
    }
    return $ticket;
}

function cm_venta_movil_cuotas($db, $ventaId, $fechaVenta, $periodo, $total, array $datos)
{
    $cantidad = cm_venta_id($datos, 'nrocuota', 'la cantidad de cuotas');
    $monto = cm_venta_monto(cm_venta_campo($datos, 'monto'));
    $inicio = cm_venta_fecha(cm_venta_campo($datos, 'fecha'));
    $entrega = cm_venta_monto(cm_venta_campo($datos, 'entrega'), 0);
    $pendiente = $total - $entrega;
    $saldoFormulario = cm_venta_monto(cm_venta_campo($datos, 'totalb'), $pendiente);
    if ($cantidad >= 150 || $pendiente < 0 || $saldoFormulario !== $pendiente || ($pendiente > 0 && $monto <= 0)) {
        throw new DomainException('Revisá el importe de entrega, saldo y cuotas.');
    }

    cm_venta_ejecutar($db, 'UPDATE venta SET pago=? WHERE cod_venta=?', array($entrega, $ventaId))->close();
    if ($entrega > 0) {
        cm_venta_movil_insertar_cuota($db, $ventaId, 'Entrega', $fechaVenta, $entrega, 'ENTREGA');
    }
    $inicio = strtotime($inicio);
    $referencia = (int) date('d', $inicio);
    $diasSiguientes = cm_credito_dias_mes_siguiente($inicio);
    for ($i = 0; $i <= $cantidad && $pendiente > 0; $i++) {
        $vencimiento = cm_credito_vencimiento($periodo, $i, $inicio, $referencia, $diasSiguientes, true);
        $capital = $i === $cantidad ? $pendiente : min($pendiente, $monto);
        $nro = $i === $cantidad ? $cantidad + 1 : $cantidad;
        cm_venta_movil_insertar_cuota($db, $ventaId, ($i + 1) . '/' . $nro, $vencimiento, $capital, 'CUOTAS');
        $pendiente -= $capital;
    }
}

function cm_venta_movil_insertar_cuota($db, $ventaId, $plazo, $fecha, $capital, $tipo)
{
    cm_venta_ejecutar($db, "INSERT INTO credito
        (plazo,fechapago,cod_venta,Monto,Esado,Nro_recibo,descuento,dias,interes,totalinteres,totaldeuda,total,tipo,condi,desde)
        VALUES (?,?,?,?,'Pendiente',?,0,0,0,0,?,?,?,'','')", array(
            $plazo, $fecha, $ventaId, $capital, $tipo === 'ENTREGA' ? '0' : ' ',
            $tipo === 'ENTREGA' ? $capital : 0, $capital, $tipo))->close();
}

function cm_venta_movil_apertura($db, $cobrador, array $datos)
{
    $apertura = cm_venta_id($datos, 'codAperturaApp', 'la apertura de caja', true);
    $fila = cm_venta_fila($db, "SELECT idaperturacajaapp FROM aperturacajaapp
        WHERE cod_cobrador=? AND estado='Activo' AND (?=0 OR idaperturacajaapp=?)
        ORDER BY idaperturacajaapp DESC LIMIT 1 FOR UPDATE", array($cobrador, $apertura, $apertura));
    if (!$fila) {
        throw new DomainException('Abrí una caja de la app antes de registrar el cobro.');
    }
    return $fila['idaperturacajaapp'];
}

function cm_venta_movil_cobrar($db, $ventaId, $usuario, $monto, $fecha, $apertura, array $datos)
{
    $lat = cm_pago_movil_coordenada(isset($datos['lat']) ? $datos['lat'] : '', 90);
    $lot = cm_pago_movil_coordenada(isset($datos['lot']) ? $datos['lot'] : '', 180);
    $recibo = cm_pago_siguiente_recibo($db);
    cm_pago_metodo($db, 1);
    $consulta = cm_venta_ejecutar($db, 'SELECT idcredito,Monto FROM credito WHERE cod_venta=? AND Monto>0 ORDER BY idcredito', array($ventaId));
    $cuotas = $consulta->get_result();
    $pendiente = $monto;
    while ($pendiente > 0 && ($cuota = $cuotas->fetch_assoc())) {
        $importe = min((int)$cuota['Monto'], $pendiente);
        cm_pago_movil_insertar($db, (int)$cuota['idcredito'], $importe, $fecha, $usuario, $ventaId,
            $recibo, 'Pago Cuota', $apertura, 1, '', '', '', $lat, $lot, 'ventas');
        $pendiente -= $importe;
    }
    $consulta->close();
    if ($pendiente !== 0) {
        throw new DomainException('El cobro inicial supera el saldo de la venta.');
    }
}

function cm_venta_movil_guardar($usuario, array $datos)
{
    $usuario = cm_operacion_entero($usuario);
    $tipo = cm_venta_campo($datos, 'tipoventa');
    $numero = cm_venta_campo($datos, 'nroventa');
    $periodo = cm_venta_campo($datos, 'metodo');
    if ($numero === '' || !in_array($tipo, array('CONTADO', 'CREDITO'), true)) {
        throw new DomainException('Ingresá el número y el tipo de venta.');
    }
    if ($tipo === 'CREDITO' && !in_array($periodo, array('Mensual', 'Semanal', 'Quincenal'), true)) {
        throw new DomainException('Seleccioná un intervalo para las cuotas.');
    }
    $detalles = cm_venta_movil_detalles($datos);
    $total = array_sum(array_column($detalles, 'subtotal'));
    $totalEnPantalla = cm_venta_monto(cm_venta_campo($datos, 'total'));
    if ($total <= 0 || $total > 2147483647 || $total !== $totalEnPantalla) {
        throw new DomainException('El total de la venta no coincide con los productos del carrito.');
    }
    $pagado = $tipo === 'CONTADO' ? $total : cm_venta_monto(cm_venta_campo($datos, 'EntregaCobrado'), 0);
    if ($pagado > $total) {
        throw new DomainException('El cobro inicial supera el total de la venta.');
    }
    $venta = array(
        'usuario' => $usuario, 'cliente' => cm_venta_id($datos, 'idclienteVenta', 'el cliente'), 'cobrador' => $usuario,
        'vendedor1' => cm_venta_id($datos, 'idvendedor1', 'el vendedor', true) ?: '',
        'vendedor2' => cm_venta_id($datos, 'idvendedor2', 'el segundo vendedor', true) ?: '', 'garante' => 0,
        'comision' => null, 'solicitud' => 0, 'tipo' => $tipo, 'forma' => $tipo === 'CONTADO' ? 'Corrido' : $periodo,
        'comprobante' => 'NOTA DE VENTA', 'punto' => '',
        'numero' => cm_venta_valor_texto($numero, 20, 'El número de venta admite hasta 20 caracteres.'),
    );
    $clave = cm_venta_campo($datos, 'idempotency_key') ?: cm_venta_campo($datos, 'clave_operacion');
    if ($clave === '') {
        $clave = hash('sha256', $usuario . ':' . $numero);
    }
    $firma = $datos;
    unset($firma['lat'], $firma['lot']);

    return cm_operacion_atomica(function ($db) use ($usuario, $venta, $detalles, $total, $pagado, $datos) {
        // Ambos roles usan el identificador de la misma persona.
        $perfil = cm_venta_fila($db, "SELECT u.cod_localFK,CURRENT_DATE() AS fecha
            FROM cobrador c JOIN usuario u ON u.cod_usuario=c.cod_cobrador
            WHERE c.cod_cobrador=? AND c.estado='Activo'", array($usuario));
        if (!$perfil || (int)$perfil['cod_localFK'] <= 0) {
            throw new DomainException('Tu cobrador necesita un usuario de ventas con un local asignado.');
        }
        $venta['local'] = (int)$perfil['cod_localFK'];
        $venta['fecha'] = $perfil['fecha'];
        $apertura = $pagado > 0 ? cm_venta_movil_apertura($db, $usuario, $datos) : '';

        list($id) = cm_venta_insertar($db, $venta);
        $ticket = cm_venta_movil_insertar_detalles($db, $id, $usuario, $detalles);
        cm_venta_ejecutar($db, 'UPDATE venta SET total_venta=? WHERE cod_venta=?', array($total, $id))->close();
        if ($venta['tipo'] === 'CREDITO') {
            cm_venta_movil_cuotas($db, $id, $venta['fecha'], $venta['forma'], $total, $datos);
        } else {
            cm_venta_crear_cuota_contado($db, $id, $venta['fecha'], $total);
        }
        if ($pagado > 0) {
            cm_venta_movil_cobrar($db, $id, $usuario, $pagado, $venta['fecha'], $apertura, $datos);
        }
        $cuotas = cm_venta_fila($db, "SELECT COUNT(*) AS cantidad FROM credito WHERE cod_venta=? AND tipo='CUOTAS'", array($id));
        return array('1' => 'exito', '2' => number_format($pagado, 0, ',', '.'), '3' => number_format($total, 0, ',', '.'),
            '4' => number_format($total - $pagado, 0, ',', '.'), '5' => $ticket, '6' => (int)$cuotas['cantidad']);
    }, 'venta_movil', $clave, $usuario, $firma);
}
