<?php
/** Miniaturas independientes para las tarjetas del catálogo. */
function generarMiniaturaProducto($rutaOriginal, $nombreOriginal, $maxLado = 360, $forzar = false) {
    if (!extension_loaded("gd") || !is_file($rutaOriginal)) return false;
    $info = @getimagesize($rutaOriginal);
    if (!$info || empty($info[0]) || empty($info[1])) return false;
    $mime = $info["mime"] ?? "";
    switch ($mime) {
        case "image/jpeg": $origen = @imagecreatefromjpeg($rutaOriginal); break;
        case "image/png": $origen = @imagecreatefrompng($rutaOriginal); break;
        case "image/gif": $origen = @imagecreatefromgif($rutaOriginal); break;
        case "image/webp": $origen = function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($rutaOriginal) : false; break;
        default: return false;
    }
    if (!$origen) return false;
    $ancho=(int)$info[0]; $alto=(int)$info[1];
    $escala=min(1, $maxLado/max($ancho,$alto));
    $w=max(1,(int)round($ancho*$escala)); $h=max(1,(int)round($alto*$escala));
    $destino=imagecreatetruecolor($w,$h);
    if (!$destino) { imagedestroy($origen); return false; }
    $blanco=imagecolorallocate($destino,255,255,255);
    imagefill($destino,0,0,$blanco);
    imagecopyresampled($destino,$origen,0,0,0,0,$w,$h,$ancho,$alto);
    $dir=__DIR__."/uploads/miniaturas";
    if (!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)) {
        imagedestroy($destino); imagedestroy($origen); return false;
    }
    $base=basename((string)$nombreOriginal);
    $webp=function_exists("imagewebp");
    $ext=$webp?"webp":"jpg";
    $ruta=$dir."/".$base.".".$ext;
    $tmp=$ruta.".tmp";
    $ok=$webp ? @imagewebp($destino,$tmp,78) : @imagejpeg($destino,$tmp,78);
    imagedestroy($destino); imagedestroy($origen);
    if (!$ok || !is_file($tmp) || filesize($tmp)<=0) { @unlink($tmp); return false; }
    if (!@rename($tmp,$ruta)) { @unlink($tmp); return false; }
    @unlink($dir."/".$base.".".($webp?"jpg":"webp"));
    return true;
}
function urlMiniaturaProducto($nombreOriginal) {
    $base=basename((string)$nombreOriginal);
    if ($base==="" || $base==="." || $base==="..") return "uploads/";
    $dir=__DIR__."/uploads/miniaturas/";
    if (is_file($dir.$base.".webp")) return "uploads/miniaturas/".rawurlencode($base).".webp";
    if (is_file($dir.$base.".jpg")) return "uploads/miniaturas/".rawurlencode($base).".jpg";
    return "uploads/".rawurlencode($base);
}
function borrarMiniaturaProducto($nombreOriginal) {
    $base=basename((string)$nombreOriginal);
    if ($base==="" || $base==="." || $base==="..") return;
    $dir=__DIR__."/uploads/miniaturas/";
    foreach (["webp","jpg"] as $ext) { $ruta=$dir.$base.".".$ext; if (is_file($ruta)) @unlink($ruta); }
}
