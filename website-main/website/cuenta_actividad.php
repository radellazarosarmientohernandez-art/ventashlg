<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();require_once "conexion.php";
if(!isset($_SESSION["usuario_id"])){header("Location: login.php");exit;}
if(!function_exists("h")){function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,"UTF-8");}}
if(!function_exists("inicialUsuario")){function inicialUsuario($usuario){
 $usuario=(string)$usuario;
 if($usuario==="") return "?";
 $inicial=function_exists("mb_substr")?mb_substr($usuario,0,1,"UTF-8"):substr($usuario,0,1);
 return function_exists("mb_strtoupper")?mb_strtoupper($inicial,"UTF-8"):strtoupper($inicial);
}}
if(!function_exists("longitudTexto")){function longitudTexto($texto){return function_exists("mb_strlen")?mb_strlen($texto,"UTF-8"):strlen($texto);}}
$integrado=isset($integrado)&&$integrado===true;
if(!$integrado){
 $tabRedireccion=$_GET["tab"]??"conversaciones";
 if($tabRedireccion==="mis_intereses")$tabRedireccion="productos_interes";
 if(!in_array($tabRedireccion,["conversaciones","notificaciones","productos_interes"],true))$tabRedireccion="conversaciones";
 $tabCuentaRedireccion=in_array($tabRedireccion,["conversaciones","notificaciones"],true)?"mensajes":$tabRedireccion;$destinoCuenta="mi_cuenta.php?tab=".rawurlencode($tabCuentaRedireccion);
 if(isset($_GET["conversacion"])&&filter_var($_GET["conversacion"],FILTER_VALIDATE_INT))$destinoCuenta.="&conversacion=".(int)$_GET["conversacion"];
 if(isset($_GET["para"])&&trim((string)$_GET["para"])!=="")$destinoCuenta.="&para=".rawurlencode(trim((string)$_GET["para"]));
 header("Location: ".$destinoCuenta,true,302);exit;
}
$yo=(int)$_SESSION["usuario_id"];
// Copia independiente de cada conversación para cada participante.
try {
 $cols=$conexion->query("SHOW COLUMNS FROM mensajes")->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array("oculto_remitente",$cols,true))$conexion->exec("ALTER TABLE mensajes ADD COLUMN oculto_remitente TINYINT(1) NOT NULL DEFAULT 0");
 if(!in_array("oculto_destinatario",$cols,true))$conexion->exec("ALTER TABLE mensajes ADD COLUMN oculto_destinatario TINYINT(1) NOT NULL DEFAULT 0");
  if(!in_array("respuesta_a_id",$cols,true))$conexion->exec("ALTER TABLE mensajes ADD COLUMN respuesta_a_id INT NULL DEFAULT NULL");
 if(!in_array("leido",$cols,true))$conexion->exec("ALTER TABLE mensajes ADD COLUMN leido TINYINT(1) NOT NULL DEFAULT 0");
} catch(Throwable $e) { error_log("No se pudieron preparar las copias privadas: ".$e->getMessage()); }
$esAdmin=(($_SESSION["rol"]??"")==="admin");
if(empty($_SESSION["csrf_token"]))$_SESSION["csrf_token"]=bin2hex(random_bytes(32));
$error="";$destino=trim((string)($_GET["para"]??""));
if($_SERVER["REQUEST_METHOD"]==="POST"){
 if(!hash_equals($_SESSION["csrf_token"],$_POST["csrf_token"]??"")){http_response_code(403);exit("Formulario caducado.");}
 if(($_POST["accion"]??"")==="eliminar_mensajes_visitantes"){
  $ids=array_values(array_unique(array_filter(array_map("intval",$_POST["mensajes_visitantes_ids"]??[]),fn($v)=>$v>0)));
  if($ids){$marks=implode(",",array_fill(0,count($ids),"?"));if($esAdmin){$q=$conexion->prepare("DELETE FROM mensajes_visitantes WHERE id IN ($marks)");$q->execute($ids);}else{$q=$conexion->prepare("DELETE FROM mensajes_visitantes WHERE id IN ($marks) AND vendedor_id=? AND contacto IS NOT NULL AND TRIM(contacto)<>''");$q->execute(array_merge($ids,[$yo]));}}
  header("Location: mi_cuenta.php?tab=mensajes");exit;
 }
  if(($_POST["accion"]??"")==="eliminar_mensaje_anonimo"){
  if(!$esAdmin){http_response_code(403);exit("No tienes permiso para eliminar mensajes anónimos.");}
  $mensajeId=filter_var($_POST["mensaje_id"]??null,FILTER_VALIDATE_INT);
  if($mensajeId){
   $q=$conexion->prepare("DELETE FROM mensajes_visitantes WHERE id=? AND (contacto IS NULL OR TRIM(contacto)='')");
   $q->execute([$mensajeId]);
  }
  header("Location: mi_cuenta.php?tab=mensajes");exit;
 }
 if(($_POST["accion"]??"")==="marcar_visitante_leido"){
  $mensajeId=filter_var($_POST["mensaje_id"]??null,FILTER_VALIDATE_INT);
  if($mensajeId){$q=$conexion->prepare("UPDATE mensajes_visitantes SET leido=1 WHERE id=? AND vendedor_id=? AND contacto IS NOT NULL AND TRIM(contacto) <> ''");$q->execute([$mensajeId,$yo]);}
  header("Location: "."mi_cuenta.php?tab=mensajes");exit;
 }
 if(($_POST["accion"]??"")==="cancelar_interes"){
  $interesId=filter_var($_POST["interes_id"]??null,FILTER_VALIDATE_INT);
  if($interesId){
   $q=$conexion->prepare("DELETE FROM intereses WHERE id=? AND usuario_id=?");
   $q->execute([$interesId,$yo]);
  }
  header("Location: "."mi_cuenta.php?tab=productos_interes");exit;
 }
  if(($_POST["accion"]??"")==="eliminar_conversacion"){
   $otroId=filter_var($_POST["otro_usuario_id"]??null,FILTER_VALIDATE_INT);
   if($otroId&&$otroId!==$yo){
    if($esAdmin){
     $q=$conexion->prepare("DELETE FROM mensajes WHERE (remitente_id=? AND destinatario_id=?) OR (remitente_id=? AND destinatario_id=?)");
     $q->execute([$yo,$otroId,$otroId,$yo]);
    }else{
     $q=$conexion->prepare("UPDATE mensajes SET oculto_remitente=CASE WHEN remitente_id=? THEN 1 ELSE oculto_remitente END, oculto_destinatario=CASE WHEN destinatario_id=? THEN 1 ELSE oculto_destinatario END WHERE (remitente_id=? AND destinatario_id=?) OR (remitente_id=? AND destinatario_id=?)");
     $q->execute([$yo,$yo,$yo,$otroId,$otroId,$yo]);
    }
   }
   header("Location: mi_cuenta.php?tab=mensajes");exit;
  }
  if(($_POST["accion"]??"")==="eliminar_mensaje_chat"){
   $mensajeId=filter_var($_POST["mensaje_id"]??null,FILTER_VALIDATE_INT);
   $otroId=filter_var($_POST["otro_usuario_id"]??null,FILTER_VALIDATE_INT);
   if($mensajeId&&$otroId&&$otroId!==$yo){
    $condicion="id=? AND ((remitente_id=? AND destinatario_id=?) OR (remitente_id=? AND destinatario_id=?))";
    if($esAdmin){
     $q=$conexion->prepare("DELETE FROM mensajes WHERE ".$condicion);
     $q->execute([$mensajeId,$yo,$otroId,$otroId,$yo]);
    }else{
     // El remitente puede retirar el mensaje para ambos solo mientras siga sin leerse.
     $q=$conexion->prepare("DELETE FROM mensajes WHERE id=? AND remitente_id=? AND destinatario_id=? AND leido=0");
     $q->execute([$mensajeId,$yo,$otroId]);
     if($q->rowCount()===0){
      // Si ya fue leído, o si es un mensaje recibido, solo se oculta la copia propia.
      $q=$conexion->prepare("UPDATE mensajes SET oculto_remitente=CASE WHEN remitente_id=? THEN 1 ELSE oculto_remitente END, oculto_destinatario=CASE WHEN destinatario_id=? THEN 1 ELSE oculto_destinatario END WHERE ".$condicion);
      $q->execute([$yo,$yo,$mensajeId,$yo,$otroId,$otroId,$yo]);
     }
    }
   }
   header("Location: mi_cuenta.php?tab=mensajes&conversacion=".(int)$otroId);exit;
  }
  // Envío de mensajes entre usuarios autenticados.
  $destinatarioId=filter_var($_POST["destinatario_id"]??null,FILTER_VALIDATE_INT);
  $textoMensaje=trim((string)($_POST["mensaje"]??""));
   $respuestaAId=filter_var($_POST["respuesta_a_id"]??null,FILTER_VALIDATE_INT);
   if(!$respuestaAId)$respuestaAId=null;
  if(!$destinatarioId||$destinatarioId===$yo||$textoMensaje===""||longitudTexto($textoMensaje)>5000){
   $error="Selecciona un destinatario y escribe un mensaje de hasta 5000 caracteres.";
  }else{
   $q=$conexion->prepare("SELECT id FROM usuarios WHERE id=?");
   $q->execute([$destinatarioId]);
   if(!$q->fetchColumn()){
    $error="El usuario seleccionado no existe.";
   }else{
    if($respuestaAId){
     $q=$conexion->prepare("SELECT id FROM mensajes WHERE id=? AND ((remitente_id=? AND destinatario_id=?) OR (remitente_id=? AND destinatario_id=?))");
     $q->execute([$respuestaAId,$yo,$destinatarioId,$destinatarioId,$yo]);
     if(!$q->fetchColumn())$respuestaAId=null;
    }
    $q=$conexion->prepare("INSERT INTO mensajes(remitente_id,destinatario_id,mensaje,respuesta_a_id) VALUES(?,?,?,?)");
    $q->execute([$yo,$destinatarioId,$textoMensaje,$respuestaAId]);
    header("Location: mi_cuenta.php?tab=mensajes&conversacion=".$destinatarioId);exit;
   }
  }
 }
 $destId=filter_var($_GET["conversacion"]??null,FILTER_VALIDATE_INT);
$chat=[];$persona=null;$usuarios=[];$usuariosConChat=[];$usuariosSinChat=[];$mensajesNoLeidos=0;
try {
 if($destino!==""){$q=$conexion->prepare("SELECT id FROM usuarios WHERE usuario=?");$q->execute([$destino]);$destId=(int)$q->fetchColumn();}
 if($destId&&$destId!==$yo){
  $q=$conexion->prepare("SELECT id,usuario FROM usuarios WHERE id=?");$q->execute([$destId]);$persona=$q->fetch(PDO::FETCH_ASSOC);
  if($persona){
   $q=$conexion->prepare("UPDATE mensajes SET leido=1 WHERE remitente_id=? AND destinatario_id=? AND oculto_destinatario=0");$q->execute([$destId,$yo]);
   $q=$conexion->prepare("SELECT m.*,a.usuario AS remitente,b.usuario AS destinatario,mr.mensaje AS texto_citado,ar.usuario AS autor_citado FROM mensajes m JOIN usuarios a ON a.id=m.remitente_id JOIN usuarios b ON b.id=m.destinatario_id LEFT JOIN mensajes mr ON mr.id=m.respuesta_a_id LEFT JOIN usuarios ar ON ar.id=mr.remitente_id WHERE ((m.remitente_id=? AND m.destinatario_id=? AND m.oculto_remitente=0) OR (m.remitente_id=? AND m.destinatario_id=? AND m.oculto_destinatario=0)) ORDER BY m.fecha_envio ASC");
   $q->execute([$yo,$destId,$destId,$yo]);$chat=$q->fetchAll(PDO::FETCH_ASSOC);
  }
 }
} catch(Throwable $e) {
 error_log("Conversación de Mi cuenta: ".$e->getMessage());
 $error="No se pudo cargar esta conversación. La lista de contactos y las demás secciones siguen disponibles.";
 $chat=[];$persona=null;
}
try {
 $contactos=$conexion->prepare("SELECT u.id,u.usuario,MAX(m.fecha_envio) AS ultimo,SUM(CASE WHEN m.destinatario_id=? AND m.leido=0 THEN 1 ELSE 0 END) AS no_leidos,COUNT(m.id) AS total_mensajes FROM usuarios u LEFT JOIN mensajes m ON (((m.remitente_id=u.id AND m.destinatario_id=? AND m.oculto_destinatario=0) OR (m.destinatario_id=u.id AND m.remitente_id=? AND m.oculto_remitente=0))) WHERE u.id<>? GROUP BY u.id ORDER BY ultimo DESC,u.usuario");
 $contactos->execute([$yo,$yo,$yo,$yo]);$usuarios=$contactos->fetchAll(PDO::FETCH_ASSOC);
 foreach($usuarios as $u){if((int)$u["total_mensajes"]>0)$usuariosConChat[]=$u;else $usuariosSinChat[]=$u;}
} catch(Throwable $e) {
 error_log("Lista de contactos de Mi cuenta: ".$e->getMessage());
 $error="No se pudo cargar la lista de contactos. Comprueba la tabla de mensajes.";
}
try {
 $qNoLeidos=$conexion->prepare("SELECT COUNT(*) FROM mensajes WHERE destinatario_id=? AND leido=0 AND oculto_destinatario=0");$qNoLeidos->execute([$yo]);$mensajesNoLeidos=(int)$qNoLeidos->fetchColumn();
} catch(Throwable $e) {
 error_log("Contador de mensajes de Mi cuenta: ".$e->getMessage());
}
// Nombre interno uniforme: Mensajes se representa como conversaciones.
$tab = $tabActividad ?? ($_GET["tab"] ?? "conversaciones");
if ($tab === "mensajes" || $tab === "notificaciones") $tab = "conversaciones";
if ($tab === "mis_intereses") $tab = "productos_interes";
if (!in_array($tab, ["conversaciones", "personas_interesadas", "productos_interes"], true)) $tab = "conversaciones";
$mensajesVisitantes=[];$intereses=[];$misIntereses=[];
$errorMensajesVisitantes="";$errorIntereses="";$errorMisIntereses="";
try {
 if ($esAdmin) {
  $q=$conexion->prepare("SELECT mv.*,c.titulo,u.usuario AS vendedor FROM mensajes_visitantes mv JOIN contenido c ON c.id=mv.producto_id LEFT JOIN usuarios u ON u.id=mv.vendedor_id ORDER BY mv.fecha_envio DESC");
  $q->execute();
 } else {
  $q=$conexion->prepare("SELECT mv.*,c.titulo,NULL AS vendedor FROM mensajes_visitantes mv JOIN contenido c ON c.id=mv.producto_id WHERE mv.vendedor_id=? ORDER BY mv.fecha_envio DESC");
  $q->execute([$yo]);
 }
 $mensajesVisitantes=$q->fetchAll(PDO::FETCH_ASSOC);
} catch(Throwable $e) {
 error_log("Mensajes de visitantes: ".$e->getMessage());
 $errorMensajesVisitantes="No se pudieron cargar los mensajes de visitantes. Revisa mensajes_visitantes y contenido.";
}
try {
 $q=$conexion->prepare("SELECT i.id,i.fecha,u.id AS usuario_id,u.usuario,c.titulo,c.id AS producto_id,c.precio,(SELECT ci.imagen FROM contenido_imagenes ci WHERE ci.contenido_id=c.id ORDER BY ci.id LIMIT 1) AS portada FROM intereses i JOIN usuarios u ON u.id=i.usuario_id JOIN contenido c ON c.id=i.producto_id WHERE i.vendedor_id=? ORDER BY i.fecha DESC");
 $q->execute([$yo]);$intereses=$q->fetchAll(PDO::FETCH_ASSOC);
} catch(Throwable $e) {
 error_log("Personas interesadas: ".$e->getMessage());
 $errorIntereses="No se pudieron cargar las personas interesadas. Revisa la tabla intereses.";
}
try {
 $q=$conexion->prepare("SELECT i.id,i.fecha,i.vendedor_id,c.id AS producto_id,c.titulo,c.precio,(SELECT ci.imagen FROM contenido_imagenes ci WHERE ci.contenido_id=c.id ORDER BY ci.id LIMIT 1) AS portada,u.usuario AS vendedor FROM intereses i JOIN contenido c ON c.id=i.producto_id LEFT JOIN usuarios u ON u.id=i.vendedor_id WHERE i.usuario_id=? ORDER BY i.fecha DESC");
 $q->execute([$yo]);$misIntereses=$q->fetchAll(PDO::FETCH_ASSOC);
} catch(Throwable $e) {
 error_log("Productos de interés: ".$e->getMessage());
 $errorMisIntereses="No se pudieron cargar los productos de interés. Revisa intereses y contenido_imagenes.";
}
$notificacionesNoLeidas=count(array_filter($mensajesVisitantes,fn($m)=>!empty($m["contacto"])&&(int)$m["leido"]===0));
$totalAvisos=$mensajesNoLeidos+$notificacionesNoLeidas;
?>
<?php if (!$integrado): ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Actividad - VentasHLG</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body class="cuenta-body">
<?php endif; ?>
<?php if(!$integrado): ?><header class="header"><div class="header-principal"><h2><a class="marca" href="index.php"><span class="marca-texto"><span>VentasHLG</span></span></a></h2><nav class="header-usuario"><span class="sesion-identidad"><span class="usuario-sesion"><span class="usuario-avatar"><?=h(inicialUsuario($_SESSION["usuario"]))?></span><span><strong><?=h($_SESSION["usuario"])?></strong><small><?=($_SESSION["rol"]??"")==="admin"?"Administrador":"Miembro"?></small></span></span></span><a class="boton boton-cabecera boton-cabecera-secundario" href="mi_cuenta.php">Mi cuenta</a><a class="boton boton-cabecera boton-cabecera-secundario boton-mensajes" href="mi_cuenta.php?tab=mensajes"><span class="icono-mensajes" aria-hidden="true">✉</span> Notificaciones<?php if($totalAvisos>0):?><span class="contador-notificaciones"><?=$totalAvisos>99?"99+":$totalAvisos?></span><?php endif;?></a><a class="logout" href="cerrar_sesion.php">Cerrar sesión</a></nav></div><span class="etiqueta">Tu actividad</span><h1 class="catalogo-titulo">Notificaciones</h1><p class="catalogo-descripcion">Consulta tus conversaciones, mensajes de visitantes y usuarios interesados en tus productos.</p></header><?php endif; ?>
<?php if(!$integrado): ?><main class="pagina"><?php else: ?><section class="actividad-cuenta"><?php endif; ?>
<?php if(!$integrado): ?>
<nav class="pestanas-mensajes" aria-label="Secciones de actividad">
<a class="pestana-mensajes <?=$tab==="conversaciones"?"activa":""?>" href="mi_cuenta.php?tab=mensajes">Mensajes</a>
<a class="pestana-mensajes <?=$tab==="personas_interesadas"?"activa":""?>" href="mi_cuenta.php?tab=personas_interesadas">Personas Interesadas<?php if(count($intereses)>0):?><span><?=count($intereses)?></span><?php endif;?></a>
<a class="pestana-mensajes <?=$tab==="productos_interes"?"activa":""?>" href="mi_cuenta.php?tab=productos_interes">Productos de Interés<?php if(count($misIntereses)>0):?><span><?=count($misIntereses)?></span><?php endif;?></a>
</nav>
<?php endif; ?>
<?php if($tab==="productos_interes"): ?>
<?php if($errorMisIntereses!==""): ?><div class="error"><?=h($errorMisIntereses)?></div><?php else: ?>
<section class="panel-formulario panel-notificaciones">
<h2>Productos que te interesan</h2>
<p class="ayuda-formulario">Aquí puedes consultar los productos en los que has indicado interés y retirarlo cuando quieras.</p>
<?php if(!$misIntereses): ?>
<p class="ayuda-formulario">Todavía no has indicado interés en ningún producto.</p>
<?php else: ?>
<div class="lista-notificaciones"><?php foreach($misIntereses as $i): ?>
<article class="notificacion-item notificacion-mi-interes">
<div class="interes-producto-fila"><?php if(!empty($i["portada"])): ?><a class="interes-producto-imagen" href="index.php?id=<?=(int)$i["producto_id"]?>" aria-label="Ver <?=h($i["titulo"])?>"><img src="<?=h(urlMiniaturaProducto($i["portada"]))?>" alt="<?=h($i["titulo"])?>" loading="lazy"></a><?php else: ?><div class="interes-producto-imagen sin-imagen" aria-label="Producto sin imagen">Sin imagen</div><?php endif; ?><div class="interes-producto-detalle"><div class="notificacion-meta"><strong><?=h($i["titulo"])?></strong><time>Te interesa desde <?=h($i["fecha"])?></time></div>
<p><b>Vendedor:</b> <?php if(!empty($i["vendedor_id"])): ?><a href="vendedor.php?id=<?=(int)$i["vendedor_id"]?>"><?=h($i["vendedor"]??"Ver vendedor")?></a><?php else: ?><?=h($i["vendedor"]??"Usuario")?><?php endif; ?></p>
<p><b>Precio:</b> <?=number_format((float)$i["precio"],2,",",".")?></p>
<div class="acciones-mi-interes">
<a class="boton boton-secundario" href="index.php?id=<?=(int)$i["producto_id"]?>">Ver producto</a>
<form method="post" onsubmit="return confirm('¿Quieres retirar tu interés de este producto?');">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>">
<input type="hidden" name="accion" value="cancelar_interes">
<input type="hidden" name="interes_id" value="<?=(int)$i["id"]?>">
<button class="boton boton-peligro" type="submit">Ya no me interesa</button>
</form>
</div>
</div>
</article>
<?php endforeach; ?></div>
<?php endif; ?>
</section>
<?php endif; ?>
<?php elseif($tab==="personas_interesadas"): ?>
<?php if(!empty($errorIntereses)): ?><div class="error"><?=h($errorIntereses)?></div><?php else: ?>
<section class="panel-formulario panel-notificaciones"><h2>Personas interesadas en tus productos</h2><p class="ayuda-formulario">Esta información solo está disponible para ti como vendedor de los productos.</p>
<?php if(!$intereses): ?><p class="ayuda-formulario">Todavía no hay personas interesadas en tus productos.</p><?php else: ?><div class="lista-notificaciones"><?php foreach($intereses as $i): ?><article class="notificacion-item notificacion-persona-interesada"><div class="interes-producto-fila"><?php if(!empty($i["portada"])): ?><a class="interes-producto-imagen" href="index.php?id=<?=(int)$i["producto_id"]?>" aria-label="Ver <?=h($i["titulo"])?>"><img src="<?=h(urlMiniaturaProducto($i["portada"]))?>" alt="<?=h($i["titulo"])?>" loading="lazy"></a><?php else: ?><div class="interes-producto-imagen sin-imagen" aria-label="Producto sin imagen">Sin imagen</div><?php endif; ?><div class="interes-producto-detalle"><div class="notificacion-meta"><strong><a href="vendedor.php?id=<?=(int)$i["usuario_id"]?>" title="Ver información de contacto de <?=h($i["usuario"])?>"><?=h($i["usuario"])?></a></strong><time><?=h($i["fecha"])?></time></div><p>Está interesado en <a href="index.php?id=<?=(int)$i["producto_id"]?>"><?=h($i["titulo"])?></a>.</p><div class="acciones-mi-interes"><a class="boton boton-enviar-mensaje" href="mi_cuenta.php?tab=mensajes&amp;para=<?=rawurlencode($i["usuario"])?>">Enviar mensaje</a></div></div></div></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<?php else: ?>
<?php if($error):?><div class="error"><?=h($error)?></div><?php endif;?>
<?php if(!empty($errorMensajesVisitantes)): ?><div class="error"><?=h($errorMensajesVisitantes)?></div><?php else: ?>
<section class="panel-formulario panel-notificaciones"><h2>Mensajes de visitantes</h2><p class="ayuda-formulario"><?=$notificacionesNoLeidas?> mensaje(s) sin leer.</p>
<?php if(!$mensajesVisitantes): ?><p class="ayuda-formulario">Todavía no has recibido mensajes de visitantes.</p><?php else: ?>
<form id="form-eliminar-visitantes" method="post" class="form-seleccion-multiple" onsubmit="return confirm('<?= $esAdmin ? "¿Eliminar definitivamente los mensajes seleccionados para ambos usuarios?" : "¿Eliminar los mensajes seleccionados de tu copia? El otro usuario conservará la suya." ?>');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="eliminar_mensajes_visitantes"><div class="acciones-seleccion"><label><input type="checkbox" id="seleccionar-todos-visitantes"> Seleccionar todos los permitidos</label><button class="boton boton-peligro" type="submit">Eliminar seleccionados</button></div></form>
<div class="lista-notificaciones"><?php foreach($mensajesVisitantes as $m): ?><article class="notificacion-item">
<?php if($esAdmin || !empty($m["contacto"])): ?><label class="selector-elemento"><input type="checkbox" form="form-eliminar-visitantes" name="mensajes_visitantes_ids[]" value="<?=(int)$m["id"]?>"> Seleccionar</label><?php endif; ?>
<div class="notificacion-meta"><strong><?=h($m["contacto"]?$m["nombre"]:"Anónimo")?></strong><time><?=h($m["fecha_envio"])?></time><?php if(!empty($m["contacto"]) && !(int)$m["leido"]): ?><span class="estado-interes">Nuevo</span><?php endif; ?></div>
<p><b>Producto:</b> <a href="index.php?id=<?=(int)$m["producto_id"]?>"><?=h($m["titulo"])?></a><?php if($esAdmin && !empty($m["vendedor"])): ?> · <b>Vendedor:</b> <?=h($m["vendedor"])?><?php endif; ?></p><p><?=nl2br(h($m["mensaje"]))?></p>
<?php if($m["contacto"]): ?><p><b>Contacto para responder:</b> <?php if(filter_var($m["contacto"],FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?=h($m["contacto"])?>"><?=h($m["contacto"])?></a><?php else: ?><a href="tel:<?=h(preg_replace('/[^0-9+]/','',$m["contacto"]))?>"><?=h($m["contacto"])?></a><?php endif; ?></p><?php else: ?><p class="texto-anonimo">Este visitante no dejó datos de contacto. El mensaje es anónimo y no admite respuesta directa.</p><?php endif; ?>
<?php if(!empty($m["contacto"]) && !(int)$m["leido"]): ?><form method="post"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="marcar_visitante_leido"><input type="hidden" name="mensaje_id" value="<?=(int)$m["id"]?>"><button class="boton boton-secundario" type="submit">Marcar como leído</button></form><?php endif; ?>
</article><?php endforeach; ?></div><script>document.getElementById("seleccionar-todos-visitantes")?.addEventListener("change",function(){document.querySelectorAll('input[name="mensajes_visitantes_ids[]"]').forEach(c=>c.checked=this.checked);});</script><?php endif; ?></section><?php endif; ?>

<div class="panel-formulario mensajes-layout"><aside><h2>Conversaciones</h2>
<?php if(!$usuariosConChat):?><p class="ayuda-formulario">Todavía no tienes conversaciones.</p><?php endif;?>
<?php foreach($usuariosConChat as $u):?><a class="contacto-mensaje <?=$destId===(int)$u["id"]?"activo":""?>" href="mi_cuenta.php?tab=mensajes&conversacion=<?=(int)$u["id"]?>"><?=h($u["usuario"])?><?php if((int)$u["no_leidos"]>0):?><span class="contador-contacto" aria-label="<?= (int)$u["no_leidos"] ?> mensajes sin leer"><?= (int)$u["no_leidos"]>99?"99+":(int)$u["no_leidos"] ?></span><?php endif;?></a><?php endforeach;?>
<h3 class="subtitulo-contactos">Otros usuarios</h3>
<?php if(!$usuariosSinChat):?><p class="ayuda-formulario">No hay otros usuarios disponibles.</p><?php endif;?>
<?php foreach($usuariosSinChat as $u):?><a class="contacto-mensaje contacto-sin-chat <?=$destId===(int)$u["id"]?"activo":""?>" href="mi_cuenta.php?tab=mensajes&amp;conversacion=<?=(int)$u["id"]?>"><?=h($u["usuario"])?></a><?php endforeach;?></aside>
<section class="conversacion"><?php if($persona):?><div class="cabecera-conversacion"><h2>Conversación con <a href="vendedor.php?id=<?=(int)$persona["id"]?>"><?=h($persona["usuario"])?></a></h2><?php if($chat):?><form method="post" onsubmit="return confirm('<?= $esAdmin ? "¿Eliminar definitivamente esta conversación para ambos usuarios?" : "¿Eliminar tu copia de esta conversación? El otro usuario conservará sus mensajes." ?>');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="eliminar_conversacion"><input type="hidden" name="otro_usuario_id" value="<?=(int)$persona["id"]?>"><button class="boton boton-peligro boton-eliminar-chat" type="submit">Eliminar Conversación</button></form><?php endif;?></div><?php if($chat): ?><div class="lista-mensajes"><?php foreach($chat as $m):?><article class="burbuja-mensaje <?=(int)$m["remitente_id"]===$yo?"propio":""?>"><div class="contenido-burbuja-mensaje"><?php if(!empty($m["texto_citado"])): ?><div class="cita-mensaje-chat"><strong><?=h($m["autor_citado"]??"Mensaje")?></strong><span><?=nl2br(h($m["texto_citado"]))?></span></div><?php endif; ?><p class="texto-mensaje-chat"><?=nl2br(h($m["mensaje"]))?></p><small><?=h($m["fecha_envio"])?><?php if((int)$m["remitente_id"]===$yo): ?> · <span class="estado-lectura-mensaje"><?= (int)$m["leido"] ? "✓✓ Leído" : "✓ Enviado" ?></span><?php endif; ?></small></div><div class="acciones-mensaje-chat"><button class="accion-mensaje-chat" type="button" data-mensaje-id="<?=(int)$m["id"]?>" data-autor-citado="<?=h($m["remitente"])?>" data-responder-mensaje="<?=h($m["mensaje"])?>" title="Responder" aria-label="Responder mensaje">↩</button><button class="accion-mensaje-chat" type="button" data-copiar-mensaje="<?=h($m["mensaje"])?>" title="Copiar texto" aria-label="Copiar texto">⧉</button><form method="post" onsubmit="return confirm('<?= $esAdmin ? "¿Eliminar definitivamente este mensaje para ambos usuarios?" : (((int)$m["remitente_id"]===$yo && !(int)$m["leido"]) ? "¿Retirar este mensaje para ambos usuarios? Desaparecerá de las dos copias." : "¿Eliminar este mensaje de tu copia? El otro usuario conservará la suya.") ?>');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="eliminar_mensaje_chat"><input type="hidden" name="mensaje_id" value="<?=(int)$m["id"]?>"><input type="hidden" name="otro_usuario_id" value="<?=(int)$persona["id"]?>"><button class="accion-mensaje-chat accion-eliminar-mensaje" type="submit" title="<?= $esAdmin || ((int)$m["remitente_id"]===$yo && !(int)$m["leido"]) ? "Eliminar para ambos" : "Eliminar mi copia" ?>" aria-label="<?= $esAdmin || ((int)$m["remitente_id"]===$yo && !(int)$m["leido"]) ? "Eliminar mensaje para ambos" : "Eliminar mi copia" ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg></button></form></div></article><?php endforeach;?></div><?php endif; ?>
<form method="post" class="form-enviar-mensaje"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="destinatario_id" value="<?=(int)$persona["id"]?>"><input type="hidden" name="respuesta_a_id" id="respuesta_a_id" value=""><div class="vista-previa-cita" id="vista_previa_cita" hidden><div class="vista-previa-cita-cabecera"><strong id="autor_mensaje_citado">Respondiendo a</strong><button type="button" id="cancelar_cita" aria-label="Cancelar respuesta">×</button></div><p id="texto_mensaje_citado"></p></div><label for="mensaje">Escribe un mensaje</label><textarea id="mensaje" name="mensaje" rows="4" maxlength="5000" required></textarea><button class="boton boton-enviar-mensaje" type="submit">Enviar mensaje</button></form><script>
const campoRespuesta=document.getElementById("respuesta_a_id"),vistaCita=document.getElementById("vista_previa_cita"),textoCitado=document.getElementById("texto_mensaje_citado"),autorCitado=document.getElementById("autor_mensaje_citado"),campoMensaje=document.getElementById("mensaje");
function cancelarCita(){campoRespuesta.value="";vistaCita.hidden=true;textoCitado.textContent="";autorCitado.textContent="Respondiendo a";}
document.getElementById("cancelar_cita")?.addEventListener("click",cancelarCita);
document.querySelectorAll("[data-responder-mensaje]").forEach(b=>b.addEventListener("click",()=>{campoRespuesta.value=b.dataset.mensajeId;textoCitado.textContent=b.dataset.responderMensaje;autorCitado.textContent="Respondiendo a "+(b.dataset.autorCitado||"mensaje");vistaCita.hidden=false;campoMensaje.focus();}));
document.querySelectorAll("[data-copiar-mensaje]").forEach(b=>b.addEventListener("click",async()=>{const texto=b.dataset.copiarMensaje;try{await navigator.clipboard.writeText(texto);b.title="Texto copiado";b.classList.add("copiado");setTimeout(()=>{b.title="Copiar texto";b.classList.remove("copiado");},1400);}catch(e){const t=document.createElement("textarea");t.value=texto;document.body.appendChild(t);t.select();try{document.execCommand("copy");b.title="Texto copiado";}finally{t.remove();}}}));
</script>
<?php else:?><div class="estado-vacio"><h2>Selecciona un usuario</h2><p>Elige un contacto para ver tu conversación o vuelve al catálogo para explorar productos.</p></div><?php endif;?></section></div><?php endif; ?><?php if($integrado): ?></section><?php else: ?></main><footer class="site-footer"><span>&copy; <?= date("Y") ?> VentasHLG</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer></body></html><?php endif; ?>