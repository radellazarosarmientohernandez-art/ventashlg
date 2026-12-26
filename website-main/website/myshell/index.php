<?php
declare(strict_types=1);
session_start();
if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$clientsDir = __DIR__ . '/clientes';
if (!is_dir($clientsDir) && !mkdir($clientsDir, 0755, true) && !is_dir($clientsDir)) {
    http_response_code(500); exit('No se pudo crear la carpeta de clientes.');
}
$htaccess = $clientsDir . '/.htaccess';
if (!is_file($htaccess)) file_put_contents($htaccess, "Require all denied\n", LOCK_EX);

$allowedTasks = [
    'status' => 'Estado del cliente',
    'hostname' => 'Nombre del equipo',
    'uptime' => 'Tiempo encendido',
    'disk_usage' => 'Uso del disco',
];
function valid_id(string $id): bool { return (bool)preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $id); }
function client_dir(string $base, string $id): string { return $base . '/' . $id; }
function atomic_text(string $path, string $text): void {
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
    if (file_put_contents($tmp, $text, LOCK_EX) === false) throw new RuntimeException('No se pudo escribir el archivo.');
    if (!rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('No se pudo publicar el archivo.'); }
}
function list_clients(string $base): array {
    $items = [];
    foreach (scandir($base) ?: [] as $id) {
        if ($id === '.' || $id === '..' || !valid_id($id)) continue;
        $dir = client_dir($base, $id);
        if (!is_dir($dir)) continue;
        $nameFile = $dir . '/name.txt';
        $name = is_file($nameFile) ? trim((string)file_get_contents($nameFile)) : '';
        $cmdFile = $dir . '/cmd.txt';
        $pending = is_file($cmdFile) && trim((string)file_get_contents($cmdFile)) !== '';
        $items[] = ['id'=>$id, 'nombre'=>$name, 'pending'=>$pending];
    }
    usort($items, static fn($a,$b) => strcasecmp($a['nombre'] ?: $a['id'], $b['nombre'] ?: $b['id']));
    return $items;
}

$error = '';
$selected = trim((string)($_GET['id'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('Formulario caducado.');
    }
    $action = (string)($_POST['action'] ?? '');
    $id = trim((string)($_POST['id_cliente'] ?? ''));
    try {
        if ($action === 'clear_all') {
            foreach (list_clients($clientsDir) as $client) {
                $file = client_dir($clientsDir, $client['id']) . '/output.txt';
                if (is_file($file)) file_put_contents($file, '', LOCK_EX);
            }
        } else {
            if (!valid_id($id) || !is_dir(client_dir($clientsDir, $id))) throw new RuntimeException('Cliente no encontrado.');
            $dir = client_dir($clientsDir, $id);
            if ($action === 'rename') {
                $name = trim((string)($_POST['nombre'] ?? ''));
                if (mb_strlen($name) > 120) throw new RuntimeException('El nombre no puede superar 120 caracteres.');
                atomic_text($dir . '/name.txt', $name);
            } elseif ($action === 'send') {
                $task = (string)($_POST['cmd'] ?? '');
                if (!array_key_exists($task, $allowedTasks)) throw new RuntimeException('Selecciona una tarea permitida.');
                atomic_text($dir . '/cmd.txt', $task);
            } elseif ($action === 'clear') {
                $file = $dir . '/output.txt';
                if (file_put_contents($file, '', LOCK_EX) === false) throw new RuntimeException('No se pudo limpiar el registro.');
            } else {
                throw new RuntimeException('Solicitud no válida.');
            }
        }
        header('Location: index.php' . ($id !== '' ? '?id=' . rawurlencode($id) : ''));
        exit;
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$clientes = list_clients($clientsDir);
$exists = false;
foreach ($clientes as $c) if ($c['id'] === $selected) $exists = true;
if (!$exists) $selected = $clientes ? (string)$clientes[0]['id'] : '';
$currentName = '';
foreach ($clientes as $c) if ($c['id'] === $selected) $currentName = $c['nombre'];
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MyShell - VentasHLG</title>
<link rel="stylesheet" href="../styles/estilos.css?v=<?= is_file(__DIR__ . '/../styles/estilos.css') ? filemtime(__DIR__ . '/../styles/estilos.css') : time() ?>">
<style>
.myshell-wrap{max-width:1100px;margin:28px auto;padding:0 18px}.myshell-panel{background:#fff;border:1px solid #dce4ee;border-radius:12px;padding:20px;margin:16px 0}.myshell-grid{display:grid;grid-template-columns:minmax(220px,1fr) 2fr;gap:18px}.myshell-log{width:100%;min-height:340px;resize:vertical;background:#101923;color:#dce9f7;border:1px solid #34465a;border-radius:8px;padding:14px;font:13px/1.55 monospace;white-space:pre;overflow:auto}.myshell-field{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:7px;margin:6px 0 12px}.myshell-actions{display:flex;gap:10px;flex-wrap:wrap}.myshell-muted{color:#64748b;font-size:.9rem}.myshell-danger{background:#a83232!important;color:#fff!important}@media(max-width:700px){.myshell-grid{grid-template-columns:1fr}}
</style>
</head>
<body class="cuenta-body">
<?php $paginaActiva='myshell'; $tituloCabecera='MyShell'; $descripcionCabecera='Administración de clientes y registros de actividad.'; require __DIR__ . '/../includes/header.php'; ?>
<main class="myshell-wrap">
<?php if ($error !== ''): ?><p class="error"><?=h($error)?></p><?php endif; ?>
<div class="myshell-panel">
<h2>Clientes registrados</h2>
<?php if (!$clientes): ?><p class="myshell-muted">Todavía no hay clientes. Se registrarán automáticamente cuando se conecten por FTP.</p>
<?php else: ?>
<form method="get"><label for="cliente">Seleccionar cliente</label>
<select class="myshell-field" id="cliente" name="id" onchange="this.form.submit()">
<?php foreach ($clientes as $c): ?>
<option value="<?=h($c['id'])?>" <?=$selected===$c['id']?'selected':''?>><?=h($c['nombre'] !== '' ? $c['nombre'] : '(Sin nombre)')?> — <?=h($c['id'])?><?=$c['pending']?' — (tarea pendiente)':''?></option>
<?php endforeach; ?>
</select></form>
<?php endif; ?>
</div>
<?php if ($selected !== ''): ?>
<div class="myshell-grid">
<section class="myshell-panel">
<h2>Datos del cliente</h2><p><strong>ID:</strong> <?=h($selected)?></p>
<form method="post">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="rename"><input type="hidden" name="id_cliente" value="<?=h($selected)?>">
<label for="nombre">Nombre asignado por el administrador</label>
<input class="myshell-field" id="nombre" name="nombre" maxlength="120" value="<?=h($currentName)?>" placeholder="Nombre descriptivo">
<button type="submit">Guardar nombre</button></form>
<hr>
<form method="post">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="send"><input type="hidden" name="id_cliente" value="<?=h($selected)?>">
<label for="cmd">Tarea autorizada</label><select class="myshell-field" id="cmd" name="cmd">
<?php foreach($allowedTasks as $value=>$label): ?><option value="<?=h($value)?>"><?=h($label)?></option><?php endforeach; ?>
</select><button type="submit">Enviar tarea</button></form>
</section>
<section class="myshell-panel">
<h2>Registro de salida</h2><textarea class="myshell-log" id="myshell-output" readonly spellcheck="false">Cargando registro...</textarea>
<p class="myshell-muted" id="myshell-status">Actualización automática cada 3 segundos.</p>
<div class="myshell-actions"><form method="post">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="clear"><input type="hidden" name="id_cliente" value="<?=h($selected)?>">
<button class="myshell-danger" type="submit">Limpiar log del cliente</button></form></div>
</section></div>
<?php endif; ?>
<div class="myshell-panel"><form method="post" onsubmit="return confirm('¿Limpiar el log de todos los clientes?');">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="clear_all"><button class="myshell-danger" type="submit">Limpiar todos los logs</button></form></div>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
<?php if ($selected !== ''): ?>
<script>
(() => {
 const id = <?=json_encode($selected, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const area = document.getElementById('myshell-output');
 const status = document.getElementById('myshell-status');
 async function refreshLog() {
   try {
     const response = await fetch('log.php?id=' + encodeURIComponent(id), {credentials:'same-origin',cache:'no-store'});
     if (!response.ok) throw new Error('HTTP ' + response.status);
     const value = await response.text();
     const old = area.value; area.value = value;
     if (old !== area.value) area.scrollTop = area.scrollHeight;
     status.textContent = 'Actualizado: ' + new Date().toLocaleTimeString();
   } catch (e) { status.textContent = 'No se pudo actualizar: ' + e.message; }
 }
 refreshLog(); setInterval(refreshLog, 3000);
})();
</script>
<?php endif; ?>
</body></html>
