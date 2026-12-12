var cmConfirmacionesPendientes = Object.create(null);

function cmTextoOperacion(valor) {
    return valor == null ? "" : String(valor).replace(/^[\s\u200B\uFEFF]+|[\s\u200B\uFEFF]+$/g, "");
}

function cmImporteOperacion(valor) {
    var texto = cmTextoOperacion(valor);
    if (texto === "") {
        return 0;
    }
    if (/^-?[0-9]{1,3}(?:[. \u00A0\u202F][0-9]{3})+(?:,[0-9]{1,8})?$/.test(texto)) {
        texto = texto.replace(/[. \u00A0\u202F]/g, "");
    }
    if (!/^-?[0-9]{1,15}(?:[.,][0-9]{1,8})?$/.test(texto)) {
        return NaN;
    }
    return Number(texto.replace(",", "."));
}

function cmClaveOperacion(tipo, objeto) {
    var referencia = tipo + ":" + cmTextoOperacion(objeto);
    if (!cmConfirmacionesPendientes[referencia]) {
        var bytes = window.crypto.getRandomValues(new Uint8Array(16));
        cmConfirmacionesPendientes[referencia] = Array.prototype.map.call(bytes, function (byte) {
            return ("0" + byte.toString(16)).slice(-2);
        }).join("");
    }
    return cmConfirmacionesPendientes[referencia];
}

function cmFinalizarClave(tipo, objeto) {
    delete cmConfirmacionesPendientes[tipo + ":" + cmTextoOperacion(objeto)];
}

function cmDatosCreditoVenta() {
    function valor(id) {
        return cmTextoOperacion(document.getElementById(id).value);
    }
    return {
        Monto: valor("inptMontoPagoConfCredito"),
        metodopago: valor("inputSelectMetodoConfCredito"),
        iniciopago: valor("inptFechaInicioConfCredito"),
        nroCuota: valor("inptNroCuotasConfCredito"),
        dias: valor("inptDiasConfCredito") || "0",
        interes: valor("inptInteresConfCredito") || "0",
        entrega: valor("inptEntregaConfCredito") || "0",
        pagoentrega: valor("inptConfirmarPagoEntrega"),
        idGaranteFk: cmTextoOperacion(idGaranteFk)
    };
}

function cmDatosPagoVenta() {
    function valor(id) {
        return cmTextoOperacion(document.getElementById(id).value);
    }
    var datos = {
        cod_caja: cmTextoOperacion(cajapredeterminada),
        cod_apertura: cmTextoOperacion(idabmAperturacierrecaja),
        cod_local: cmTextoOperacion(cod_localFKUSer),
        descuento: valor("inptDescuentoVentaTerminar") || "0",
        monto: valor("inptMontoVentaTerminarEfectivo") || "0",
        monto_tarjeta: valor("inptMontoVentaTerminarTarjeta") || "0",
        vuelto: valor("inptVueltoVentaTerminar") || "0",
        metodos: []
    };
    $("tr[name=tdDetallePagoOffline]").each(function (i, fila) {
        function dato(id) {
            return cmTextoOperacion($(fila).children('td[id="' + id + '"]').text());
        }
        var monto = cmTextoOperacion(obtenerMontoPagoCreditoParcial(fila));
        if (monto === "" || /^0+(?:[.,]0+)?$/.test(monto)) {
            return;
        }
        datos.metodos.push({
            cod_tipo_pago: dato("td_id_2"),
            monto: monto,
            deposito: dato("td_datos_9"),
            monto_deposito: dato("td_datos_4"),
            motivo_deposito: dato("td_datos_5"),
            nro_cuenta: dato("td_datos_6"),
            banco: dato("td_datos_7"),
            nro_boleta: dato("td_datos_8")
        });
    });
    return datos;
}

function cmRespuestaOperacion(datos) {
    if (typeof datos === "string") {
        datos = JSON.parse(datos);
    }
    if (datos && datos["1"] === "exito") {
        return datos;
    }
    if (datos && datos.mensaje) {
        ver_vetana_informativa(datos.mensaje);
    } else if (datos) {
        respuestaJqueryAjax(datos["1"]);
    } else {
        ver_vetana_informativa("No se recibió confirmación de la operación.");
    }
    return null;
}
