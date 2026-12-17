<?php
// El llamador abre y confirma la transaccion que incluye ambos registros.
function cmPrepararStock($mysqli, $sql)
{
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar el movimiento de stock.');
    }
    return $stmt;
}

function cmEjecutarStock($stmt)
{
    if (!$stmt->execute()) {
        throw new RuntimeException('No se pudo ejecutar el movimiento de stock.');
    }
}

function cmEnteroPositivoStock($valor, $campo)
{
    if (is_float($valor) && $valor > 0 && $valor <= 2147483647 && floor($valor) === $valor) {
        return (int)$valor;
    }
    if (is_string($valor) || is_int($valor)) {
        $numero = ltrim((string)$valor, '0');
        if (preg_match('/^[0-9]{1,10}$/D', $numero) &&
            (strlen($numero) < 10 || strcmp($numero, '2147483647') <= 0)) {
            return (int)$numero;
        }
    }
    throw new InvalidArgumentException($campo . ' debe ser un entero positivo de hasta 2147483647.');
}

function cmRegistrarMovimientoStock($mysqli, $codigoProducto, $codigoLocal, $cantidad, $tipo, $motivo, $usuario, $concepto)
{
    if (!is_string($codigoProducto) || trim($codigoProducto) === '' ||
        !preg_match('/\A[\x{0000}-\x{FFFF}]{1,45}\z/u', $codigoProducto)) {
        throw new InvalidArgumentException('El codigo del producto es invalido.');
    }
    if ($tipo !== 'Sumar' && $tipo !== 'Restar') {
        throw new InvalidArgumentException('Seleccione Sumar o Restar.');
    }
    $codigoLocal = cmEnteroPositivoStock($codigoLocal, 'El local');
    $cantidad = cmEnteroPositivoStock($cantidad, 'La cantidad');
    $motivo = cmEnteroPositivoStock($motivo, 'El motivo');
    $usuario = cmEnteroPositivoStock($usuario, 'El usuario');

    $sql = 'SELECT p.cod_producto, s.idstocklocales
            FROM producto p
            JOIN stocklocales s ON s.cod_productofk = p.cod_producto
            JOIN local l ON l.cod_local = s.cod_localfk
            WHERE p.cod_producto = ? AND s.cod_localfk = ?
            LIMIT 2 LOCK IN SHARE MODE';
    $stmt = cmPrepararStock($mysqli, $sql);
    $stmt->bind_param('si', $codigoProducto, $codigoLocal);
    cmEjecutarStock($stmt);
    $stmt->store_result();
    if ($stmt->num_rows != 1) {
        $mensaje = $stmt->num_rows == 0
            ? 'El producto no tiene una relacion de stock con el local indicado.'
            : 'El producto tiene mas de una relacion de stock con el local indicado.';
        $stmt->close();
        throw new RuntimeException($mensaje);
    }
    $stmt->bind_result($codigoCatalogo, $idStockLocales);
    if (!$stmt->fetch()) {
        $stmt->close();
        throw new RuntimeException('No se pudo leer el producto y su local.');
    }
    $stmt->close();

    $ahora = new DateTime('now', new DateTimeZone('America/Asuncion'));
    $fecha = $ahora->format('Y-m-d');
    $fechaHora = $ahora->format('Y-m-d H:i:s');
    $sql = "INSERT INTO movimiento_stock
            (cod_user_insert, fecha, cod_productoFK, idmotivo_movimiento_stockFK, cantidad, tipo, estado, cod_localFK)
            VALUES (?, ?, ?, ?, ?, ?, 'Activo', ?)";
    $stmt = cmPrepararStock($mysqli, $sql);
    $stmt->bind_param('issiisi', $usuario, $fecha, $codigoCatalogo, $motivo, $cantidad, $tipo, $codigoLocal);
    cmEjecutarStock($stmt);
    $stmt->close();

    $operacion = $tipo === 'Sumar' ? 'SUMA' : 'RESTA';
    $unidades = $tipo === 'Sumar' ? $cantidad : -$cantidad;
    $sql = 'INSERT INTO stock_producto (tipo, operacion, entero, user_insert, fecha_hora, cod_stocklocalesFK)
            VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = cmPrepararStock($mysqli, $sql);
    $stmt->bind_param('ssiisi', $concepto, $operacion, $unidades, $usuario, $fechaHora, $idStockLocales);
    cmEjecutarStock($stmt);
    $stmt->close();
}
