<?php

require_once __DIR__ . '/sesiones.php';

function verificar_navegador($usuario, $navegador, $contra)
{
    return verificar_sesion($usuario, $navegador, $contra, 'Sistema');
}
