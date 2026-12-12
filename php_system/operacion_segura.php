<?php

final class CMRespuestaOperacion extends RuntimeException
{
    private $respuesta;

    public function __construct(array $respuesta)
    {
        parent::__construct('Respuesta del flujo de Casa Maric');
        $this->respuesta = $respuesta;
    }

    public function datos()
    {
        return $this->respuesta;
    }
}

function cm_operacion_texto($valor)
{
    if ($valor === null) {
        return '';
    }
    if (!is_scalar($valor)) {
        throw new DomainException('El campo debe contener un valor simple.');
    }
    $texto = (string) $valor;
    $limpio = preg_replace('/^[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+$/u', '', $texto);
    return $limpio === null ? trim($texto, " \t\n\r\0\x0B\xA0") : $limpio;
}

function cm_operacion_entero($valor, $porDefecto = null)
{
    $texto = cm_operacion_texto($valor);
    if ($texto === '' && $porDefecto !== null) {
        $texto = (string) $porDefecto;
    }
    if (!preg_match('/^[0-9]+$/D', $texto) || (float) $texto > 2147483647
        || ($porDefecto === null && (int) $texto < 1)) {
        throw new DomainException('Falta seleccionar un dato válido.');
    }
    return (int) $texto;
}

function cm_operacion_decimal($valor, $porDefecto = null)
{
    $texto = cm_operacion_texto($valor);
    if ($texto === '' && $porDefecto !== null) {
        $texto = (string) $porDefecto;
    }
    if (!preg_match('/^-?[0-9]{1,15}(?:\.[0-9]{1,8})?$/D', $texto)) {
        throw new DomainException('Ingresá un importe o una cantidad válida.');
    }
    return $texto;
}

function cm_operacion_importe_local($valor, $porDefecto = null)
{
    $texto = cm_operacion_texto($valor);
    if ($texto === '') {
        return cm_operacion_decimal($texto, $porDefecto);
    }
    $agrupado = '/^(-?[0-9]{1,3}(?:[. \x{00A0}\x{202F}][0-9]{3})+)(?:,([0-9]{1,8}))?$/uD';
    if (preg_match($agrupado, $texto, $partes)) {
        $entero = preg_replace('/[. \x{00A0}\x{202F}]/u', '', $partes[1]);
        return cm_operacion_decimal($entero . (isset($partes[2]) ? '.' . $partes[2] : ''));
    }
    return cm_operacion_decimal(str_replace(',', '.', $texto));
}

function cm_operacion_cerrar($mysqli)
{
    if (!isset($GLOBALS['cm_operacion_db']) || $GLOBALS['cm_operacion_db'] !== $mysqli) {
        mysqli_close($mysqli);
    }
}

function cm_operacion_sql($db, $sql, $tipos = '', array $valores = array())
{
    $stmt = $db->prepare($sql);
    if (!$stmt || ($tipos !== '' && !$stmt->bind_param($tipos, ...$valores)) || !$stmt->execute()) {
        throw new RuntimeException('No se pudo guardar la operación.');
    }
    return $stmt;
}

function cm_operacion_responder(array $respuesta)
{
    if (isset($GLOBALS['cm_operacion_db'])) {
        throw new CMRespuestaOperacion($respuesta);
    }
    echo json_encode($respuesta);
    exit;
}

function cm_operacion_llamar(callable $trabajo, $db)
{
    try {
        $resultado = $trabajo($db);
    } catch (CMRespuestaOperacion $final) {
        $resultado = $final->datos();
    }
    if (!is_array($resultado) || !isset($resultado['1'])) {
        throw new RuntimeException('La operación no devolvió una confirmación válida.');
    }
    return $resultado;
}

function cm_operacion_firma(array $datos)
{
    unset($datos['passu'], $datos['navegador']);
    ksort($datos);
    $json = json_encode($datos);
    if ($json === false) {
        throw new DomainException('La solicitud contiene caracteres no válidos.');
    }
    return hash('sha256', $json);
}

function cm_operacion_atomica(callable $trabajo, $tipo = null, $clave = null, $actor = null, $datos = null)
{
    if (isset($GLOBALS['cm_operacion_db'])) {
        return cm_operacion_llamar($trabajo, $GLOBALS['cm_operacion_db']);
    }

    $db = null;
    $bloqueado = false;
    $iniciada = false;
    $driver = new mysqli_driver();
    $modoAnterior = $driver->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    set_error_handler(function ($nivel, $mensaje) {
        if ($nivel === E_USER_ERROR) {
            throw new RuntimeException('El sistema rechazó una actualización de la operación.');
        }
        return false;
    }, E_USER_ERROR);

    try {
        if ($clave !== null && (!is_string($clave) || !preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $clave)
            || !is_string($tipo) || !preg_match('/^[a-z_]{1,24}$/D', $tipo)
            || !is_scalar($actor) || !is_array($datos))) {
            throw new DomainException('No se pudo identificar la confirmación. Volvé a abrir el formulario.');
        }
        $db = conectar_al_servidor();
        $res = $db->query("SELECT GET_LOCK('goodventa_casamaric_ventas_pagos', 6)");
        $bloqueado = (int) $res->fetch_row()[0] === 1;
        if (!$bloqueado) {
            throw new DomainException('Hay otra operación en curso. Volvé a intentar.');
        }
        if (!$db->begin_transaction()) {
            throw new RuntimeException('No se pudo iniciar la operación.');
        }
        $iniciada = true;
        $GLOBALS['cm_operacion_db'] = $db;

        $respuesta = null;
        $repetida = false;
        if ($clave !== null) {
            $actor = (string) cm_operacion_entero($actor);
            $firma = cm_operacion_firma($datos);
            cm_operacion_sql($db, 'INSERT INTO cm_operaciones_guardadas (tipo, clave, actor, firma)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE clave = clave', 'ssss',
                array($tipo, $clave, $actor, $firma))->close();
            $sentencia = cm_operacion_sql($db, 'SELECT firma, respuesta FROM cm_operaciones_guardadas
                WHERE tipo = ? AND clave = ? AND actor = ? FOR UPDATE', 'sss', array($tipo, $clave, $actor));
            $registro = $sentencia->get_result()->fetch_assoc();
            $sentencia->close();
            if (!$registro || !hash_equals($registro['firma'], $firma)) {
                throw new DomainException('Esta confirmación ya fue usada con otros datos.');
            }
            if ($registro['respuesta'] !== null) {
                $respuesta = json_decode($registro['respuesta'], true);
                $repetida = true;
            }
        }

        if (!$repetida) {
            $respuesta = cm_operacion_llamar($trabajo, $db);
        }
        if (!is_array($respuesta) || !isset($respuesta['1']) || $respuesta['1'] !== 'exito') {
            $db->rollback();
            $iniciada = false;
            return is_array($respuesta) ? $respuesta : array('1' => 'error');
        }
        $json = json_encode($respuesta);
        if ($json === false) {
            throw new RuntimeException('No se pudo generar la confirmación.');
        }
        if ($clave !== null && !$repetida) {
            cm_operacion_sql($db, 'UPDATE cm_operaciones_guardadas SET respuesta = ?
                WHERE tipo = ? AND clave = ? AND actor = ?', 'ssss', array($json, $tipo, $clave, $actor))->close();
        }
        $db->commit();
        $iniciada = false;
        return $respuesta;
    } catch (DomainException $error) {
        return array('1' => 'error', 'mensaje' => $error->getMessage());
    } catch (Throwable $error) {
        error_log('Casa Maric operación ' . ($tipo ?: 'sin tipo') . ': ' . get_class($error) . ' (' . $error->getCode() . ')');
        return array('1' => 'error', 'mensaje' => 'La operación no se guardó.');
    } finally {
        unset($GLOBALS['cm_operacion_db']);
        try {
            if ($iniciada) {
                $db->rollback();
            }
            if ($bloqueado) {
                $db->query("SELECT RELEASE_LOCK('goodventa_casamaric_ventas_pagos')");
            }
            if ($db instanceof mysqli) {
                $db->close();
            }
        } catch (Throwable $error) {
            error_log('Casa Maric cierre de operación: ' . get_class($error) . ' (' . $error->getCode() . ')');
        }
        restore_error_handler();
        mysqli_report($modoAnterior);
    }
}
