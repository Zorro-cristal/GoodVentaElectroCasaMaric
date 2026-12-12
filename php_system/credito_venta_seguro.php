<?php

require_once __DIR__ . '/operacion_segura.php';

/**
 * Rebuild an unpaid credit plan inside the caller's sale transaction.
 * An advance remains pending until the user registers its payment.
 */
function cm_credito_crear_plan_venta(mysqli $db, $codVenta, array $datos, $desdePagos = false)
{
    $codVenta = cm_operacion_entero($codVenta);
    $cantidad = cm_operacion_entero($datos['nroCuota'] ?? '');
    $monto = cm_operacion_importe_local($datos['Monto'] ?? '');
    $entrega = cm_operacion_importe_local($datos['entrega'] ?? '', 0);
    $interes = cm_operacion_importe_local($datos['interes'] ?? '', 0);
    $dias = cm_operacion_decimal($datos['dias'] ?? '', 0);
    $inicio = cm_operacion_texto($datos['iniciopago'] ?? '');
    $periodo = cm_operacion_texto($datos['metodopago'] ?? '');
    $garante = cm_operacion_texto($datos['idGaranteFk'] ?? '');
    if ($cantidad >= 150 || $monto <= 0 || $monto > 2147483647 || floor($monto) != $monto
        || $entrega < 0 || $entrega > 2147483647 || floor($entrega) != $entrega
        || $dias < 0 || $interes < 0
        || !in_array($periodo, array('Mensual', 'Semanal', 'Quincenal'), true)
        || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $inicio, $fecha)
        || !checkdate((int) $fecha[2], (int) $fecha[3], (int) $fecha[1])) {
        throw new DomainException('Verificá la fecha, el importe y las cuotas del crédito.');
    }
    $monto = (int) $monto;
    $entrega = (int) $entrega;

    $stmt = cm_operacion_sql($db, 'SELECT fecha_venta, total_venta - descuento AS saldo, idGaranteFk
                                   FROM venta WHERE cod_venta = ? FOR UPDATE', 'i', array($codVenta));
    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$venta) {
        throw new DomainException('La venta no existe.');
    }
    $saldo = (float) $venta['saldo'];
    if ($saldo <= 0 || $saldo > 2147483647 || floor($saldo) != $saldo || $entrega > $saldo) {
        throw new DomainException('La entrega y las cuotas deben corresponder al saldo de la venta.');
    }
    $pendiente = (int) $saldo - $entrega;
    $garante = $garante === '' ? $venta['idGaranteFk'] : (string) cm_operacion_entero($garante, 0);

    $stmt = cm_operacion_sql($db,
        'SELECT EXISTS(SELECT 1 FROM pago WHERE cod_venta_fk = ?)
             OR EXISTS(SELECT 1 FROM credito c INNER JOIN pago p ON p.cod_creditoFK = c.idcredito
                        WHERE c.cod_venta = ?)
             OR EXISTS(SELECT 1 FROM credito c INNER JOIN regularizacion_historica_cuota r
                                  ON r.idcredito = c.idcredito
                        WHERE c.cod_venta = ? AND r.anulada_en IS NULL
                          AND r.clave_activa = r.clave_regularizacion AND r.credito_activo = r.idcredito
                          AND r.venta_activa = r.cod_venta AND r.importe > 0) AS tiene_pagos',
        'iii', array($codVenta, $codVenta, $codVenta)
    );
    $pagos = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ((int) $pagos['tiene_pagos'] !== 0) {
        throw new DomainException('No se puede reemplazar el plan de una venta que ya tiene pagos.');
    }

    // Compute the complete schedule before replacing any installments.
    $plan = array();
    $cuotas = $cantidad;
    $numeracion = 1;
    if ($entrega > 0) {
        $plazoEntrega = $desdePagos ? '1/' . $cantidad : 'Entrega';
        $plan[] = array($plazoEntrega, $venta['fecha_venta'], $entrega, 'ENTREGA', '0');
        if ($desdePagos) {
            $cuotas--;
            $numeracion++;
        }
    }
    $primeraFecha = strtotime($inicio);
    $diaReferencia = (int) date('d', $primeraFecha);
    $diasMesSiguiente = cm_credito_dias_mes_siguiente($primeraFecha);
    for ($i = 0; $i < $cuotas; $i++) {
        $vencimiento = cm_credito_vencimiento($periodo, $i, $primeraFecha, $diaReferencia,
            $diasMesSiguiente, $desdePagos);
        $capital = !$desdePagos && $i + 1 === $cuotas ? $pendiente : min($pendiente, $monto);
        $plan[] = array(($numeracion + $i) . '/' . $cuotas, $vencimiento, $capital, 'CUOTAS', ' ');
        $pendiente -= $capital;
    }
    if ($desdePagos && $pendiente > 0) {
        $vencimiento = cm_credito_vencimiento($periodo, $cuotas, $primeraFecha, $diaReferencia,
            $diasMesSiguiente, true);
        $plan[] = array(($numeracion + $cuotas) . '/' . ($cuotas + 1), $vencimiento, $pendiente, 'CUOTAS', ' ');
    }

    cm_operacion_sql($db, 'DELETE FROM credito WHERE cod_venta = ?', 'i', array($codVenta))->close();

    $stmt = $db->prepare(
        "INSERT INTO credito
            (plazo, fechapago, cod_venta, Monto, Esado, Nro_recibo, tipo, dias, interes,
             total, totaldeuda, descuento, deudaInteres, totalinteres, condi, desde)
         VALUES (?, ?, ?, ?, 'Pendiente', ?, ?, ?, ?, ?, ?, 0, 0, 0, '', '')"
    );
    $plazo = $fechaPago = $recibo = $tipo = '';
    $capital = $totalDeuda = 0;
    $stmt->bind_param('ssiissddii', $plazo, $fechaPago, $codVenta, $capital, $recibo, $tipo,
        $dias, $interes, $capital, $totalDeuda);
    $ultimaCuota = array('', '', 0);
    $cuotasConCapital = 0;
    foreach ($plan as $fila) {
        list($plazo, $fechaPago, $capital, $tipo, $recibo) = $fila;
        $totalDeuda = !$desdePagos && $tipo === 'ENTREGA' ? $capital : 0;
        $stmt->execute();
        if ($tipo === 'CUOTAS' && $capital > 0) {
            $cuotasConCapital++;
            $ultimaCuota = array($plazo, $fechaPago, $capital);
        }
    }
    $stmt->close();

    cm_operacion_sql($db,
        "UPDATE venta SET TipoPago = ?, TipoVenta = 'CREDITO', idGaranteFk = ? WHERE cod_venta = ?",
        'ssi', array($periodo, $garante, $codVenta)
    )->close();

    if ($desdePagos) {
        return array('1' => 'exito', '2' => null);
    }

    $observacion = $entrega > 0 ? ' *Entrega :' . $entrega . ' Gs.' : '';
    $observacion .= ' *Cuotas: ' . $cantidad . ' X ' . $monto . ' Gs.';
    // Keep existing product descriptions intact when the optional note cannot fit.
    cm_operacion_sql($db,
        "UPDATE detalle_venta
            SET detalleproducto = CONCAT(?, IF(detalleproducto = '', '', CONCAT(' *', detalleproducto)))
          WHERE cod_ventaFK = ?
            AND LEFT(detalleproducto, CHAR_LENGTH(?)) <> ?
            AND CHAR_LENGTH(CONCAT(?, IF(detalleproducto = '', '', CONCAT(' *', detalleproducto)))) <= 150",
        'sisss', array($observacion, $codVenta, $observacion, $observacion, $observacion)
    )->close();

    $resumen = calcularintereses2($codVenta, 0, 0, '2', '2', '2', 'no');
    return array(
        '1' => 'exito',
        '15' => $ultimaCuota[0],
        '16' => $ultimaCuota[1],
        '17' => number_format($entrega, 0, ',', '.'),
        '18' => $cuotasConCapital ? ' ' : '',
        '19' => $cuotasConCapital,
        '20' => $dias,
        '21' => number_format($interes, 2, ',', '.'),
        '22' => $periodo,
        '23' => number_format($ultimaCuota[2], 0, ',', '.'),
        '24' => number_format($resumen[12], 0, ',', '.'),
        '25' => number_format($resumen[4], 0, ',', '.'),
        '26' => $resumen[5],
        '27' => number_format($resumen[3], 0, ',', '.'),
        '28' => $entrega > 0 ? 'Entrega' : '',
    );
}

function cm_credito_dias_mes_siguiente($fecha)
{
    $mesSiguiente = strtotime('first day of next month', $fecha);
    return (int) date('t', $mesSiguiente);
}

function cm_credito_vencimiento($periodo, $indice, $inicio, &$diaReferencia, &$diasMesSiguiente, $desdePagos)
{
    if ($periodo !== 'Mensual') {
        $dias = $periodo === 'Semanal' ? 7 : 15;
        return date('Y-m-d', strtotime('+' . ($indice * $dias) . ' day', $inicio));
    }
    if (!$desdePagos && $indice > 0 && $diasMesSiguiente < $diaReferencia) {
        $anterior = strtotime('+' . ($indice - 1) . ' month', $inicio);
        $fecha = strtotime('+' . $diasMesSiguiente . ' day', $anterior);
    } else {
        $fecha = strtotime('+' . $indice . ' month', $inicio);
    }
    $diaReferencia = (int) date('d', $fecha);
    $diasMesSiguiente = cm_credito_dias_mes_siguiente($fecha);
    return date('Y-m-d', $fecha);
}
