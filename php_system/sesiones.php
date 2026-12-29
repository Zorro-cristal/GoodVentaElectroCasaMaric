<?php

// El mismo número puede identificar a un usuario del sistema y a un cobrador.
function iniciar_sesion($mysqli, $consultaUsuario, $navegador, $origen)
{
    $mysqli->begin_transaction();
    try {
        $consultaUsuario->execute();
        $usuario = $consultaUsuario->get_result()->fetch_row();
        if (!$usuario) {
            $mysqli->rollback();
            return [1 => 'UI'];
        }

        $id = $usuario[0];
        $token = bin2hex(random_bytes(16));
        $stmt = $mysqli->prepare('DELETE FROM seguridad WHERE id_usuario = ? AND desde = ?');
        $stmt->bind_param('ss', $id, $origen);
        $stmt->execute();

        $stmt = $mysqli->prepare('INSERT INTO seguridad (id_usuario, navegador, pass, desde) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssss', $id, $navegador, $token, $origen);
        $stmt->execute();
        $mysqli->commit();
        return [1 => $token, 2 => $id];
    } catch (Throwable $error) {
        $mysqli->rollback();
        throw $error;
    }
}

function verificar_sesion($usuario, $navegador, $token, $origen)
{
    $mysqli = conectar_al_servidor();
    $stmt = $mysqli->prepare('SELECT navegador FROM seguridad WHERE id_usuario = ? AND pass = ? AND desde = ?');
    $stmt->bind_param('sss', $usuario, $token, $origen);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    if (!$sesion) {
        return 'no';
    }
    if ($sesion['navegador'] !== $navegador) {
        $stmt = $mysqli->prepare('UPDATE seguridad SET navegador = ? WHERE id_usuario = ? AND pass = ? AND desde = ?');
        $stmt->bind_param('ssss', $navegador, $usuario, $token, $origen);
        $stmt->execute();
    }
    return 'ok';
}

function cerrar_sesion($usuario, $token, $origen)
{
    $mysqli = conectar_al_servidor();
    $stmt = $mysqli->prepare('DELETE FROM seguridad WHERE id_usuario = ? AND pass = ? AND desde = ?');
    $stmt->bind_param('sss', $usuario, $token, $origen);
    $stmt->execute();
}
