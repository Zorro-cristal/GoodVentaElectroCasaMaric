<?php
require("conexion.php");
require_once __DIR__ . "/pago_movil_seguro.php";
include('quitarseparadormiles.php');
include("verificar_navegador.php");
include("calcularintereses.php");
$operacion = $_POST['funt'];
$operacion = utf8_decode($operacion);
function ObtenerDatos($operacion)
{


		$user=$_POST['useru'];
$user = utf8_decode($user);
	$pass=$_POST['passu'];
	
	  $pass = str_replace("=","+",$pass);
$navegador=$_POST['navegador'];
$navegador = utf8_decode($navegador);
$resp=verificar_navegador($user,$navegador,$pass);
if($resp!="ok"){


$informacion =array("1" => "UI");
cm_operacion_responder($informacion);
}



if (in_array($operacion, array("nuevo", "nuevo_tipo_pago", "cargarpago", "cargarpagotipo", "cargarpagooffline"), true)) {
    $clave = isset($_POST["clave_operacion"]) ? $_POST["clave_operacion"] : null;
    $firma = $_POST;
    unset($firma["lat"], $firma["lot"]);
    cm_operacion_responder(cm_operacion_atomica(function ($db) use ($operacion, $user) {
        return cm_pago_movil_despachar($db, $operacion, $user, $_POST);
    }, "pago_movil", $clave, $user, $firma));
}

if ($operacion === "buscaroptiontipopago") {
    buscaroptiontipopago();
}

if($operacion=="buscarmisrecaudaciones" )
{

$fecha1=$_POST['buscar'];
MisRecaudaciones($fecha1,$user);

}

 


}


function actualizar_credito_descuento_interes($cod_creditoFK)
{
	
	
if($cod_creditoFK==""  ){
$informacion =array("1" => "camposvacio");
cm_operacion_responder($informacion);
}


$mysqli=cm_pago_movil_conectar();

$fechahoy=date('Y-m-d');

$consulta1="update solicituddescuentointeres set estado_uso = 'FINALIZADO' where cod_creditoFK= $cod_creditoFK and estado_uso = 'PENDIENTE'";

$stmt1 = $mysqli->prepare($consulta1);



if (!$stmt1->execute()) {
	
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;

}

 cm_operacion_cerrar($mysqli);
	
}
function actualizar_credito_descuento_interes_parcial($cod_venta)
{
	
	
if($cod_venta==""  ){
$informacion =array("1" => "camposvacio");
cm_operacion_responder($informacion);
}


$mysqli=cm_pago_movil_conectar();

$fechahoy=date('Y-m-d');

$consulta1="update solicituddescuentointeres set estado_uso = 'FINALIZADO' where cod_ventaFK= $cod_venta and estado_uso = 'PENDIENTE' and tipo_pago = 'PARCIAL'";

$stmt1 = $mysqli->prepare($consulta1);



if (!$stmt1->execute()) {
	
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;

}

 cm_operacion_cerrar($mysqli);
}

/*Funcion para insertar,modificar o eliminar registros*/
function insertarpago($cod_tipoPagoFK,$codAperturaApp,$cod_creditoFK,$MontoCobrado,$Fecha,$cod_cobradorFK,$cod_venta,$totalDeudaCuota,$totalInteres,$cuotanro,$nrofactura,$lot,$lat,$idClienteCuenta,$operacion,$CargoAdministrativo)
{
	
if($cod_creditoFK <= 0 || $Fecha === "" || $MontoCobrado <= 0){
$informacion =array("1" => "camposvacio");
cm_operacion_responder($informacion);
}
// actualizar_credito_descuento_interes($cod_creditoFK);
$datosCredito=buscardatosdelcredito($cod_creditoFK);
$montocredito=$datosCredito[0];
$descuentocredito=$datosCredito[1];
$totalPagado=$datosCredito[2];
$totalpagacredito=$datosCredito[3];
$totalpagainteres=$datosCredito[4];
$montoInteres=0;
GuardarDeudaInteres("0",$cod_creditoFK);
$mysqli=cm_pago_movil_conectar(); 
if($nrofactura==""){
$nrofactura=buscarnrofactura();
}
if($totalInteres>0){

$pago=$totalInteres;
$MontoCobrado=$MontoCobrado-$pago;	

	
if($pago>0){
cm_pago_movil_insertar($mysqli,$cod_creditoFK,$pago,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"Interes",$codAperturaApp,$cod_tipoPagoFK);
}
}


$totalDeudaCuota=$montocredito-$totalpagacredito;

if($totalDeudaCuota>0 && $MontoCobrado>0){
	
if($MontoCobrado>=$totalDeudaCuota){
	$Montopagado=$totalDeudaCuota;
}else{
	$Montopagado=$MontoCobrado;
}


if($Montopagado>0){
	
cm_pago_movil_insertar($mysqli,$cod_creditoFK,$Montopagado,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"Pago Cuota",$codAperturaApp,$cod_tipoPagoFK);

}

}


if($CargoAdministrativo==""){
	$CargoAdministrativo="0";
}
if( $CargoAdministrativo!="0"){
$descripcion="Pago de Cargo Administrativo, Factura Nro: *".$nrofactura."*";

cm_pago_movil_insertar($mysqli,$cod_creditoFK,$CargoAdministrativo,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"CARGO ADMINISTRATIVO",$codAperturaApp,$cod_tipoPagoFK,"","","",0,0,$descripcion);

}

 
$paginaticket=buscar_detalles_venta($cod_venta);
$datosTicket=calcularintereses($cod_venta,0,0,"2","2","2","no");
$totalDescuento=$datosTicket[0];
$totalInteres=$datosTicket[12];
$totalpagado=$datosTicket[3];
$totalDeuda=$datosTicket[4];
 $totalDeuda=$datosTicket[4];
 $totalVenta=$datosTicket[11];
 $InteresActual=$datosTicket[10];
 $totalsininteres=$datosTicket[7];
//addMasCuotas($cod_venta,$totalPagado);


$plazo = buscarpagosTitulo($cod_venta,$nrofactura);

$plazo2= $plazo[0];


$informacion =array("1" => "exito","2" =>number_format($totalpagado,'0',',','.') ,"3" =>  number_format($totalVenta,'0',',','.') ,"4" =>  number_format($totalDeuda,'0',',','.'),"5"=> $paginaticket
,"6"=> $plazo2,"7"=> $nrofactura,"8"=>number_format($totalVenta,'0',',','.')
,"11"=> number_format($totalInteres,'0',',','.') ,"12"=> number_format($totalDeuda,'0',',','.')  ,"13"=> number_format($totalpagado,'0',',','.') 
,"14"=> number_format($totalDescuento,'0',',','.')  ,"15"=> number_format($InteresActual,'0',',','.') ,"16"=> number_format($totalsininteres,'0',',','.'));
cm_operacion_responder($informacion);

}
/*Funcion para insertar,modificar o eliminar registros*/
function insertarpago_tipo($codAperturaApp,$cod_creditoFK,$MontoCobrado,$Fecha,$cod_cobradorFK,$cod_venta,$totalDeudaCuota,$totalInteres,$cuotanro,$nrofactura,$lot,$lat,$cod_tipo,$nrocuenta,$banco,$nroboleta,$idClienteCuenta,$operacion,$CargoAdministrativo)
{
	
if($cod_creditoFK <= 0 || $Fecha === "" || $MontoCobrado <= 0){
$informacion =array("1" => "camposvacio");
cm_operacion_responder($informacion);
}

// actualizar_credito_descuento_interes($cod_creditoFK);
$datosCredito=buscardatosdelcredito($cod_creditoFK);
$montocredito=$datosCredito[0];
$descuentocredito=$datosCredito[1];
$totalPagado=$datosCredito[2];
$totalpagacredito=$datosCredito[3];
$totalpagainteres=$datosCredito[4];
$montoInteres=0;
GuardarDeudaInteres("0",$cod_creditoFK);
$mysqli=cm_pago_movil_conectar(); 
if($nrofactura==""){
$nrofactura=buscarnrofactura();
}
if($totalInteres>0){


if($totalInteres>$MontoCobrado){
$pago=$MontoCobrado;
$MontoCobrado=$MontoCobrado-$pago;	
}else{
$pago=$totalInteres;
$MontoCobrado=$MontoCobrado-$pago;	
}	


	
if($pago>0){
cm_pago_movil_insertar($mysqli,$cod_creditoFK,$pago,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"Interes",$codAperturaApp,$cod_tipo,$nrocuenta,$banco,$nroboleta);
}
}



$totalDeudaCuota=$montocredito-$totalpagacredito;

if($totalDeudaCuota>0 && $MontoCobrado>0){
	
if($MontoCobrado>=$totalDeudaCuota){
	$Montopagado=$totalDeudaCuota;
}else{
	$Montopagado=$MontoCobrado;
}


if($Montopagado>0){
	
cm_pago_movil_insertar($mysqli,$cod_creditoFK,$Montopagado,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"Pago Cuota",$codAperturaApp,$cod_tipo,$nrocuenta,$banco,$nroboleta);

}

}


if($CargoAdministrativo==""){
	$CargoAdministrativo="0";
}
if( $CargoAdministrativo!="0"){
$descripcion="Pago de Cargo Administrativo, Factura Nro: *".$nrofactura."*";

cm_pago_movil_insertar($mysqli,$cod_creditoFK,$CargoAdministrativo,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"CARGO ADMINISTRATIVO",$codAperturaApp,$cod_tipo,"","","",0,0,$descripcion);

}


$paginaticket=buscar_detalles_venta($cod_venta);
$datosTicket=calcularintereses($cod_venta,0,0,"2","2","2","no");
$totalDescuento=$datosTicket[0];
$totalInteres=$datosTicket[12];
$totalpagado=$datosTicket[3];
$totalDeuda=$datosTicket[4];
 $totalDeuda=$datosTicket[4];
 $totalVenta=$datosTicket[11];
 $InteresActual=$datosTicket[10];
 $totalsininteres=$datosTicket[7];
//addMasCuotas($cod_venta,$totalPagado);

$plazo = buscarpagosTitulo($cod_venta,$nrofactura);

$plazo2= $plazo[0];

$informacion =array("1" => "exito","2" =>number_format($totalpagado,'0',',','.') ,"3" =>  number_format($totalVenta,'0',',','.') ,"4" =>  number_format($totalDeuda,'0',',','.'),"5"=> $paginaticket
,"6"=> $plazo2,"7"=> $nrofactura,"8"=>number_format($totalVenta,'0',',','.')
,"11"=> number_format($totalInteres,'0',',','.') ,"12"=> number_format($totalDeuda,'0',',','.')  ,"13"=> number_format($totalpagado,'0',',','.') 
,"14"=> number_format($totalDescuento,'0',',','.')  ,"15"=> number_format($InteresActual,'0',',','.') ,"16"=> number_format($totalsininteres,'0',',','.'));
cm_operacion_responder($informacion);

}

function  GuardarDeudaInteres($Monto,$idcredito){
	  
	$mysqli=cm_pago_movil_conectar();
	$consulta="Update credito set deudaInteres=$Monto where idcredito='$idcredito'";	
	
	if($Monto>=0){
	
	$stmt = $mysqli->prepare($consulta);
	

if ( ! $stmt->execute()) {
   /*Si la sentencia prepara retorna un false entra esta funcion y capturamos el error y lo devolvemos con un echo*/
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
	}
	}

}


function cargarpagos($cod_tipoPagoFK,$codAperturaApp,$pagado,$Fecha,$cod_cobradorFK,$cod_venta,$controlfecha,$lot,$lat,$nrofactura,$tipo,$nrocuenta,$banco,$nroboleta,$CargoAdministrativo,$MontDescuento){
	
	$mysqli=cm_pago_movil_conectar();
	
	if($nrofactura==""){
	$nrofactura=buscarnrofactura();
}


	$sql= "Select Monto,idcredito,cr.fechapago,total,plazo,(totalinteres + cr.deudaInteres) as totalinteres,cr.descuento,vt.num_factura,vt.puntoexpedicion,vt.cod_clienteFK,
	(Select concat(nombre_persona,' ',apellido_persona) from persona where cod_persona=vt.cod_clienteFK) as clientenombre,cr.interes,
	(Select ci_cliente from cliente where cod_cliente=vt.cod_clienteFK) as nrodocliente,
	IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Pago Cuota'),0) as totalPago,descuentoInteres,
	IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Interes'),0) as totalPagoInteres
	from credito cr inner join venta vt on vt.cod_venta=cr.cod_venta
	where cr.cod_venta='$cod_venta' and IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Pago Cuota'),0) < (cr.Monto-cr.descuento) order by cr.idcredito asc";
		  
		  
		
$clientenombre="";
$nrodocliente="";
$stmt = $mysqli->prepare($sql);

if ( ! $stmt->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt1->errno.') '.$stmt1->error, E_USER_ERROR);
exit;
}
 
	$result = $stmt->get_result();
 $valor= mysqli_num_rows($result);
 $nroRegistro=$valor;
 $montoDescuento=0;
 
$ControlPagoCargoAdmin=0;


 $interesDescuento = obtenerExisteDescuentoInteres($cod_venta);
		  
 $plazo='';
 if ($valor>0)
 {
	  while ($valor= mysqli_fetch_assoc($result))
	  {
		  
		     $idcredito=$valor['idcredito'];
			  $Monto=utf8_encode($valor['Monto']);
			  $totalinteres=utf8_encode($valor['totalinteres']);
			  $totalPago=utf8_encode($valor['totalPago']);
			  $clientenombre=utf8_encode($valor['clientenombre']);
			  $nrodocliente=utf8_encode($valor['nrodocliente']);
			  $totalpagainteres=utf8_encode($valor['totalPagoInteres']);
			  $descuento=utf8_encode($valor['descuento']);
			  $num_factura=utf8_encode($valor['num_factura']);
			  $puntoexpedicion=utf8_encode($valor['puntoexpedicion']);
			  $cod_clienteFK=utf8_encode($valor['cod_clienteFK']);
			  $interes=utf8_encode($valor['interes']);
			  $descuentoInteres=utf8_encode($valor['descuentoInteres']);
			  if($puntoexpedicion!=""){
				  $nrof=$puntoexpedicion."-".$num_factura;
				  }else{
				  $nrof=$num_factura;
			  }

	
if($totalinteres < $descuentoInteres){
	$totalinteres = 0;
}

if($CargoAdministrativo==""){
	$CargoAdministrativo="0";
}

if( $CargoAdministrativo!="0" && $pagado!="0" && $ControlPagoCargoAdmin==0){
$descripcion="Pago de Cargo Administrativo, Factura Nro: *".$nrof."*";
cm_pago_movil_insertar($mysqli,$idcredito,$CargoAdministrativo,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"CARGO ADMINISTRATIVO",$codAperturaApp,$cod_tipoPagoFK,"","","",0,0,$descripcion);

$pagado = $pagado - $CargoAdministrativo;
$ControlPagoCargoAdmin=1;
}

 
	 $montoDescuento=0;
         	if($MontDescuento>0){
				
			  $controldescuento=($Monto+$totalinteres)-($totalPago+$descuento);
			  if($controldescuento<0){
			  $controldescuento=0;
			  }
			   if($MontDescuento>$controldescuento){
                $sobrantedescuento=$MontDescuento-$controldescuento;
				$MontDescuento=$sobrantedescuento;
                $montoDescuento=($Monto+$totalinteres)-($totalPago+$descuento);
                 }else{
				$montoDescuento=$MontDescuento;
				$MontDescuento=0;
				 }
				 
				 }
				 
			if($interes > 0){			  
			  
if($totalinteres>0){
	
	 // actualizar_credito_descuento_interes_parcial($cod_venta);
	
// $montoaDescontarInteres=0;
$totalinteres = ceil($totalinteres / 1000) * 1000;

/* if($totalinteres<=$interesDescuento){
	$montoaDescontarInteres=$totalinteres;
	$interesDescuento= $interesDescuento - $montoaDescontarInteres;
}else{
	$montoaDescontarInteres=$interesDescuento;
	$interesDescuento= $interesDescuento - $montoaDescontarInteres;
} */
$totalinteres = $totalinteres - $descuentoInteres;

$totaldeudacontrol=($Monto+$totalinteres)-($totalPago+$descuento+$montoDescuento);

	if($totalinteres<=0){
		 $totalinteres=0;
	 }

if($totalinteres>0){		
	 
if($totaldeudacontrol>($pagado+$MontDescuento)){
// REGLA DE TRES PARA CALCULAR INTERES
// deudacuota=totalInteres;
// pagado=x
$deudacuota=$Monto-$totalPago;
if($totalinteres>=$pagado){
	$interescobrar=$pagado;
	
	
	$MontoInteresGuardar=$totalinteres-$pagado;
	
	// $MontoInteresGuardar = ceil($MontoInteresGuardar / 1000) * 1000;
	
	if($pagado!=0){
	GuardarDeudaInteres($MontoInteresGuardar,$idcredito);
	}
	
}else{
	
	
	$interescobrar=$totalinteres;
	GuardarDeudaInteres("0",$idcredito);
}
//$interescobrar=($pagado*$totalinteres)/$deudacuota;

// $interescobrar = ceil($interescobrar / 1000) * 1000;

$pago=$interescobrar;
$pagado=$pagado-$pago;
}else{
$pago=$totalinteres;
$pagado=$pagado-$pago;	
}	

// $totalinteres = ceil($totalinteres / 1000) * 1000;

 $descripcion="Pago de intereses, Factura Nro: *".$nrof."*";

	cargarPagosDeudas($pago,$Fecha,$cod_cobradorFK,$idcredito,$cod_venta,$lot,$lat,$nrofactura,"Interes",$codAperturaApp,1,"","","",$cod_clienteFK);



	  $totalPago=$totalPago+$pago;
				  
	    }
		
		
		
		
    }			   
}
			   
			   $deuda=($Monto+$totalinteres)-($totalPago+$descuento+$montoDescuento);
				$c=1;
			 if($pagado<=0){
				  $c=0;
				  $pago=0;
			  }
			  $control=$pagado-$deuda;
			  if($control<=0){
				 $pago=$pagado;
				 $pagado=0;
			  }else{
				  $pago=$deuda;
				  $pagado=$pagado-$deuda;
			  }
			  if($controlfecha=="2"){
				  $Fecha=utf8_encode($valor['fechapago']);
			  }
			 
					if($pago>0 && $c==1){
						GuardarDeudaInteres("0",$idcredito);
						 $descripcion="Pago de Cuotas, Factura Nro: *".$nrof."*";	

	 // cargarPagosDeudas($pago,$Fecha,$cod_cobradorFK,$idcredito,$cod_venta,$nrofactura,"Pago Cuota","Efectivo",$codCaja,$codApertura,$descripcion,$codTipoPago,$cod_ClienteFKMora);
	 
	 cargarPagosDeudas($pago,$Fecha,$cod_cobradorFK,$idcredito,$cod_venta,$lot,$lat,$nrofactura,"Pago Cuota",$codAperturaApp,1,"","","",$cod_clienteFK);
						
							
						 if(($pago+$montoDescuento)>=$deuda){
							 if($plazo!=""){
							 $plazo.=", ".utf8_encode($valor['plazo']);
							 }else{
							 $plazo.=utf8_encode($valor['plazo']);
							 }
						 }else{
							 if($plazo!=""){
							 $plazo.=" y pago parcial en cuota ".utf8_encode($valor['plazo'])." ";
							 }else{
							$plazo.="Pago parcial en cuota ".utf8_encode($valor['plazo'])." ";
							 }
							
							 
						 }
						  
					}		 
				 
	      if($montoDescuento>0){
		  actualizarDescuento($idcredito,$montoDescuento);
		  }
			  
			  
	  }
 
$plazo = buscarpagosTitulo($cod_venta,$nrofactura);

$plazo2= $plazo[0];

$paginaticket=buscar_detalles_venta($cod_venta);
$datosTicket=calcularintereses($cod_venta,0,0,"2","2","2","no");
$totalDescuento=$datosTicket[0];
$totalInteres=$datosTicket[12];
$totalpagado=$datosTicket[3];
$totalDeuda=$datosTicket[4];
$deudatotal=$datosTicket[4];
$deudaActual=$datosTicket[8];
 $totalVenta=$datosTicket[11];
 $InteresActual=$datosTicket[14];
 $totalsininteres=$datosTicket[7];
//addMasCuotas($cod_venta,$totalPagado);

$informacion =array("1" => "exito","2" =>number_format($totalpagado,'0',',','.') ,"3" =>  number_format($totalVenta,'0',',','.') ,"4" =>  number_format($totalDeuda,'0',',','.'),"5"=> $paginaticket
,"6"=> $plazo2,"7"=> $nrofactura,"8"=>number_format($totalVenta,'0',',','.')
,"11"=> number_format($totalInteres,'0',',','.') ,"12"=> number_format($deudatotal,'0',',','.')  ,"13"=> number_format($totalpagado,'0',',','.') 
,"14"=> number_format($totalDescuento,'0',',','.')  ,"15"=> number_format($InteresActual,'0',',','.') 
,"16"=> number_format($totalsininteres,'0',',','.'),"17"=> number_format($deudaActual,'0',',','.'));
cm_operacion_responder($informacion);

		
}
}
function cargarpagotipo($cod_tipoPagoFK,$codAperturaApp,$pagado,$Fecha,$cod_cobradorFK,$cod_venta,$controlfecha,$lot,$lat,$nrofactura,$cod_tipopago,$nrocuenta,$banco,$nroboleta,$CargoAdministrativo){
	
	$mysqli=cm_pago_movil_conectar();
	
	if($nrofactura==""){
	$nrofactura=buscarnrofactura();
}


	$sql= "Select Monto,idcredito,cr.fechapago,total,plazo,(totalinteres + cr.deudaInteres) as totalinteres,cr.descuento,cr.interes,cr.descuentoInteres,
	(Select concat(nombre_persona,' ',apellido_persona) from persona where cod_persona=vt.cod_clienteFK) as clientenombre,vt.cod_clienteFK,
	(Select ci_cliente from cliente where cod_cliente=vt.cod_clienteFK) as nrodocliente,
	IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Pago Cuota'),0) as totalPago,
	IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Interes'),0) as totalPagoInteres
	from credito cr inner join venta vt on vt.cod_venta=cr.cod_venta
	where cr.cod_venta='$cod_venta' and IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and tipo='Pago Cuota'),0) < (cr.Monto-cr.descuento) order by cr.idcredito asc";
		  
$clientenombre="";
$nrodocliente="";
$stmt = $mysqli->prepare($sql);

if ( ! $stmt->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt1->errno.') '.$stmt1->error, E_USER_ERROR);
exit;
}
 
	$result = $stmt->get_result();
 $valor= mysqli_num_rows($result);
 $nroRegistro=$valor;
 $montoDescuento=0;
 
 $interesDescuento = obtenerExisteDescuentoInteres($cod_venta);
 
$ControlPagoCargoAdmin=0;
 $plazo='';
 if ($valor>0)
 {
	  while ($valor= mysqli_fetch_assoc($result))
	  {
		  
		     $idcredito=$valor['idcredito'];
			  $Monto=utf8_encode($valor['Monto']);
			  $totalinteres=utf8_encode($valor['totalinteres']);
			  $totalPago=utf8_encode($valor['totalPago']);
			  $clientenombre=utf8_encode($valor['clientenombre']);
			  $nrodocliente=utf8_encode($valor['nrodocliente']);
			  $descuento=utf8_encode($valor['descuento']);
			  $totalpagainteres=utf8_encode($valor['totalPagoInteres']);
			  $cod_clienteFK=utf8_encode($valor['cod_clienteFK']);
			  $interes=utf8_encode($valor['interes']);
			   $descuentoInteres=utf8_encode($valor['descuentoInteres']);
			  
			  
			  
			  
			  
			  
if($CargoAdministrativo==""){
	$CargoAdministrativo="0";
}
if( $CargoAdministrativo!="0" && $pagado!="0" && $ControlPagoCargoAdmin==0){
$descripcion="Pago de Cargo Administrativo, Factura Nro: *".$nrofactura."*";

cm_pago_movil_insertar($mysqli,$idcredito,$CargoAdministrativo,$Fecha,$cod_cobradorFK,$cod_venta,$nrofactura,"CARGO ADMINISTRATIVO",$codAperturaApp,$cod_tipopago,"","","",0,0,$descripcion);


$pagado = $pagado - $CargoAdministrativo;
$ControlPagoCargoAdmin=1;


}
		
			   
if($interes > 0){
			  
if($totalinteres>0){ 
 
	 // actualizar_credito_descuento_interes_parcial($cod_venta);
	
// $montoaDescontarInteres=0;
$totalinteres = ceil($totalinteres / 1000) * 1000;
/* 
if($totalinteres<=$interesDescuento){
	$montoaDescontarInteres=$totalinteres;
	$interesDescuento= $interesDescuento - $montoaDescontarInteres;
}else{
	$montoaDescontarInteres=$interesDescuento;
	$interesDescuento= $interesDescuento - $montoaDescontarInteres;
} */
$totalinteres = $totalinteres - $descuentoInteres;

// $totaldeudacontrol=($Monto+$totalinteres)-($totalPago+$descuento+$montoDescuento);	
	
	
	
	if($totalinteres>0){ 
		
if($totalinteres>=($pagado+$descuento)){
										
if($totalinteres>=$pagado){
	$interescobrar=$pagado;
	
	$MontoInteresGuardar=$totalinteres-$pagado;
	$MontoInteresGuardar = ceil($MontoInteresGuardar / 1000) * 1000;
	
	if($pagado!=0){
	GuardarDeudaInteres($MontoInteresGuardar,$idcredito);
	}
	 $plazo.="Interes en Cuota ".utf8_encode($valor['plazo']);
}else{
	$interescobrar=$totalinteres;
	GuardarDeudaInteres("0",$idcredito);
}
		
$interescobrar = min($pagado, ceil($interescobrar / 1000) * 1000);
$pago=$interescobrar;
$pagado=$pagado-$pago;
}else{
	
	$totalinteres = ceil($totalinteres / 1000) * 1000;
	
$pago=min($pagado, $totalinteres);
$pagado=$pagado-$pago;			
					
	 
               }
			  
			    cargarPagosDeudas($pago,$Fecha,$cod_cobradorFK,$idcredito,$cod_venta,$lot,$lat,$nrofactura,"Interes",$codAperturaApp,$cod_tipopago,$nrocuenta,$banco,$nroboleta,$cod_clienteFK);
			   $totalPago=$totalPago+$pago;
				  
		}
	}
			   
}
			   
			   
			   
			   $deuda=($Monto+$totalinteres)-($totalPago+$descuento+$montoDescuento);
				$c=1;
			 if($pagado<=0){
				  $c=0;
				  $pago=0;
			  }
			  $control=$pagado-$deuda;
			  if($control<=0){
				 $pago=$pagado;
				 $pagado=0;
			  }else{
				  $pago=$deuda;
				  $pagado=$pagado-$deuda;
			  }
			  if($controlfecha=="2"){
				  $Fecha=utf8_encode($valor['fechapago']);
			  }
			  
					if($pago>0 && $c==1){
						GuardarDeudaInteres("0",$idcredito);
						 cargarPagosDeudas($pago,$Fecha,$cod_cobradorFK,$idcredito,$cod_venta,$lot,$lat,$nrofactura,"Pago Cuota",$codAperturaApp,$cod_tipopago,$nrocuenta,$banco,$nroboleta,$cod_clienteFK);
						
						 if(($pago+$montoDescuento)>=$deuda){
							 if($plazo!=""){
							 $plazo.=", ".utf8_encode($valor['plazo']);
							 }else{
							 $plazo.=utf8_encode($valor['plazo']);
							 }
						 }else{
							 if($plazo!=""){
							 $plazo.=" y pago parcial en cuota ".utf8_encode($valor['plazo'])." ";
							 }else{
							$plazo.="Pago parcial en cuota ".utf8_encode($valor['plazo'])." ";
							 }
							
							 
						 }
						  
					}		 
				 
			 
			  
			  
	  }
 }
 
$plazo = buscarpagosTitulo($cod_venta,$nrofactura);

$plazo2= $plazo[0];

$paginaticket=buscar_detalles_venta($cod_venta);
$datosTicket=calcularintereses($cod_venta,0,0,"2","2","2","no");
$totalDescuento=$datosTicket[0];
$totalInteres=$datosTicket[12];
$totalpagado=$datosTicket[3];
$totalDeuda=$datosTicket[4];
$deudatotal=$datosTicket[4];
$deudaActual=$datosTicket[8];
 $totalVenta=$datosTicket[11];
 $InteresActual=$datosTicket[14];
 $totalsininteres=$datosTicket[7];
//addMasCuotas($cod_venta,$totalPagado);

$informacion =array("1" => "exito","2" =>number_format($totalpagado,'0',',','.') ,"3" =>  number_format($totalVenta,'0',',','.') ,"4" =>  number_format($totalDeuda,'0',',','.'),"5"=> $paginaticket
,"6"=> $plazo2,"7"=> $nrofactura,"8"=>number_format($totalVenta,'0',',','.')
,"11"=> number_format($totalInteres,'0',',','.') ,"12"=> number_format($deudatotal,'0',',','.')  ,"13"=> number_format($totalpagado,'0',',','.') 
,"14"=> number_format($totalDescuento,'0',',','.')  ,"15"=> number_format($InteresActual,'0',',','.') 
,"16"=> number_format($totalsininteres,'0',',','.'),"17"=> number_format($deudaActual,'0',',','.'));
cm_operacion_responder($informacion);

		
}



function buscarpagosTitulo($CodVenta,$NroFactura)
{
$mysqli=cm_pago_movil_conectar();


$sql= "select cr.plazo,cr.Monto as montocredito,pg.idPago,pg.Fecha,pg.Monto,pg.nrofactura,pg.tipo,vt.TipoVenta,vt.total_venta
 from pago pg inner join venta vt on vt.cod_venta=pg.cod_venta_fk
 inner join credito cr on cr.idcredito=pg.cod_creditoFK
 where pg.cod_venta_fk = ? and pg.nrofactura = ? order by pg.idPago  ";
 
$pagina = "";   
$stmt = cm_operacion_sql($mysqli, $sql, "is", array($CodVenta, $NroFactura));
$result = $stmt->get_result();
$valor= mysqli_num_rows($result);
$nroRegistro=$valor;
$styleName="tableRegistroSearch";
$totalPagado=0;
$datos[0]="";
$datos[1]="";

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))
{  
     
$plazo = utf8_encode($valor['plazo']);      
$tipo = utf8_encode($valor['tipo']);  
$Monto = utf8_encode($valor['Monto']);  

$totalPagado=$Monto+$totalPagado;
$pagina.="<table style='font-family: arial;font-size: 11px;' >
<tr>
<td style='width:10%'>".$plazo."</td>
<td style='width:50%'>".$tipo."</td>
<td style='width:40%'>".number_format($Monto,'0',',','.')."</td>
</tr>
</table>";

}
}
$datos[0]=$pagina;
$datos[1]=$totalPagado;
return $datos;	

}






function buscarnrofactura()
{
	
	
	$mysqli=cm_pago_movil_conectar();
	 $sql= " Select Fecha, cod_creditoFK, nrofactura ,(CAST(nrofactura AS UNSIGNED) ) as nro  from pago where length(nrofactura)=7 
	 order by idPago desc limit 1 ";
   $stmt = $mysqli->prepare($sql);

if ( ! $stmt->execute()) {
   cm_operacion_responder(array("1" => "error"));
}
  $result = $stmt->get_result();
 $valor= mysqli_num_rows($result);

$NroFactura=1;

 if ($valor>0){
	  while ($valor= mysqli_fetch_assoc($result))
		{
			 $NroFactura=$valor['nro'];
			 $NroFactura ++;
		}
 
 } 
  
  
  
 if($NroFactura<10){
	 $NroFactura="000000".$NroFactura;
 }
 if($NroFactura<100 && $NroFactura>=10){
	 $NroFactura="00000".$NroFactura;
 }
 if($NroFactura<1000 && $NroFactura>=100){
	 $NroFactura="0000".$NroFactura;
  } 
  
  if($NroFactura<10000 && $NroFactura>=1000){
	 $NroFactura="000".$NroFactura;
  } 
  
  if($NroFactura<100000 && $NroFactura>=10000){
	 $NroFactura="00".$NroFactura;
  } 
  if($NroFactura<1000000 && $NroFactura>=100000){
	 $NroFactura="0".$NroFactura;
  } 
 
 
  cm_operacion_cerrar($mysqli); 
  
 return $NroFactura;


}


function cargarPagosDeudas($Monto,$Fecha,$cod_cobradorFK,$cod_creditoFK,$cod_venta,$lot,$lat,$nrofactura,$tipo,$codAperturaApp,$cod_tipopago,$nrocuenta,$banco,$nroboleta,$cod_clienteFK)
{
    if ($Monto > 0) {
        cm_pago_movil_insertar(cm_pago_movil_conectar(), $cod_creditoFK, $Monto, $Fecha, $cod_cobradorFK,
            $cod_venta, $nrofactura, $tipo, $codAperturaApp, $cod_tipopago, $nrocuenta, $banco, $nroboleta, $lat, $lot);
    }
}

/*Buscar */
function buscartotalpago($buscar)
{
$mysqli=cm_pago_movil_conectar();

$sql= "select sum(pg.Monto) as totalpago from pago pg inner join credito cr on cr.idcredito=pg.cod_creditoFK
 where cr.cod_venta='$buscar'";/*Sentencia para buscar registros*/
$totalpago = 0;   
$stmt = $mysqli->prepare($sql);/*Se prepara la sentencia sql con el objeto prepare*/
/*Función para ejecutar sentencias sql*/
if ( ! $stmt->execute()) {
/*Si la sentencia prepara retorna un false entra esta funcion y capturamos el error y lo devolvemos con un echo*/
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

$result = $stmt->get_result();
$valor= mysqli_num_rows($result);/*Utilizado para cargar variables tipo resultset que nos permite recorrer las fila o filas obtenida mendiante el nombre del atributo*/
$nroRegistro=$valor;

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))/*bucle para recorrer la fila o filas obtenidas*/
{  



$totalpago = utf8_decode($valor['totalpago']);/*Obtenemos el registro mediante el nombre del atributo */      




}
}

return $totalpago;
}

/*Buscar */
function buscartotalventa($buscar)
{
$mysqli=cm_pago_movil_conectar();

$sql= "select (total_venta-descuento) as totalVenta from venta where cod_venta='$buscar'";
$totalVenta = 0;   
$stmt = $mysqli->prepare($sql);
if ( ! $stmt->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

$result = $stmt->get_result();
$valor= mysqli_num_rows($result);
$nroRegistro=$valor;

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))
{  



$totalVenta = utf8_encode($valor['totalVenta']);




}
}

return $totalVenta;
}


/*Buscar */
function buscar_detalles_venta($buscar)
{
$mysqli=cm_pago_movil_conectar();

$sql= "select pr.nombre_producto,
dtv.cantidad_detalle,dtv.cod_productoFK,dtv.precio_producto,dtv.cod_ventaFK,dtv.subtotal,dtv.subPrecioCompra,
 IFNULL((Select count(fecha) from cambios where coddetalleventa=dtv.cod_detalle and motivo='Devolucion' limit 1),0) as nroDevoluciones,
IFNULL((Select count(fecha) from cambios where coddetalleventa=dtv.cod_detalle and motivo='Cambio' limit 1),0) as nroCambios,
IFNULL((Select count(fecha) from cambios where coddetalleventa=dtv.cod_detalle and motivo='Garantia' limit 1),0) as nroGarantia
 from
 venta vt inner join detalle_venta dtv on vt.cod_venta=dtv.cod_ventaFK 
 inner join producto pr on pr.cod_producto=dtv.cod_productoFK
 where vt.cod_venta='$buscar' ";
$pagina = "";   
$stmt = $mysqli->prepare($sql);/*Se prepara la sentencia sql con el objeto prepare*/
/*Función para ejecutar sentencias sql*/
if ( ! $stmt->execute()) {
/*Si la sentencia prepara retorna un false entra esta funcion y capturamos el error y lo devolvemos con un echo*/
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

$result = $stmt->get_result();
$valor= mysqli_num_rows($result);/*Utilizado para cargar variables tipo resultset que nos permite recorrer las fila o filas obtenida mendiante el nombre del atributo*/
$nroRegistro=$valor;

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))/*bucle para recorrer la fila o filas obtenidas*/
{  



$nombre_producto = utf8_encode($valor['nombre_producto']);      
$nroDevoluciones = utf8_decode($valor['nroDevoluciones']);      
$nroCambios = utf8_decode($valor['nroCambios']);      
$nroGarantia = utf8_decode($valor['nroGarantia']);      
$cantidad_detalle = utf8_decode($valor['cantidad_detalle']);      
$precio_producto = utf8_decode($valor['precio_producto']);      
$subtotal = utf8_decode($valor['subtotal']);      
if($nroDevoluciones==0 && $nroCambios==0){
  $pagina.="<table class='tableTicket'>
<tr>
<td style='width:10%'>".number_format($cantidad_detalle,'0',',','.')."</td>
<td style='width:90%'>".$nombre_producto."</td>
</tr>
</table>";

}

}
}

return $pagina;
}


/*Buscar */
function MisRecaudaciones($fecha1,$cobradorarqueo)
{
$mysqli=cm_pago_movil_conectar();

	
$sql= "select idPago,Fecha,Monto,cod_venta_fk,
(Select concat(nombre_persona,' ',apellido_persona) from persona where cod_persona=(select cod_clienteFK from venta where venta.cod_venta=cod_venta_fk)) as cliente,
(Select num_factura From venta vt where vt.cod_venta=cod_venta_fk) as num_factura,
(Select plazo from credito l where l.idcredito=pg.cod_creditoFK) as plazo,
(Select nombre from zona z where z.idzona=(Select idzonaFk from cliente pr inner join venta vt on vt.cod_clienteFK=pr.cod_cliente where vt.cod_venta=cod_venta_fk)) as nombrezona
 from pago pg where pg.Monto>0 and cod_cobradorFK='$cobradorarqueo' and  Fecha='$fecha1' ";/*Sentencia para buscar registros*/	
	




 $paginacuota = "";   
 $paginaentrega = "";   
$stmt = $mysqli->prepare($sql);
if ( ! $stmt->execute()) {
/*Si la sentencia prepara retorna un false entra esta funcion y capturamos el error y lo devolvemos con un echo*/
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}
$totalPagado=0;
$result = $stmt->get_result();
$valor= mysqli_num_rows($result);/*Utilizado para cargar variables tipo resultset que nos permite recorrer las fila o filas obtenida mendiante el nombre del atributo*/
$nroRegistro=$valor;

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))/*bucle para recorrer la fila o filas obtenidas*/
{  



$cliente = utf8_encode($valor['cliente']);    
$num_factura = utf8_encode($valor['num_factura']);    
$Monto = utf8_encode($valor['Monto']);      
$Fecha = utf8_encode($valor['Fecha']);   
$plazo = utf8_encode($valor['plazo']);   
 	$totalPagado=$totalPagado+$Monto;
if($plazo!="ENTREGA"){
$paginacuota.="
<table class='tableRegistroSearch' border='0' cellspacing='0' cellpadding='0'>
<tr id='tbSelecRegistro' name='tdRecaudacionCargada' >
<td id='td_1' style='width:25%' class='td_search'>".$cliente."</td>
<td id='td_2' style='width:25%' class='td_search'>".$num_factura."</td>
<td id='td_3' style='width:25%' class='td_search'>".$Fecha."</td>
<td id='td_4' style='width:25%' class='td_search'>". number_format($Monto,'0',',','.')."</td>
</tr>
</table>";
}else{
	$paginaentrega.="
<table class='tableRegistroSearch' border='0' cellspacing='0' cellpadding='0'>
<tr id='tbSelecRegistro' name='tdRecaudacionCargada' >
<td id='td_1' style='width:25%' class='td_search'>".$cliente."</td>
<td id='td_2' style='width:25%' class='td_search'>".$num_factura."</td>
<td id='td_3' style='width:25%' class='td_search'>".$Fecha."</td>
<td id='td_4' style='width:25%' class='td_search'>". number_format($Monto,'0',',','.')."</td>
</tr>
</table>";
}

}
}

$pagina="";

if($paginaentrega!="" && $paginacuota!=""){
	$pagina="<p class='ptituloZ'>Cobros de Entregas</p>".$paginaentrega."<p class='ptituloZ'>Cobros de Cuotas</p>".$paginacuota;
}
if($paginaentrega!="" && $paginacuota==""){
	$pagina="<p class='ptituloZ'>Cobros de Entregas</p>".$paginaentrega;
}
if($paginaentrega=="" && $paginacuota!=""){
	$pagina="<p class='ptituloZ'>Cobros de Cuotas</p>".$paginacuota;
}

/*Retornamos los datos obtenidos mediante el JSON */      
$informacion =array("1" => "exito","2" => $pagina,"3" =>number_format($totalPagado,'0',',','.'),"4"=>$nroRegistro );
cm_operacion_responder($informacion);
}

function addMasCuotas($cod_venta,$totalPago){
	
	$datosVenta=buscardatosventa($cod_venta);
	echo $datosVenta[16]." - ".$datosVenta[20];
	exit;
	if($totalPago<$datosVenta[1] && $datosVenta[16]>$datosVenta[20]){
	$pendiente=$datosVenta[1]-$totalPago;
	
	
	$fechaInicio=date("Y-m-d");
	$controlPago=0;
	$F=0;
	while($controlPago<=0)
	{
		
	
	
	if($datosVenta[7]=="Mensual")	{
		  $F=$F+1;
			$fecha = strtotime('+'.$F." month",strtotime($fechaInicio));
			
		}
		if($datosVenta[7]=="Semanal")	{
			$F=$F+7;
			$fecha = strtotime('+'.$F." day",strtotime($fechaInicio));
			
		}
		if($datosVenta[7]=="Quincenal")	{
				$F=$F+15;
			$fecha = strtotime('+'.$F." day",strtotime($fechaInicio));
		
		}
	
	
	if($pendiente>$datosVenta[17]){
		$cuotaSobrante=$pendiente-$datosVenta[17];
	$cuotaSobrante=$pendiente-$cuotaSobrante;
	}else{
	$cuotaSobrante=$pendiente;
	$pendiente=0;
	}
	
	echo $cuotaSobrante;
	exit;
	if($controlPago==0){
		//insertarcuotas(($datosVenta[16]+1)."/".($datosVenta[16]+1),$fecha, $cod_venta, $cuotaSobrante, "Pendiente"," ")
	}else{
		
	}
	
	$pendiente=$pendiente-$cuotaSobrante;
	if($pendiente<=0){
		$controlPago=1;
	}
	
	 }
				 
	}
}

function insertarcuotas($plazo, $fechapago, $cod_venta, $Monto, $Esado,$Nro_recibo){
		$mysqli=cm_pago_movil_conectar();
			$consulta="Insert into credito (plazo, 	fechapago, cod_venta, Monto, Esado,Nro_recibo)
			values('$plazo','$fechapago','$cod_venta','$Monto','$Esado','$Nro_recibo')";	

	$stmt = $mysqli->prepare($consulta);

if ( ! $stmt->execute()) {
   cm_operacion_responder(array("1" => "error"));
}
}


function buscardatosventa($codVenta){
	$mysqli=cm_pago_movil_conectar();
	 
		$sql= "Select fecha_venta,total_venta,cod_usuarioFK,cod_clienteFK,num_factura,cod_cobradorFK,TipoVenta,TipoPago,Vendedor1,Vendedor2 ,cod_venta,
		(Select nombre from vendedor where idvendedor=Vendedor1) as nombrevendedor1,
		(Select nombre from vendedor where idvendedor=Vendedor2) as nombrevendedor2,
		(Select nombre_persona from persona where cod_persona=cod_usuarioFK) as usuarionombre,
		(Select concat(nombre_persona,' ',apellido_persona) from persona where cod_persona=cod_clienteFK) as clientenombre,
		(Select nombre_persona from persona where cod_persona=cod_cobradorFK) as cobradornombre,
		(Select count(fechapago) from credito where cod_venta=vt.cod_venta) as cantidadcuota,
		(Select count(fechapago) from credito where cod_venta=vt.cod_venta and Monto>=IFNULL((select count(pg.Monto) from pago pg where pg.cod_venta_fk=vt.cod_venta),0) ) as cuotasCobradas,
		IFNULL((Select Monto from credito where cod_venta=vt.cod_venta  limit 1),0) as Monto,
		IFNULL((select count(pg.Monto) from pago pg where pg.cod_venta_fk=vt.cod_venta),0) as nropagos
		from venta vt where cod_venta=?  ";
		
		
		
		     $datosVenta;
   
   
   $stmt = $mysqli->prepare($sql);
  	$s='s';
//$buscar="".$buscar."";
$stmt->bind_param($s,$codVenta);

if ( ! $stmt->execute()) {
   cm_operacion_responder(array("1" => "error"));
}
 
	$result = $stmt->get_result();
 $valor= mysqli_num_rows($result);
 $nroRegistro= $valor;
 
 if ($valor>0)
 {
	  while ($valor= mysqli_fetch_assoc($result))
	  {
		  
		  
		      $datosVenta[0]=$valor['fecha_venta'];
		  	  $datosVenta[1]=utf8_encode($valor['total_venta']);
		  	  $datosVenta[2]=utf8_encode($valor['cod_usuarioFK']);
		  	  $datosVenta[3]=utf8_encode($valor['cod_clienteFK']);
		  	  $datosVenta[4]=utf8_encode($valor['num_factura']);
		  	  $datosVenta[5]=utf8_encode($valor['cod_cobradorFK']);
		  	  $datosVenta[6]=utf8_encode($valor['TipoVenta']);
		  	  $datosVenta[7]=utf8_encode($valor['TipoPago']);
		  	  $datosVenta[8]=utf8_encode($valor['Vendedor1']);
		  	  $datosVenta[9]=utf8_encode($valor['Vendedor2']);
		  	  $datosVenta[10]=utf8_encode($valor['usuarionombre']);
		  	  $datosVenta[11]=utf8_encode($valor['clientenombre']);
		  	  $datosVenta[12]=utf8_encode($valor['cod_venta']);
		  	  $datosVenta[13]=utf8_encode($valor['cobradornombre']);
		  	  $datosVenta[14]=utf8_encode($valor['nombrevendedor1']);
		  	  $datosVenta[15]=utf8_encode($valor['nombrevendedor2']);
		  	  $datosVenta[16]=utf8_encode($valor['cantidadcuota']);
		  	  $datosVenta[17]=utf8_encode($valor['Monto']);
		  	  $datosVenta[18]=utf8_encode($valor['nropagos']);
		  	  $datosVenta[20]=utf8_encode($valor['cuotasCobradas']);
		
		  	 
		
			  
			  
	  }
 }
 
 
return $datosVenta;
}

/*Buscar */
function buscardatospagos($buscar,$condicion)
{
$mysqli=cm_pago_movil_conectar();
if($condicion=="1"){
	$condicion=" pg.idPago='$buscar'";
}
if($condicion=="2"){
	$condicion=" pg.cod_creditoFK='$buscar'";
}
	
$sql= "select  pg.cod_venta_fk 
 from  pago pg inner join venta vt on vt.cod_venta=pg.cod_venta_fk 
 where ".$condicion;


 $datos[0] = "";   
 
$stmt = $mysqli->prepare($sql);
if ( ! $stmt->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}
$totalPagado=0;
$result = $stmt->get_result();
$valor= mysqli_num_rows($result);
$nroRegistro=$valor;

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))
{  



 $datos[0]= utf8_encode($valor['cod_venta_fk']);    



}
}
return $datos[0];
}





function actualizarTotalVenta($totalinteres, $acobrar, $deudaactual, $fechaactualizacion, $cod_ventaFk){
	
$mysqli=cm_pago_movil_conectar(); 

$consulta1="delete from totalesdeudaventa where cod_ventaFk=?";	
$stmt1 = $mysqli->prepare($consulta1);
$ss='s';
$stmt1->bind_param($ss,$cod_ventaFk); 
if (!$stmt1->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

$consulta1="insert into totalesdeudaventa (totalinteres, acobrar, deudaactual, fechaactualizacion, cod_ventaFk) values (?,?,?,?,?)";	
$stmt1 = $mysqli->prepare($consulta1);
$ss='sssss';
$stmt1->bind_param($ss,$totalinteres, $acobrar, $deudaactual, $fechaactualizacion, $cod_ventaFk); 
if (!$stmt1->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

 cm_operacion_cerrar($mysqli);   

}


function verificar_fecha_expiracion($fecha)
{ 


	$fecha=date_create($fecha);
	$fecha=date_format($fecha,"Y-m-d H:i:s");
	$fecha = strtotime($fecha);

	$fecha_2 = date('Y-m-d H:i:s');
 
$fecha_2=strtotime($fecha_2);

 if($fecha_2>$fecha)
 {
	 return "si";
 }else
 {
	 return "no";
 }

}





function buscardatosdelcredito($codcredito)
{
$mysqli=cm_pago_movil_conectar();

$sql= "select cr.Monto,cr.descuento,
IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito),0) as totalPago,
IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and pg.tipo='Pago Cuota'),0) as totalPagoCredito,
IFNULL((select sum(pg.Monto) from pago pg where pg.cod_creditoFK=cr.idcredito and pg.tipo='Interes'),0) as totalPagoInteres
 from  credito cr  where cr.idcredito='$codcredito' ";
 

$Monto=0;
$descuento=0;
$totalPago=0;
$totalPagoCredito=0;
$totalPagoInteres=0;

$stmt = $mysqli->prepare($sql);
if ( ! $stmt->execute()) {
echo trigger_error('The query execution failed; MySQL said ('.$stmt->errno.') '.$stmt->error, E_USER_ERROR);
exit;
}

$result = $stmt->get_result();
$valor= mysqli_num_rows($result);

if ($valor>0)
{
while ($valor= mysqli_fetch_assoc($result))
{  


$Monto = utf8_encode($valor['Monto']);     
$descuento = utf8_encode($valor['descuento']);  
$totalPago = utf8_encode($valor['totalPago']);  
$totalPagoCredito = utf8_encode($valor['totalPagoCredito']);  
$totalPagoInteres = utf8_encode($valor['totalPagoInteres']);  


}

}

$datos[0]=$Monto;
$datos[1]=$descuento;
$datos[2]=$totalPago;
$datos[3]=$totalPagoCredito;
$datos[4]=$totalPagoInteres;


 cm_operacion_cerrar($mysqli);
return $datos;
}
function buscaroptiontipopago()
{
	$mysqli=cm_pago_movil_conectar();
	
		$sql= "Select * from `tipopago` where estado='Activo' ";
		 $pagina="";  
		 
   
   
   $stmt = $mysqli->prepare($sql);

if ( ! $stmt->execute()) {
   cm_operacion_responder(array("1" => "error"));
}
 
	$result = $stmt->get_result();
 $valor= mysqli_num_rows($result);
 $nroRegistro= $valor;
 
 if ($valor>0)
 {
	  while ($valor= mysqli_fetch_assoc($result))
	  {
		  
		  
		      $codPago=$valor['cod_tipoPago'];
		  	  $nombre=utf8_encode($valor['nombre']);
		  	  $datos=utf8_encode($valor['datos']);
				  	 
		  	 
			    	
			  $pagina.="<option id='$datos' value='$codPago' >".$nombre."</option>";    
			  
	  }
 }
 
 
 cm_operacion_cerrar($mysqli);
 $informacion =array("1" => "exito","2" => $pagina);
cm_operacion_responder($informacion);
}


function obtenerExisteDescuentoInteres($cod_venta)
{
	$mysqli=cm_pago_movil_conectar();
	
		$sql= "Select IFNULL(totalaprobado,0) as totalaprobado from solicituddescuentointeres where cod_ventaFK = '$cod_venta' and estado_uso = 'PENDIENTE' and tipo_pago = 'PARCIAL' LIMIT 1";
		
		/* echo $sql;
		exit; */
		
   
   $stmt = $mysqli->prepare($sql);
   


if ( ! $stmt->execute()) {
   cm_operacion_responder(array("1" => "error"));
}
 $estadoSoli="";
	$result = $stmt->get_result();
 $valor= mysqli_num_rows($result);
 

 $totalaprobado = "";


 if ($valor>0)
 {
	  while ($valor= mysqli_fetch_assoc($result))
	  {
		  	  $totalaprobado=utf8_encode($valor['totalaprobado']);
			  
	  }
 }

 
 cm_operacion_cerrar($mysqli);
return $totalaprobado;	
}





ObtenerDatos($operacion);

?>
