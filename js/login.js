function verificardatos(){
	var user=document.getElementById('inpt_user').value
	var pass=document.getElementById('inpt_pass').value
	 if(user==""){
	  ver_vetana_informativa("FALTO INGRESAR EL USUARIO","#")
	  return false;
  }
  if(pass==""){
	  ver_vetana_informativa("FALTO INGRESAR LA CONTRASEÑA","#")
	  return false;
	  
  }
	entrar_al_sistema(user,pass);
}

function entrar_al_sistema(usuario, clave) {
    ver_cerrar_ventana_cargando(1);
    $.ajax({
        url: "/GoodVentaElectroCasaMaric/php/login.php",
        type: "post",
        dataType: "text",
        data: {user: usuario, pass: clave, navegador: obtener_navegor_en_uso()},
        complete: function () {
            ver_cerrar_ventana_cargando(2);
        },
        error: function () {
            ver_vetana_informativa("ERROR DE CONEXIÓN", "#");
        },
        success: function (respuesta) {
            if (respuesta.trim() === "UI") {
                ver_vetana_informativa("USUARIO O CONTRASEÑA INCORRECTA", "#");
                return;
            }
            var sesion = JSON.parse(respuesta);
            guardarSesionApp(sesion[2], sesion[1]);
            window.location.assign("/GoodVentaElectroCasaMaric/app/inicio.html");
        }
    });
}

var imgCargandoA="<img src='/GoodVentaElectroCasaMaric/iconos/cargando.gif' style='width:30px' />"
	 function ver_cerrar_ventana_cargando(d){
	if(d=="1"){
		 
		
		document.getElementById('lbltitulomensaje_b').innerHTML="CARGANDO..."
		document.getElementById('div_principal_info_carga').style.display=''
	}else{
		document.getElementById('div_principal_info_carga').style.display='none'
	}
}
	
function ver_vetana_informativa(titulo,id_c){
	var pagina_informativa="<div class='div_info_3' title='click para cerrar' onclick='cerrar_ventanas(this)' id='"+id_c+"' name='ventanas_infos'>"+
	"<table style='width:100%;height:100%;padding:15px'>"+
	"<tr>"+
	"<td >"+
	"<label class='label_info_a'>"+titulo+"</label>"+
	"</td>"+
	"</tr>"+
	"</table>"+
	"</div>"
	document.getElementById('capa_informativa').innerHTML=pagina_informativa
	document.getElementById('capa_informativa').style.display=''
	$("div[id=capa_informativa]").fadeOut(1500)
}

function ocultarmensaje(){

	document.getElementById('capa_informativa').innerHTML=""
	document.getElementById('capa_informativa').style.display='none'
}
	 
