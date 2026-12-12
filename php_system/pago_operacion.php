<?php
require_once __DIR__ . '/operacion_segura.php';

function cm_pago_codigo_caja($valor)
{
    $codigo = cm_operacion_texto($valor);
    if ($codigo === '' || strlen($codigo) > 45) {
        throw new DomainException('Seleccioná una caja y una apertura válidas.');
    }
    return $codigo;
}

function cm_pago_formato_recibo($valor)
{
    $numero = utf8_decode(cm_operacion_texto($valor));
    if (strlen($numero) > 14) {
        throw new DomainException('El número de recibo admite hasta 14 caracteres.');
    }
    return $numero;
}

function cm_pago_siguiente_recibo($db)
{
    // La operación de venta o pago conserva el bloqueo compartido hasta confirmar.
    $result = $db->query(
        "SELECT nrofactura FROM pago WHERE nrofactura REGEXP '^[0-9]{7}$' ORDER BY idPago DESC LIMIT 1"
    );
    if (!$result) {
        throw new RuntimeException('No se pudo consultar el último recibo.');
    }
    $ultimo = $result->fetch_row();
    $numero = $ultimo ? (int) $ultimo[0] + 1 : 1;
    return str_pad((string) $numero, 7, '0', STR_PAD_LEFT);
}

function cm_pago_descripcion($tipo, $factura)
{
    $factura = utf8_decode($factura);
    $labels = array(
        'Pago Cuota' => array('Pago de cuotas, Factura Nro: ', 'Pago de cuotas '),
        'Interes' => array('Pago de intereses, Factura Nro: ', 'Pago de intereses '),
        'CARGO ADMINISTRATIVO' => array('Pago de Cargo Administrativo, Factura Nro: ', 'Cargo administrativo '),
    );
    $label = $labels[$tipo];
    if (strlen($label[0] . $factura) + 2 <= 45) {
        return $label[0] . '*' . $factura . '*';
    }
    return $label[1] . '*' . substr($factura, - (45 - strlen($label[1]) - 2)) . '*';
}

function cm_pago_cantidad($sumar = false)
{
    static $cantidad = 0;
    if ($sumar) {
        $cantidad++;
    }
    return $cantidad;
}

function cm_pago_insertar($db, $creditoId, $monto, $fecha, $cobradorId, $ventaId, $comision,
    $recibo, $tipo, $medio, $caja, $apertura, $descripcion, $tipoPago, $mora, $tarea)
{
    if (round($monto) <= 0 || $monto > 2147483647 || $creditoId <= 0 || $cobradorId <= 0 || $ventaId <= 0) {
        throw new DomainException('El monto y las referencias del pago deben ser válidos.');
    }
    $stmt = $db->prepare(
        "INSERT INTO pago (
            cod_creditoFK,Monto,Fecha,cod_cobradorFK,cod_venta_fk,comision,nrofactura,
            tipo,tipopago,codCaja,codApertura,descripcion,cod_tipoPagoFK,cod_moracliente,
            cod_tareaCobadorFK,lat,lot,titulocuota,condi,desde
        ) VALUES (?,?,COALESCE(?,CURRENT_DATE()),?,?,?,?,?,?,?,?,?,?,?,?,0,0,'','','')"
    );
    if (!$stmt || !$stmt->bind_param('idsssdssssssiii', $creditoId, $monto, $fecha, $cobradorId, $ventaId,
        $comision, $recibo, $tipo, $medio, $caja, $apertura, $descripcion, $tipoPago, $mora, $tarea)
        || !$stmt->execute() || $stmt->affected_rows !== 1) {
        throw new RuntimeException('No se registró el pago.');
    }
    cm_pago_cantidad(true);
}

function cm_pago_metodo($db, $id)
{
    $stmt = $db->prepare("SELECT nombre, datos FROM tipopago WHERE cod_tipoPago=? AND estado='Activo'");
    if (!$stmt || !$stmt->bind_param('i', $id) || !$stmt->execute()) {
        throw new RuntimeException('No se pudo verificar el medio de pago.');
    }
    $metodo = $stmt->get_result()->fetch_assoc();
    if (!$metodo) {
        throw new DomainException('Seleccioná un medio de pago activo.');
    }
    return $metodo;
}

function cm_pago_id_tarjeta($db)
{
    $result = $db->query("SELECT cod_tipoPago FROM tipopago WHERE estado='Activo' AND nombre LIKE 'Tarjeta%' ORDER BY cod_tipoPago LIMIT 1");
    if (!$result) {
        throw new RuntimeException('No se pudo consultar el medio de pago.');
    }
    $fila = $result->fetch_row();
    if (!$fila) {
        throw new DomainException('Para cobrar con tarjeta, seleccioná un medio de pago habilitado.');
    }
    return (int) $fila[0];
}

function cm_pago_venta_contado($db, $ventaId, array $pago, array $venta)
{
    $creditoId = isset($venta['credito_id']) ? (int) $venta['credito_id'] : 0;
    if (!$creditoId) {
        $stmt = $db->prepare("SELECT idcredito FROM credito WHERE cod_venta=? AND plazo='Contado' ORDER BY idcredito LIMIT 1");
        if (!$stmt || !$stmt->bind_param('i', $ventaId) || !$stmt->execute()) {
            throw new RuntimeException('No se pudo consultar el crédito de contado.');
        }
        $fila = $stmt->get_result()->fetch_row();
        if (!$fila) {
            throw new DomainException('La venta no tiene una cuota de contado disponible.');
        }
        $creditoId = (int) $fila[0];
    }

    $recibo = cm_operacion_texto(isset($pago['nro_recibo']) ? $pago['nro_recibo'] : '');
    if (strlen($recibo) > 14) {
        throw new DomainException('El número de recibo admite hasta 14 caracteres.');
    }
    if ($recibo === '') {
        $recibo = cm_pago_siguiente_recibo($db);
    }
    $medio = isset($pago['metodo']) ? $pago['metodo'] : 'Efectivo';
    cm_pago_insertar($db, $creditoId, $pago['monto'], null, $venta['cod_cobrador'], $ventaId,
        $venta['comision'], $recibo, 'Pago Cuota', $medio, cm_pago_codigo_caja($pago['cod_caja']),
        cm_pago_codigo_caja($pago['cod_apertura']), 'ventas', $pago['cod_tipo_pago'], null, null);
    return $recibo;
}

function cm_pago_insertar_credito($db, $creditoId, $monto, $fecha, $cobradorId, $ventaId, $recibo,
    $tipo, $medio, $caja, $apertura, $factura, $tipoPago, $clienteMora)
{
    $stmt = cm_operacion_sql(
        $db,
        'SELECT v.comision, c.cod_tareaFK, COALESCE(cli.cod_tipomora,0) AS mora
          FROM credito c INNER JOIN venta v ON v.cod_venta=c.cod_venta
          LEFT JOIN cliente cli ON cli.cod_cliente=?
          WHERE c.idcredito=? AND v.cod_venta=?',
        'iii',
        array($clienteMora, $creditoId, $ventaId)
    );
    $credito = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$credito) {
        throw new DomainException('La cuota seleccionada no corresponde a esta venta.');
    }
    cm_pago_insertar($db, $creditoId, $monto, $fecha, $cobradorId, $ventaId, $credito['comision'],
        $recibo, $tipo, $medio, $caja, $apertura, cm_pago_descripcion($tipo, $factura),
        $tipoPago, $credito['mora'], $credito['cod_tareaFK']);
}

function cm_pago_insertar_deposito($db, $monto, array $deposito, $caja, $apertura, $usuario, $recibo)
{
    foreach (array('cuenta' => 45, 'banco' => 75, 'boleta' => 45) as $campo => $maximo) {
        if (strlen($deposito[$campo]) > $maximo) {
            throw new DomainException('Los datos del depósito superan la longitud permitida.');
        }
    }
    $motivo = trim($deposito['motivo']);
    if ($recibo !== '') {
        $referencia = 'COMP. PAGO: ' . $recibo;
        if (stripos($motivo, $referencia) === false) {
            $motivo .= ($motivo === '' ? '' : ' | ') . $referencia;
        }
    }
    cm_operacion_sql(
        $db,
        "INSERT INTO gastos (arreglo,monto,motivo,fecha,estado,cod_usuario,personales,cod_local,tipo,
             codCaja,codApertura,nroboleta,banco,nrocuenta,url,cod_categoriaGastoFK)
         VALUES ('DEPOSITO',?,?,CURRENT_DATE(),'Activo',?,'',?,'Deposito',?,?,?,?,?,'',0)",
        'dsiisssss',
        array(round($monto), substr($motivo, 0, 150), $usuario, $deposito['local'], $caja, $apertura,
            $deposito['boleta'], $deposito['banco'], $deposito['cuenta'])
    )->close();
}

function cm_pago_venta_contado_grupo($db, $ventaId, array $pago, array $venta)
{
    $recibo = cm_pago_siguiente_recibo($db);
    $caja = cm_pago_codigo_caja($pago['cod_caja']);
    $apertura = cm_pago_codigo_caja($pago['cod_apertura']);
    $filas = isset($pago['metodos']) ? $pago['metodos'] : array();
    if (!is_array($filas)) {
        throw new DomainException('Seleccioná un medio de pago.');
    }
    if (!$filas) {
        $efectivo = (float) cm_operacion_importe_local(isset($pago['monto']) ? $pago['monto'] : null, 0);
        $vuelto = (float) cm_operacion_importe_local(isset($pago['vuelto']) ? $pago['vuelto'] : null, 0);
        $tarjeta = (float) cm_operacion_importe_local(isset($pago['monto_tarjeta']) ? $pago['monto_tarjeta'] : null, 0);
        if ($efectivo < 0 || $vuelto < 0 || $tarjeta < 0 || $vuelto > $efectivo) {
            throw new DomainException('Revisá el importe y el vuelto de la venta.');
        }
        if ($efectivo > $vuelto) {
            $filas[] = array('cod_tipo_pago' => 1, 'monto' => (string) ($efectivo - $vuelto));
        }
        if ($tarjeta > 0) {
            $filas[] = array('cod_tipo_pago' => cm_pago_id_tarjeta($db), 'monto' => (string) $tarjeta);
        }
        $importeCanonico = true;
    } else {
        $importeCanonico = false;
    }
    if (!$filas) {
        throw new DomainException('Ingresá un pago mayor a cero para finalizar la venta.');
    }
    $confirmados = array();
    $totalPagado = 0;
    foreach ($filas as $fila) {
        if (!is_array($fila) || !isset($fila['cod_tipo_pago'], $fila['monto'])) {
            throw new DomainException('Seleccioná un medio de pago e ingresá el importe.');
        }
        $pagado = (float) ($importeCanonico ? cm_operacion_decimal($fila['monto']) : cm_operacion_importe_local($fila['monto']));
        if (round($pagado) <= 0 || $pagado > 2147483647) {
            throw new DomainException('Cada medio de pago debe tener un importe válido mayor a cero.');
        }
        $tipoPago = cm_operacion_entero($fila['cod_tipo_pago']);
        $metodo = cm_pago_metodo($db, $tipoPago);
        $confirmado = array(
            'monto' => $pagado, 'cod_tipo_pago' => $tipoPago, 'cod_caja' => $caja,
            'cod_apertura' => $apertura, 'nro_recibo' => $recibo, 'metodo' => $metodo['nombre']
        );
        if (strcasecmp(trim($metodo['datos']), 'SI') === 0) {
            $deposito = array('local' => cm_operacion_entero($pago['cod_local']));
            foreach (array('motivo' => 'motivo_deposito', 'cuenta' => 'nro_cuenta', 'banco' => 'banco', 'boleta' => 'nro_boleta') as $nombre => $campo) {
                $deposito[$nombre] = utf8_decode(cm_operacion_texto(isset($fila[$campo]) ? $fila[$campo] : ''));
            }
            $confirmado['deposito'] = $deposito;
        }
        $confirmados[] = $confirmado;
        $totalPagado += round($pagado);
    }
    if (isset($venta['total_neto']) && $totalPagado !== round((float) $venta['total_neto'])) {
        throw new DomainException('La suma de los medios de pago debe cubrir el total de la venta.');
    }
    foreach ($confirmados as $confirmado) {
        cm_pago_venta_contado($db, $ventaId, $confirmado, $venta);
        if (isset($confirmado['deposito'])) {
            cm_pago_insertar_deposito($db, $confirmado['monto'], $confirmado['deposito'], $caja, $apertura,
                cm_operacion_entero(isset($venta['usuario_id']) ? $venta['usuario_id'] : null), $recibo);
        }
    }
    return $recibo;
}
