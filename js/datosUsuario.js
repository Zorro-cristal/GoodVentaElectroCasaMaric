var userid = "";
var passuser = "";
var navegador = "NoDefinido";

function guardarSesionApp(usuario, token) {
    var opciones = ";max-age=86400;path=/GoodVentaElectroCasaMaric/;SameSite=Lax";
    document.cookie = "casamaric_app_usuario=" + encodeURIComponent(usuario) + opciones;
    document.cookie = "casamaric_app_sesion=" + encodeURIComponent(token) + opciones;
}

function borrarSesionApp() {
    document.cookie = "casamaric_app_usuario=;max-age=0;path=/GoodVentaElectroCasaMaric/";
    document.cookie = "casamaric_app_sesion=;max-age=0;path=/GoodVentaElectroCasaMaric/";
}

function obtener_datos_user() {
    var parametros = new URLSearchParams(window.location.search);
    userid = buscar_este_cookie("casamaric_app_usuario");
    passuser = buscar_este_cookie("casamaric_app_sesion");
    if (!userid || !passuser) {
        userid = parametros.get("q");
        passuser = parametros.get("p");
    }
    navegador = obtener_navegor_en_uso();
    if (!userid || !passuser) {
        window.location.replace("/GoodVentaElectroCasaMaric/app/login.html");
        return false;
    }
    return true;
}

//buscar cookies
	 function buscar_este_cookie(name)
	 {
		 var nameEQ=name+"=";
		 var ca= document.cookie.split(";");
		 for(var i=0;i<ca.length;i++)
		 {
			 var c =ca[i];
			 while(c.charAt(0)==' ')c=c.substring(1,c.length);
			 if(c.indexOf(nameEQ)==0){
				 return decodeURIComponent (c.substring(nameEQ.length,c.length));
			 }
		 }
		 return null;
	 }
	 
	  /*Obtener navegador en uso*/
	 function obtener_navegor_en_uso()
	 {
	 	var navegador =navigator.userAgent;
		var na ;
		if((na=navegador.indexOf('MSIE'))!==-1)
		{
		  navegador = "explorer";
		}else{
		if((na=navegador.indexOf('OPERA'))!==-1)
		{
		  navegador = "opera";
		}else{
		if((na=navegador.indexOf('Chrome'))!==-1)
		{
		  navegador = "chrome";
		}else{
		if((na=navegador.indexOf('Firefox'))!==-1)
		{
		  navegador = "Firefox";
		}else{
		navegador ="otros";
		}
	       }
		   }
		   }
		return navegador ;   
	 }
	 