<?php

require_once dirname(__DIR__) . '/php_system/sesiones.php';

function verificar_navegador($usuario, $navegador, $contra)
{
    return verificar_sesion($usuario, $navegador, $contra, 'App');
}
