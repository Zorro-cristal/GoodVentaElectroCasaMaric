<?php

namespace CasaMaric\Codificacion;

// La conexión usa latin1 y los formularios y las respuestas JSON usan UTF-8.
function aUtf8($valor)
{
    return mb_convert_encoding((string) $valor, 'UTF-8', 'ISO-8859-1');
}

function aLatin1($valor)
{
    return mb_convert_encoding((string) $valor, 'ISO-8859-1', 'UTF-8');
}
