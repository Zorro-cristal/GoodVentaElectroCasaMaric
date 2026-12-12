<?php
require_once __DIR__ . '/pago_operacion.php';

function cm_pago_es_operacion($operacion)
{
    return in_array($operacion, array(
        'nuevo', 'cargarpago', 'pagocontado', 'cargartipospagosventas',
        'cargartipospagoscredito', 'cargaropcionpagoparcial'
    ), true);
}

function cm_pago_post($campo)
{
    return isset($_POST[$campo]) ? $_POST[$campo] : null;
}

function cm_pago_importe($campo, $porDefecto = null)
{
    $monto = (float) cm_operacion_importe_local(cm_pago_post($campo), $porDefecto);
    if ($monto < 0 || $monto > 2147483647) {
        throw new DomainException('Ingresá un importe de pago entre cero y el máximo permitido.');
    }
    return $monto;
}

function cm_pago_fecha($valor)
{
    $fecha = cm_operacion_texto($valor);
    $validada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if (!$validada || $validada->format('Y-m-d') !== $fecha) {
        throw new DomainException('Ingresá una fecha de pago válida.');
    }
    return $fecha;
}

function cm_pago_opcion_ticket($valor)
{
    return in_array(strtolower(cm_operacion_texto($valor)), array('1', 'true', 'si', 'sí'), true);
}

function cm_pago_validar_venta($db, $ventaId, $creditoId)
{
    $stmt = cm_operacion_sql($db, 'SELECT cod_venta FROM venta WHERE cod_venta=? FOR UPDATE', 'i', array($ventaId));
    if (!$stmt->get_result()->fetch_row()) {
        cm_operacion_responder(array('1' => 'VENTA_NO_ENCONTRADA'));
    }
    $stmt->close();
    if ($creditoId !== null) {
        $stmt = cm_operacion_sql($db, 'SELECT idcredito FROM credito WHERE idcredito=? AND cod_venta=? FOR UPDATE',
            'ii', array($creditoId, $ventaId));
        if (!$stmt->get_result()->fetch_row()) {
            throw new DomainException('La cuota seleccionada no corresponde a esta venta.');
        }
        $stmt->close();
    }
}

function cm_pago_sin_contado_previo($db, $ventaId)
{
    $stmt = cm_operacion_sql($db, "SELECT idPago FROM pago
        WHERE cod_venta_fk=? AND tipo='Pago Cuota' LIMIT 1", 'i', array($ventaId));
    if ($stmt->get_result()->fetch_row()) {
        throw new DomainException('La venta ya tiene un pago registrado. Consultá el comprobante.');
    }
    $stmt->close();
}

function cm_pago_validar_total_contado($db, $ventaId, array $medios, $descuento)
{
    $stmt = cm_operacion_sql($db, "SELECT idcredito, Monto, descuento FROM credito
        WHERE cod_venta=? AND plazo='Contado' ORDER BY idcredito LIMIT 1 FOR UPDATE", 'i', array($ventaId));
    $credito = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$credito) {
        throw new DomainException('La venta no tiene una cuota de contado disponible.');
    }

    $descuentoGuardado = (int) $credito['descuento'];
    $descuento = (int) round($descuento);
    if ($descuentoGuardado > 0 && $descuento > 0 && $descuento !== $descuentoGuardado) {
        throw new DomainException('El descuento ingresado no coincide con el que ya figura en la venta.');
    }
    $totalPendiente = (int) $credito['Monto'] - max($descuentoGuardado, $descuento);
    $totalMedios = 0;
    foreach ($medios as $medio) {
        $totalMedios += (int) round($medio['monto']);
    }
    if ($totalPendiente <= 0 || $totalMedios !== $totalPendiente) {
        throw new DomainException('La suma de los medios de pago debe cubrir el importe pendiente de contado.');
    }
    if ($descuento > 0 && $descuentoGuardado === 0) {
        cm_operacion_sql($db, 'UPDATE credito SET descuento=? WHERE idcredito=?', 'ii',
            array($descuento, (int) $credito['idcredito']))->close();
        cm_operacion_sql($db, 'UPDATE venta SET descuento=descuento+? WHERE cod_venta=?', 'ii',
            array($descuento, $ventaId))->close();
    }
    return $totalMedios;
}

function cm_pago_medios_del_formulario($db, $operacion)
{
    $medios = array();
    if (in_array($operacion, array('cargartipospagosventas', 'cargartipospagoscredito', 'cargaropcionpagoparcial'), true)) {
        $cantidad = cm_operacion_entero(cm_pago_post('totalregistro'));
        for ($fila = 1; $fila <= $cantidad; $fila++) {
            $pagoId = cm_operacion_entero(cm_pago_post('idtipopago' . $fila));
            $metodo = cm_pago_metodo($db, $pagoId);
            $monto = cm_pago_importe('monto' . $fila);
            $deposito = array();
            if (strcasecmp(trim($metodo['datos']), 'SI') === 0) {
                $deposito = array(
                    'motivo' => utf8_decode(cm_operacion_texto(cm_pago_post('MotivoDeposito' . $fila))),
                    'cuenta' => utf8_decode(cm_operacion_texto(cm_pago_post('nroCuentaDeposito' . $fila))),
                    'banco' => utf8_decode(cm_operacion_texto(cm_pago_post('BancoDeposito' . $fila))),
                    'boleta' => utf8_decode(cm_operacion_texto(cm_pago_post('NroBoletaDeposito' . $fila))),
                    'local' => cm_operacion_entero(cm_pago_post('cod_local')),
                );
                if (strlen($deposito['cuenta']) > 45 || strlen($deposito['banco']) > 75 || strlen($deposito['boleta']) > 45) {
                    throw new DomainException('Los datos del depósito superan la longitud permitida.');
                }
            }
            $medios[] = array('id' => $pagoId, 'nombre' => $metodo['nombre'], 'monto' => $monto, 'deposito' => $deposito);
        }
    } else {
        $montoCampo = array('nuevo' => 'MontoCobrado', 'cargarpago' => 'Monto', 'pagocontado' => 'monto');
        $efectivo = cm_pago_importe($montoCampo[$operacion], 0);
        $tarjeta = cm_pago_importe($operacion === 'pagocontado' ? 'montotarjerta' : 'MontoTarjeta', 0);
        if ($efectivo > 0) {
            $medios[] = array('id' => 1, 'nombre' => 'Efectivo', 'monto' => $efectivo, 'deposito' => array());
        }
        if ($tarjeta > 0) {
            $tarjetaId = cm_pago_id_tarjeta($db);
            $metodo = cm_pago_metodo($db, $tarjetaId);
            $medios[] = array('id' => $tarjetaId, 'nombre' => $metodo['nombre'], 'monto' => $tarjeta, 'deposito' => array());
        }
    }
    if (!$medios) {
        throw new DomainException('Ingresá un importe de pago mayor a cero.');
    }
    foreach ($medios as $medio) {
        if ($medio['monto'] <= 0) {
            throw new DomainException('Cada medio de pago debe tener un importe mayor a cero.');
        }
    }
    return $medios;
}

function cm_pago_procesar_peticion($db, $operacion)
{
    $contado = in_array($operacion, array('pagocontado', 'cargartipospagosventas'), true);
    $cuota = in_array($operacion, array('nuevo', 'cargartipospagoscredito'), true);
    $ventaId = cm_operacion_entero(cm_pago_post($operacion === 'cargartipospagosventas' ? 'idventa_fk' : 'cod_venta'));
    $caja = cm_pago_codigo_caja(cm_pago_post('codcaja'));
    $apertura = cm_pago_codigo_caja(cm_pago_post('codApertura'));
    $recibo = cm_pago_formato_recibo(cm_pago_post('nrofactura'));
    $ticket = cm_pago_opcion_ticket(cm_pago_post('imprimirOpcion'));
    $medios = cm_pago_medios_del_formulario($db, $operacion);
    $fecha = $contado ? null : cm_pago_fecha(cm_pago_post('Fecha'));
    $cobrador = $contado ? null : cm_operacion_entero(cm_pago_post('cod_cobradorFK'));
    $credito = $cuota ? cm_operacion_entero(cm_pago_post('cod_creditoFK')) : null;
    $mora = cm_operacion_entero(cm_pago_post('cod_ClienteFKMora'), 0);
    $totalCuota = $cuota ? cm_pago_importe('totalDeudaCuota') : 0;
    $restoInteres = cm_pago_importe('totalInteres', 0);
    $descuento = cm_pago_importe($operacion === 'cargarpago' || $operacion === 'cargaropcionpagoparcial' ? 'Descuento' : 'descuento', 0);
    $cargo = cm_pago_importe('CargoAdministrativo', 0);
    $controlFecha = cm_operacion_texto(cm_pago_post('controlfecha'));
    cm_pago_validar_venta($db, $ventaId, $credito);
    $totalContado = null;
    if ($contado) {
        cm_pago_sin_contado_previo($db, $ventaId);
        $totalContado = cm_pago_validar_total_contado($db, $ventaId, $medios, $descuento);
    }
    if ($recibo === '') {
        $recibo = cm_pago_siguiente_recibo($db);
    }

    $interesesPendientes = !$contado && !$cuota && count($medios) > 1
        ? obtenerInteresesPendientesCreditoVenta($ventaId)
        : null;
    $restantes = count($medios);
    foreach ($medios as $medio) {
        $restantes--;
        if ($medio['deposito']) {
            $deposito = $medio['deposito'];
            InsertarPagoEgreso($medio['monto'], $deposito['motivo'], $deposito['local'], $caja, $apertura,
                $deposito['boleta'], $deposito['banco'], $deposito['cuenta'], $ventaId, $recibo);
        }
        if ($contado) {
            abmcontado($ventaId, $descuento, $medio['monto'], 0, $caja, $apertura,
                $medio['id'], $restantes, count($medios), '', $recibo, $medio['nombre'], $totalContado);
        } elseif ($cuota) {
            $pagadoInteres = abm($cargo, $caja, $apertura, $credito, $fecha, $cobrador, $ventaId, $totalCuota,
                $restoInteres, $medio['monto'], 0, $descuento, $recibo, $operacion,
                $medio['id'], $restantes, $mora, $ticket, $medio['nombre']);
            $restoInteres = max(0, $restoInteres - $pagadoInteres);
        } else {
            cargarpagos($cargo, $medio['monto'], 0, $descuento, $fecha, $cobrador, $ventaId, $controlFecha,
                $recibo, $caja, $apertura, $medio['id'], $restantes, $mora, $ticket,
                $interesesPendientes, $medio['nombre']);
        }
        $descuento = 0;
        $cargo = 0;
    }
}
