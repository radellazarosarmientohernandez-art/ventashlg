<?php
session_start();
require_once "conexion.php";
require_once "miniaturas_utils.php";
if (!isset($_SESSION["usuario_id"],$_SESSION["usuario"]) || ($_SESSION["rol"]??"")!=="admin") {
    http_response_code(403); exit("Acceso exclusivo para administradores.");
}
if ($_SERVER["REQUEST_METHOD"]!=="POST" || !hash_equals($_SESSION["csrf_token"]??"",$_POST["csrf_token"]??"")) {
    http_response_code(403); exit("Solicitud no válida. Vuelve a Mi cuenta.");
}
$q=$conexion->query("SELECT DISTINCT imagen FROM contenido_imagenes");
$nombres=$q->fetchAll(PDO::FETCH_COLUMN);
$creadas=0; $existentes=0; $fallidas=0; $ahorro=0;
foreach($nombres as $nombre) {
    $base=basename((string)$nombre);
    if($base==="" || $base!==(string)$nombre) { $fallidas++; continue; }
    $original=__DIR__."/uploads/".$base;
    if(!is_file($original)) { $fallidas++; continue; }
    $antes=(int)filesize($original);
    if(generarMiniaturaProducto($original,$base,360,true)) {
        $mini=urlMiniaturaProducto($base);
        $ruta=__DIR__."/".str_replace("%2F","/",rawurldecode($mini));
        if(is_file($ruta)) $ahorro+=max(0,$antes-(int)filesize($ruta));
        $creadas++;
    } else $fallidas++;
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Miniaturas - VentasHLG</title><link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__."/styles/estilos.css") ?>"></head>
<body><main class="pagina"><section class="panel-formulario"><h1>Miniaturas del catálogo</h1><p>Se regeneran las miniaturas a un máximo de 360 píxeles por lado. Las fotografías originales permanecen intactas.</p>
<p>Miniaturas nuevas: <strong><?= (int)$creadas ?></strong></p><p>Miniaturas omitidas por error: <strong><?= (int)$existentes ?></strong></p><p>No procesadas: <strong><?= (int)$fallidas ?></strong></p>
<p>Reducción estimada de tamaño en las imágenes procesadas: <strong><?= number_format($ahorro/1048576,2) ?> MB</strong></p>
<p>Las fotografías originales no se modificaron.</p><a class="boton" href="mi_cuenta.php?tab=perfil">Volver a Mi cuenta</a></section></main></body></html>