window.onload = function () {
    var usuario = buscar_este_cookie("casamaric_app_usuario");
    var token = buscar_este_cookie("casamaric_app_sesion");
    if (!usuario || !token) {
        window.location.replace("/GoodVentaElectroCasaMaric/app/login.html");
        return;
    }
    entrar_al_sistema(usuario, token);
};

function entrar_al_sistema(datos1,datos2){
	var navegador= obtener_navegor_en_uso();
	ver_cerrar_ventana_cargando(1);
	var datos = new FormData();
	         datos.append("user" , datos1)
			 datos.append("pass" , datos2)
			 datos.append("navegador" , navegador)
			var OpAjax= $.ajax({
			
			data: datos,
			url: "/GoodVentaElectroCasaMaric/php/buscar_datos_usuario.php",
			type:"post",
	        cache:false,
			contentType: false,
			processData: false,
				error: function(jqXHR, textstatus, errorThrowm){
					 ver_vetana_informativa("ERROR DE CONECCIÓN")
	ver_cerrar_ventana_cargando(2);
					 return false;
			},
			success: function(responseText)
			{
			  	 	ver_cerrar_ventana_cargando(2);
			Respuesta=responseText;	
			
				console.log(Respuesta)
	var datos = $.parseJSON(Respuesta); 
	Respuesta=datos[1];
	try {
		 if (Respuesta=="UI")
			{
		
			borrarSesionApp();
				 window.location="/GoodVentaElectroCasaMaric/app/login.html";
						return false;
					


			}
			
			if (Respuesta!="error")
			{
		
		
       window.location.replace("/GoodVentaElectroCasaMaric/app/inicio.html");
					


			}
			else
			{
			
	
					 ver_vetana_informativa("LO SENTIMOS HA OCURRIDO UN ERROR")


			}
			
			
		 
			 }catch(error){
					
					ver_vetana_informativa("LO SENTIMOS HA OCURRIDO UN ERROR")
					
				}
		 
					
			}
			});
			
	
	
}

var imgCargandoA="<img src='/GoodVentaElectroCasaMaric/iconos/cargando.gif' style='width:30px' />"
	 function ver_cerrar_ventana_cargando(d){
	if(d=="1"){
		 
		document.getElementById('div_cargando_info').innerHTML=imgCargandoA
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
}

function ocultarmensaje(){

	document.getElementById('capa_informativa').innerHTML=""
	document.getElementById('capa_informativa').style.display='none'
}
	 
