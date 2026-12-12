<?php

require_once __DIR__ . '/operacion_segura.php';

function cm_venta_ejecutar($db, $sql, array $datos = array())
{
    return cm_operacion_sql($db, $sql, str_repeat('s', count($datos)), $datos);
}

function cm_venta_fila($db, $sql, array $datos = array())
{
    return cm_venta_ejecutar($db, $sql, $datos)->get_result()->fetch_assoc();
}

function cm_venta_campo(array $datos, $nombre)
{
    return cm_operacion_texto(isset($datos[$nombre]) ? $datos[$nombre] : '');
}

function cm_venta_valor_texto($valor, $maximo, $mensaje)
{
    $valor = utf8_decode($valor);
    if (strlen($valor) > $maximo) {
        throw new DomainException($mensaje);
    }
    return $valor;
}

function cm_venta_id(array $datos, $campo, $nombre, $opcional = false, $alternativo = 0)
{
    $id = cm_operacion_entero(cm_venta_campo($datos, $campo), $opcional ? $alternativo : null);
    if ($id < ($opcional ? 0 : 1) || $id > 2147483647) {
        throw new DomainException('Revise ' . $nombre . '.');
    }
    return (int)$id;
}

function cm_venta_monto($valor, $predeterminado = null)
{
    $monto = cm_operacion_importe_local($valor, $predeterminado);
    if ($monto < 0 || $monto > 2147483647) {
        throw new DomainException('Revise los montos de la venta.');
    }
    return (int)round($monto);
}

function cm_venta_fecha($fecha)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $partes)
        || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1])) {
        throw new DomainException('Seleccione una fecha de venta válida.');
    }
    return $fecha;
}

function cm_venta_cabecera(array $datos, $usuario)
{
    $tipo = cm_venta_campo($datos, 'TipoVenta');
    $comprobante = cm_venta_campo($datos, 'tipo_comprobante');
    if (!in_array($tipo, array('CONTADO', 'CREDITO'), true)
        || !in_array($comprobante, array('FACTURA', 'NOTA DE VENTA'), true)) {
        throw new DomainException('Seleccione el tipo de venta y comprobante.');
    }
    $cliente = cm_venta_id($datos, 'cod_clienteFK', 'el cliente', $tipo === 'CONTADO', 7);
    if ($tipo === 'CREDITO' && $cliente === 7) {
        throw new DomainException('Seleccione un cliente para la venta a crédito.');
    }
    $comision = cm_operacion_decimal(str_replace(',', '.', cm_venta_campo($datos, 'comisioncobrador')), 0);
    if ($comision < 0) {
        throw new DomainException('Revise la comisión del cobrador.');
    }

    return array(
        'usuario' => cm_operacion_entero($usuario),
        'fecha' => cm_venta_fecha(cm_venta_campo($datos, 'fecha_venta')),
        'cliente' => $cliente,
        'cobrador' => cm_venta_id($datos, 'cod_cobradorFK', 'el cobrador', true, 9),
        'garante' => cm_venta_id($datos, 'idGaranteFk', 'el garante', true, 6),
        'vendedor1' => cm_venta_id($datos, 'vendedor1', 'el vendedor'),
        'vendedor2' => cm_venta_id($datos, 'vendedor2', 'el segundo vendedor', true),
        'comision' => $comision,
        'local' => cm_venta_id($datos, 'cod_local', 'el local'),
        'solicitud' => cm_venta_id($datos, 'codSolicitudCreditoFK', 'la solicitud', true),
        'tipo' => $tipo,
        'forma' => cm_venta_valor_texto(cm_venta_campo($datos, 'TipoPago') ?: 'Corrido', 45, 'Forma de pago inválida.'),
        'comprobante' => $comprobante,
        'punto' => cm_venta_valor_texto(cm_venta_campo($datos, 'puntoexpedicion'), 45, 'Punto de expedición inválido.'),
        'numero' => cm_venta_valor_texto(cm_venta_campo($datos, 'num_factura'), 20, 'Número de comprobante inválido.'),
    );
}

function cm_venta_detalles(array $datos)
{
    $cantidad = cm_venta_id($datos, 'totalRegistro', 'los detalles');
    if ($cantidad > 1000) {
        throw new DomainException('Demasiados detalles en la venta.');
    }

    $filas = array();
    for ($i = 1; $i <= $cantidad; $i++) {
        $producto = cm_venta_valor_texto(cm_venta_campo($datos, 'cod_productoFK' . $i), 45, 'Código de producto inválido.');
        // La fila de la interfaz envía la cantidad como número canónico, no como moneda formateada.
        $unidades = cm_operacion_decimal(cm_venta_campo($datos, 'cantidad_detalle' . $i));
        $precio = cm_venta_monto(cm_venta_campo($datos, 'precio_producto' . $i));
        $descuento = cm_venta_monto(cm_venta_campo($datos, 'descuento' . $i), 0);
        $subtotal = cm_venta_monto(cm_venta_campo($datos, 'subtotal' . $i));
        $comision = cm_operacion_importe_local(cm_venta_campo($datos, 'comision' . $i), 0);
        if ($producto === '' || $unidades <= 0 || $comision < 0) {
            throw new DomainException('Revise el producto, la cantidad y la comisión.');
        }
        if ($descuento > $unidades * $precio || $subtotal !== (int)round($unidades * $precio - $descuento)) {
            throw new DomainException('El subtotal de un producto no coincide con su cantidad, precio y descuento.');
        }
        $filas[] = array(
            'producto' => $producto,
            'cantidad' => $unidades,
            'precio' => $precio,
            'descuento' => $descuento,
            'subtotal' => $subtotal,
            'comision' => $comision,
            'detalle' => cm_venta_valor_texto(cm_venta_campo($datos, 'detalleproducto' . $i), 150, 'Detalle de producto demasiado largo.'),
            'combo' => cm_venta_id($datos, 'cod_combo' . $i, 'el combo', true),
        );
    }
    return $filas;
}

function cm_venta_numeracion($db, array $venta, $excluir = 0)
{
    $numero = $venta['numero'];
    $punto = $venta['punto'];
    $codNumero = '';
    $config = null;
    if ($venta['comprobante'] === 'FACTURA' && $punto !== '') {
        $config = cm_venta_fila($db, "SELECT Cod_Nro,nro FROM nrofactura WHERE cod_localfk=? AND nrocaja=? AND estado='Activo' ORDER BY Cod_Nro DESC LIMIT 1 FOR UPDATE", array($venta['local'], $punto));
        if ($config) {
            $codNumero = $config['Cod_Nro'];
        }
    }

    if ($numero === '') {
        if ($venta['comprobante'] === 'FACTURA') {
            if (!$config) {
                throw new DomainException('No hay numeración activa para el punto de expedición.');
            }
            $cuenta = cm_venta_fila($db, 'SELECT COUNT(cod_venta) AS cantidad FROM venta WHERE codnrofactura=?', array($codNumero));
            $siguiente = (int)$cuenta['cantidad'] + (int)$config['nro'] + 1;
            $largo = 7;
        } else {
            $cuenta = cm_venta_fila($db, 'SELECT COUNT(cod_venta) AS cantidad FROM venta');
            $siguiente = (int)$cuenta['cantidad'];
            $punto = '';
            $largo = $siguiente < 1000 ? 5 : 0;
        }
        $numero = str_pad((string)$siguiente, $largo, '0', STR_PAD_LEFT);
    }

    $repetido = cm_venta_fila($db, "SELECT cod_venta FROM venta WHERE num_factura=? AND COALESCE(puntoexpedicion,'')=? AND tipo_comprobante=? AND cod_local=? AND cod_venta<>? LIMIT 1", array($numero, $punto, $venta['comprobante'], $venta['local'], $excluir));
    if ($repetido) {
        throw new DomainException('Ese número de comprobante ya existe. Revise antes de guardar.');
    }
    return array($numero, $punto, $codNumero);
}

function cm_venta_insertar($db, array $venta)
{
    list($numero, $punto, $codNumero) = cm_venta_numeracion($db, $venta);
    cm_venta_ejecutar($db, "INSERT INTO venta
        (idGaranteFk,fecha_venta,total_venta,cod_usuarioFK,cod_clienteFK,num_factura,cod_cobradorFK,TipoVenta,TipoPago,
         Vendedor1,Vendedor2,comision,cod_local,tipo_comprobante,puntoexpedicion,codnrofactura,cod_user_insert,fecha_insert,
         codSolicitudCreditoFK,estado_entrega,pago,descuento,cuenta,estadorefinanciado)
        VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, COALESCE(?, DEFAULT(comision)), ?, ?, ?, ?, ?, NOW(), ?, 'NO', 0, 0, '', 'NO')",
        array($venta['garante'], $venta['fecha'], $venta['usuario'], $venta['cliente'], $numero,
              $venta['cobrador'], $venta['tipo'], $venta['forma'], $venta['vendedor1'], $venta['vendedor2'] ?: '',
              $venta['comision'], $venta['local'], $venta['comprobante'], $punto, $codNumero,
              $venta['usuario'], $venta['solicitud']));
    $id = $db->insert_id;
    if ($venta['solicitud'] > 0) {
        $tabla = cm_venta_fila($db, "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='solicitudcredito'");
        if (!$tabla || $tabla['ENGINE'] !== 'InnoDB') {
            throw new RuntimeException('La solicitud de crédito requiere una tabla transaccional.');
        }
        $stmt = cm_venta_ejecutar($db, "UPDATE solicitudcredito SET estado='FINALIZADO', detalleVenta=? WHERE idSolicitudCredito=?",
            array($punto . '-' . $numero, $venta['solicitud']));
        if ($stmt->affected_rows !== 1) {
            throw new DomainException('Revise la solicitud de crédito vinculada a la venta.');
        }
    }
    return array($id, $numero);
}

function cm_venta_guardar_detalles($db, $id, array $venta, array $filas)
{
    foreach ($filas as $detalle) {
        $producto = cm_venta_fila($db, 'SELECT precio_compra,tipo FROM producto WHERE cod_producto=?', array($detalle['producto']));
        if (!$producto) {
            throw new DomainException('Uno de los productos seleccionados ya no existe.');
        }
        cm_venta_ejecutar($db, "INSERT INTO detalle_venta
            (cantidad_detalle,descuento,cod_productoFK,precio_producto,cod_ventaFK,subtotal,subPrecioCompra,estado,
             comision,detalleproducto,idcombo,tipo_combo,nroventa,comprobante,fecha,cod)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Activo', ?, ?, ?, ?, '', '', 0, '')",
            array($detalle['cantidad'], $detalle['descuento'], $detalle['producto'], $detalle['precio'], $id,
                  $detalle['subtotal'], cm_operacion_decimal($producto['precio_compra'], 0), $detalle['comision'], $detalle['detalle'],
                  $detalle['combo'], $detalle['combo'] ? 'SI' : 'NO'));

        if ($producto['tipo'] === 'VENTA DIRECTA' || $producto['tipo'] === 'REGALO') {
            $stock = cm_venta_ejecutar($db, 'SELECT idstocklocales FROM stocklocales WHERE cod_productofk=? AND cod_localfk=? LIMIT 2 FOR UPDATE',
                array($detalle['producto'], $venta['local']))->get_result();
            if ($stock->num_rows !== 1) {
                throw new DomainException('Revise el stock del producto en el local.');
            }
            cm_venta_ejecutar($db, "INSERT INTO stock_producto (tipo,operacion,entero,user_insert,fecha_hora,cod_stocklocalesFK)
                VALUES ('VENTA','RESTA',?,?,NOW(),?)", array(-$detalle['cantidad'], $venta['usuario'], $stock->fetch_assoc()['idstocklocales']));
        }
    }

    $sumado = cm_venta_fila($db, 'SELECT COALESCE(SUM(subtotal),0) AS total FROM detalle_venta WHERE cod_ventaFK=?', array($id));
    $total = (int)$sumado['total'];
    if ($total <= 0 || $total > 2147483647) {
        throw new DomainException('El total de la venta no es válido.');
    }
    cm_venta_ejecutar($db, 'UPDATE venta SET total_venta=? WHERE cod_venta=?', array($total, $id));
    return $total;
}

function cm_venta_crear_cuota_contado($db, $id, $fecha, $total)
{
    cm_venta_ejecutar($db, 'DELETE FROM credito WHERE cod_venta=?', array($id));
    cm_venta_ejecutar($db, "INSERT INTO credito
        (plazo,fechapago,cod_venta,Monto,Esado,Nro_recibo,descuento,dias,interes,totalinteres,totaldeuda,total,condi,desde)
        VALUES ('Contado',?,?,?,'Pendiente','0',0,0,0,0,0,0,'','')", array($fecha, $id, $total));
    return $db->insert_id;
}

function cm_venta_datos_json(array $datos, $campo)
{
    $json = isset($datos[$campo]) ? $datos[$campo] : '';
    if (!is_string($json) || strlen($json) > 65536) {
        throw new DomainException('Los datos de ' . $campo . ' no son válidos.');
    }
    $resultado = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($resultado) || !$resultado) {
        throw new DomainException('Complete los datos de ' . $campo . '.');
    }
    return $resultado;
}

function cm_venta_cobrar($db, $id, array $venta, $total, array $pago)
{
    $localPago = cm_venta_id($pago, 'cod_local', 'el local de caja');
    if ($localPago !== $venta['local']) {
        throw new DomainException('La caja corresponde a otro local.');
    }
    $descuento = cm_venta_monto(cm_venta_campo($pago, 'descuento'), 0);
    $neto = $total - $descuento;
    if ($neto <= 0) {
        throw new DomainException('Revise el descuento y el total a cobrar.');
    }
    $credito = cm_venta_crear_cuota_contado($db, $id, $venta['fecha'], $neto);
    $recibo = cm_pago_venta_contado_grupo($db, $id, $pago, array(
        'cod_cobrador' => $venta['cobrador'], 'comision' => $venta['comision'],
        'credito_id' => $credito, 'usuario_id' => $venta['usuario'], 'total_neto' => $neto,
    ));
    $cobrado = cm_venta_fila($db, "SELECT COALESCE(SUM(Monto),0) AS pagado FROM pago WHERE cod_venta_fk=? AND cod_creditoFK=? AND tipo='Pago Cuota'",
        array($id, $credito));
    if ((float)$cobrado['pagado'] !== (float)$neto) {
        throw new DomainException('Los pagos no cubren el importe de la venta.');
    }
    cm_venta_ejecutar($db, "UPDATE venta SET descuento=?,TipoPago='Corrido' WHERE cod_venta=?", array($descuento, $id));
    return array('1' => 'exito', '2' => number_format($neto, 0, ',', '.'), 'recibo' => $recibo, 'pagado' => $neto);
}

function cm_venta_guardar($usuario, array $datos, $finalizar)
{
    $venta = cm_venta_cabecera($datos, $usuario);
    $filas = cm_venta_detalles($datos);
    $id = cm_venta_id($datos, 'cod_ventaFK', 'la venta', true);
    $clave = null;
    $pago = null;
    $credito = null;

    if ($finalizar) {
        $clave = cm_venta_campo($datos, 'idempotency_key');
        if ($clave === '') {
            throw new DomainException('Falta el identificador de la operación. Recargue la pantalla.');
        }
        if ($venta['tipo'] === 'CONTADO') {
            require_once __DIR__ . '/pago_operacion.php';
            $pago = cm_venta_datos_json($datos, 'pago');
        } else {
            require_once __DIR__ . '/credito_venta_seguro.php';
            $credito = cm_venta_datos_json($datos, 'credito');
        }
    }

    return cm_operacion_atomica(function ($db) use ($venta, $filas, $id, $pago, $credito) {
        if ($id > 0) {
            $actual = cm_venta_fila($db, 'SELECT cod_venta, num_factura, fecha_venta, TipoVenta, cod_local, cod_cobradorFK, comision FROM venta WHERE cod_venta=? FOR UPDATE', array($id));
            if (!$actual || (int)$actual['cod_local'] !== $venta['local'] || $actual['TipoVenta'] !== $venta['tipo']) {
                throw new DomainException('La venta seleccionada no coincide con el local o el tipo de venta.');
            }
            if (cm_venta_fila($db, 'SELECT idPago FROM pago WHERE cod_venta_fk=? LIMIT 1', array($id))) {
                throw new DomainException('No se puede agregar detalles a una venta que ya cuenta con pagos.');
            }
            $numero = $actual['num_factura'];
            $venta['fecha'] = $actual['fecha_venta'];
            $venta['cobrador'] = $actual['cod_cobradorFK'];
            $venta['comision'] = $actual['comision'];
        } else {
            list($id, $numero) = cm_venta_insertar($db, $venta);
        }

        $total = cm_venta_guardar_detalles($db, $id, $venta, $filas);
        $respuesta = array('1' => 'exito', '2' => number_format($total, 0, ',', '.'), '3' => $id, '4' => $numero);
        if ($pago !== null) {
            $respuesta['pago'] = cm_venta_cobrar($db, $id, $venta, $total, $pago);
        } elseif ($credito !== null) {
            // La entrega se configura con el plan; el flujo previo decide después si se cobra.
            $respuesta['credito'] = cm_credito_crear_plan_venta($db, $id, $credito);
        } elseif ($venta['tipo'] === 'CONTADO') {
            cm_venta_crear_cuota_contado($db, $id, $venta['fecha'], $total);
        }
        return $respuesta;
    }, 'venta', $clave, $usuario, $datos);
}

function cm_venta_cabecera_guardar($usuario, array $datos, $operacion)
{
    $datos['comisioncobrador'] = isset($datos['comision']) ? $datos['comision'] : '';
    $venta = cm_venta_cabecera($datos, $usuario);
    $id = cm_venta_id($datos, 'cod_venta', 'la venta', $operacion === 'nuevo');

    return cm_operacion_atomica(function ($db) use ($venta, $id, $operacion) {
        if ($operacion === 'nuevo') {
            list($id) = cm_venta_insertar($db, $venta);
        } else {
            $anterior = cm_venta_fila($db, 'SELECT codnrofactura FROM venta WHERE cod_venta=? FOR UPDATE', array($id));
            if (!$anterior) {
                throw new DomainException('La venta seleccionada no existe.');
            }
            list($numero, $punto, $codNumero) = cm_venta_numeracion($db, $venta, $id);
            if ($venta['numero'] !== '') {
                $codNumero = $anterior['codnrofactura'];
            }
            cm_venta_ejecutar($db, 'UPDATE venta SET codnrofactura=?,idGaranteFk=?,fecha_venta=?,cod_usuarioFK=?,cod_clienteFK=?,num_factura=?,cod_cobradorFK=?,TipoVenta=?,TipoPago=?,Vendedor1=?,Vendedor2=?,comision=?,cod_local=?,tipo_comprobante=?,puntoexpedicion=? WHERE cod_venta=?',
                array($codNumero, $venta['garante'], $venta['fecha'], $venta['usuario'], $venta['cliente'], $numero,
                      $venta['cobrador'], $venta['tipo'], $venta['forma'], $venta['vendedor1'], $venta['vendedor2'] ?: '',
                      $venta['comision'], $venta['local'], $venta['comprobante'], $punto, $id));
        }
        return array('1' => 'exito', '2' => $id);
    }, 'venta_cabecera');
}

function cm_venta_responder_seguro(callable $operacion)
{
    try {
        $respuesta = $operacion();
    } catch (DomainException $error) {
        $respuesta = array('1' => 'camposvacio', 'mensaje' => $error->getMessage());
    } catch (Throwable $error) {
        error_log('Casa Maric venta: ' . get_class($error) . ' (' . $error->getCode() . ')');
        $respuesta = array('1' => 'error', 'mensaje' => 'No se pudo confirmar la venta. Revise antes de reintentar.');
    }
    echo json_encode($respuesta);
    exit;
}
