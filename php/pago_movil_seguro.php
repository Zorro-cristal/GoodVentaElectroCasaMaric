<?php

require_once __DIR__ . '/../php_system/operacion_segura.php';

function cm_pago_movil_conectar()
{
    return isset($GLOBALS['cm_operacion_db']) ? $GLOBALS['cm_operacion_db'] : conectar_al_servidor();
}

function cm_pago_movil_monto($valor, $porDefecto = null)
{
    $monto = cm_operacion_importe_local($valor, $porDefecto);
    if ($monto < 0 || $monto > 2147483647 || floor($monto) != $monto) {
        throw new DomainException('Ingresá un importe válido en guaraníes.');
    }
    return (int) $monto;
}

function cm_pago_movil_texto($valor, $limite)
{
    $texto = cm_operacion_texto($valor);
    if (preg_match('/^.{0,' . $limite . '}$/uDs', $texto) !== 1) {
        throw new DomainException('Verificá el largo y los caracteres de los datos del pago.');
    }
    return utf8_decode($texto);
}

function cm_pago_movil_fecha($valor)
{
    $fecha = cm_operacion_texto($valor);
    if ($fecha === '') {
        return date('Y-m-d');
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $partes)
        || !checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
        throw new DomainException('Ingresá una fecha de pago válida.');
    }
    return $fecha;
}

function cm_pago_movil_acumulado($monto = 0)
{
    static $total = 0;
    $total += $monto;
    return $total;
}

function cm_pago_movil_coordenada($valor, $limite)
{
    $coordenada = cm_operacion_texto($valor);
    if ($coordenada === '') {
        return 0;
    }
    if (!preg_match('/^-?[0-9]{1,3}(?:\.[0-9]{1,17})?$/D', $coordenada) || abs((float) $coordenada) > $limite) {
        throw new DomainException('Verificá los datos de ubicación.');
    }
    return (float) $coordenada;
}

function cm_pago_movil_insertar($db, $credito, $monto, $fecha, $cobrador, $venta, $recibo, $tipo,
    $apertura, $medio, $cuenta = '', $banco = '', $boleta = '', $lat = 0, $lot = 0, $descripcion = '')
{
    if ($monto <= 0 || floor($monto) != $monto) {
        throw new DomainException('El importe del pago debe ser mayor que cero.');
    }
    $stmt = cm_operacion_sql($db,
        "INSERT INTO pago (
            cod_creditoFK, Monto, Fecha, cod_cobradorFK, cod_venta_fk, comision, nrofactura, tipo,
            codAperturaApp, cod_tipoPagoFK, nrocuenta, banco, nroboleta, cod_moracliente, cod_tareaCobadorFK,
            lat, lot, titulocuota, codApertura, codCaja, descripcion, condi, desde
        )
        SELECT c.idcredito, ?, ?, ?, v.cod_venta, v.comision, ?, ?, ?, ?, ?, ?, ?,
            IFNULL(cli.cod_tipomora,0), c.cod_tareaFK, ?, ?, '', '', '', LEFT(?,45), '', ''
          FROM credito c INNER JOIN venta v ON v.cod_venta = c.cod_venta
          LEFT JOIN cliente cli ON cli.cod_cliente = v.cod_clienteFK
         WHERE c.idcredito = ? AND v.cod_venta = ?",
        'isisssisssddsii',
        array($monto, $fecha, $cobrador, $recibo, $tipo, $apertura, $medio, $cuenta, $banco, $boleta,
            $lat, $lot, $descripcion, $credito, $venta)
    );
    if ($stmt->affected_rows !== 1) {
        $stmt->close();
        throw new DomainException('La cuota seleccionada no corresponde a esta venta.');
    }
    $stmt->close();
    cm_pago_movil_acumulado((int) $monto);
}

function cm_pago_movil_despachar($db, $operacion, $usuario, array $datos)
{
    $usuario = cm_operacion_entero($usuario);
    $venta = cm_operacion_entero($datos['cod_venta'] ?? '');
    $cuotaIndividual = $operacion === 'nuevo' || $operacion === 'nuevo_tipo_pago';
    $credito = $cuotaIndividual ? cm_operacion_entero($datos['cod_creditoFK'] ?? '') : 0;
    $fecha = cm_pago_movil_fecha($datos[$cuotaIndividual ? 'Fecha' : 'fecha'] ?? '');
    $monto = cm_pago_movil_monto($datos['Monto'] ?? '');
    $cargo = cm_pago_movil_monto($datos['CargoAdministrativo'] ?? '', 0);
    $interes = $cuotaIndividual ? cm_pago_movil_monto($datos['totalInteres'] ?? '', 0) : 0;
    $recibo = cm_pago_movil_texto($datos['nrorecibo'] ?? '', 14);
    $apertura = cm_pago_movil_texto($datos['codAperturaApp'] ?? '', 45);
    $lat = cm_pago_movil_coordenada($datos['lat'] ?? '', 90);
    $lot = cm_pago_movil_coordenada($datos['lot'] ?? '', 180);
    if ($monto <= 0 || $interes > $monto || (!$cuotaIndividual && $cargo > $monto)) {
        throw new DomainException('Verificá el importe y los datos del pago.');
    }
    $medio = cm_operacion_entero($datos['cod_tipoPagoFK'] ?? '', 1);
    if ($operacion !== 'nuevo') {
        $campoMedio = $operacion === 'cargarpagotipo' ? 'cod_tipo' : 'tipo';
        $medio = cm_operacion_entero($datos[$campoMedio] ?? '', $medio);
    }
    if ($medio <= 0) {
        throw new DomainException('Seleccioná el medio de pago.');
    }
    $cuenta = cm_pago_movil_texto($datos['nrocuenta'] ?? '', 75);
    $banco = cm_pago_movil_texto($datos['banco'] ?? '', 45);
    $boleta = cm_pago_movil_texto($datos['nroboleta'] ?? '', 75);

    if ($cuotaIndividual) {
        $res = cm_operacion_sql($db, 'SELECT idcredito FROM credito WHERE idcredito = ? AND cod_venta = ? FOR UPDATE',
            'ii', array($credito, $venta));
    } else {
        $res = cm_operacion_sql($db, 'SELECT cod_venta FROM venta WHERE cod_venta = ? FOR UPDATE', 'i', array($venta));
    }
    $existe = $res->get_result()->fetch_row();
    $res->close();
    if (!$existe) {
        throw new DomainException('La venta o la cuota seleccionada no existe.');
    }

    $anterior = cm_pago_movil_acumulado();
    $respuesta = cm_operacion_llamar(function () use ($operacion, $cuotaIndividual, $credito, $venta, $monto,
        $fecha, $usuario, $recibo, $apertura, $medio, $cuenta, $banco, $boleta, $cargo, $interes, $lat, $lot) {
        if ($cuotaIndividual) {
            if ($operacion === 'nuevo') {
                insertarpago($medio, $apertura, $credito, $monto, $fecha, $usuario, $venta, 0, $interes,
                    '', $recibo, $lot, $lat, 0, $operacion, $cargo);
            } else {
                insertarpago_tipo($apertura, $credito, $monto, $fecha, $usuario, $venta, 0, $interes,
                    '', $recibo, $lot, $lat, $medio, $cuenta, $banco, $boleta, 0, $operacion, $cargo);
            }
        } elseif ($operacion === 'cargarpagotipo' || $medio !== 1) {
            cargarpagotipo($medio, $apertura, $monto, $fecha, $usuario, $venta, '1', $lot, $lat,
                $recibo, $medio, $cuenta, $banco, $boleta, $cargo);
        } else {
            cargarpagos($medio, $apertura, $monto, $fecha, $usuario, $venta, '1', $lot, $lat,
                $recibo, $medio, $cuenta, $banco, $boleta, $cargo, 0);
        }
    }, $db);
    $esperado = $cuotaIndividual ? $monto + $cargo : $monto;
    if ($respuesta['1'] === 'exito' && cm_pago_movil_acumulado() - $anterior !== $esperado) {
        throw new DomainException('El importe supera el saldo disponible para este pago. Actualizá la cuenta.');
    }
    return $respuesta;
}
