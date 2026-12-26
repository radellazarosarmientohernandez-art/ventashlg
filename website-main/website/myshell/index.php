<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../conexion.php';

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$allowedTasks = [
    'status' => 'Estado del cliente',
    'hostname' => 'Nombre del equipo',
    'uptime' => 'Tiempo encendido',
    'disk_usage' => 'Uso del disco',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('Formulario caducado.');
    }
    $action = (string)($_POST['action'] ?? '');
    $id = trim((string)($_POST['id_cliente'] ?? ''));
    try {
        if ($action === 'rename' && $id !== '') {
            $name = trim((string)($_POST['nombre'] ?? ''));
            if (mb_strlen($name) > 120) throw new RuntimeException('El nombre no puede superar 120 caracteres.');
            $q = $conexion->prepare('UPDATE myshell_clientes SET nombre = ? WHERE id_cliente = ?');
            $q->execute([$name, $id]);
        } elseif ($action === 'send' && $id !== '') {
            $task = (string)($_POST['cmd'] ?? '');
            if (!array_key_exists($task, $allowedTasks)) throw new RuntimeException('Selecciona una tarea permitida.');
            $q = $conexion->prepare('UPDATE myshell_clientes SET cmd = ? WHERE id_cliente = ?');
            $q->execute([$task, $id]);
        } elseif ($action === 'clear' && $id !== '') {
            $q = $conexion->prepare("UPDATE myshell_clientes SET output = '' WHERE id_cliente = ?");
            $q->execute([$id]);
        } elseif ($action === 'clear_all') {
            $conexion->exec("UPDATE myshell_clientes SET output = ''");
        } else {
            throw new RuntimeException('Solicitud no válida.');
        }
        header('Location: index.php' . ($id !== '' ? '?id=' . rawurlencode($id) : ''));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$q = $conexion->query('SELECT id_cliente, nombre, cmd FROM myshell_clientes ORDER BY nombre, id_cliente');
$clientes = $q->fetchAll(PDO::FETCH_ASSOC);
$selected = trim((string)($_GET['id'] ?? ''));
$exists = false;
foreach ($clientes as $c) if ($c['id_cliente'] === $selected) $exists = true;
if (!$exists) $selected = $clientes ? (string)$clientes[0]['id_cliente'] : '';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MyShell - VentasHLG</title>
<link rel="stylesheet" href="../styles/estilos.css?v=<?= filemtime(__DIR__ . '/../styles/estilos.css') ?>">
<style>
.myshell-wrap{max-width:1100px;margin:28px auto;padding:0 18px}.myshell-panel{background:#fff;border:1px solid #dce4ee;border-radius:12px;padding:20px;margin:16px 0}.myshell-grid{display:grid;grid-template-columns:minmax(220px,1fr) 2fr;gap:18px}.myshell-log{width:100%;min-height:340px;resize:vertical;background:#101923;color:#dce9f7;border:1px solid #34465a;border-radius:8px;padding:14px;font:13px/1.55 monospace;white-space:pre;overflow:auto}.myshell-field{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:7px;margin:6px 0 12px}.myshell-actions{display:flex;gap:10px;flex-wrap:wrap}.myshell-muted{color:#64748b;font-size:.9rem}.myshell-danger{background:#a83232!important;color:#fff!important}@media(max-width:700px){.myshell-grid{grid-template-columns:1fr}}
</style>
</head>
<body class="cuenta-body">
<?php $paginaActiva='myshell'; $tituloCabecera='MyShell'; $descripcionCabecera='Administración de clientes y registros de actividad.'; require __DIR__ . '/../includes/header.php'; ?>
<main class="myshell-wrap">
<?php if (!empty($error)): ?><p class="error"><?=h($error)?></p><?php endif; ?>
<div class="myshell-panel">
    <h2>Clientes registrados</h2>
    <?php if (!$clientes): ?><p class="myshell-muted">Todavía no hay clientes. Se registrarán automáticamente cuando se conecten.</p>
    <?php else: ?>
    <form method="get">
        <label for="cliente">Seleccionar cliente</label>
        <select class="myshell-field" id="cliente" name="id" onchange="this.form.submit()">
        <?php foreach ($clientes as $c): ?>
            <option value="<?=h($c['id_cliente'])?>" <?=$selected===$c['id_cliente']?'selected':''?>><?=h($c['nombre'] !== '' ? $c['nombre'] : '(Sin nombre)')?> — <?=h($c['id_cliente'])?></option>
        <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
</div>

<?php if ($selected !== ''): ?>
<div class="myshell-grid">
<section class="myshell-panel">
    <h2>Datos del cliente</h2>
    <p><strong>ID:</strong> <?=h($selected)?></p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
        <input type="hidden" name="action" value="rename">
        <input type="hidden" name="id_cliente" value="<?=h($selected)?>">
        <label for="nombre">Nombre asignado por el administrador</label>
        <?php $currentName=''; foreach($clientes as $c) if($c['id_cliente']===$selected) $currentName=$c['nombre']; ?>
        <input class="myshell-field" id="nombre" name="nombre" maxlength="120" value="<?=h($currentName)?>" placeholder="Nombre descriptivo">
        <button type="submit">Guardar nombre</button>
    </form>
    <hr>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
        <input type="hidden" name="action" value="send">
        <input type="hidden" name="id_cliente" value="<?=h($selected)?>">
        <label for="cmd">Tarea autorizada</label>
        <select class="myshell-field" id="cmd" name="cmd">
        <?php foreach($allowedTasks as $value=>$label): ?><option value="<?=h($value)?>"><?=h($label)?></option><?php endforeach; ?>
        </select>
        <button type="submit">Enviar tarea</button>
    </form>
</section>
<section class="myshell-panel">
    <h2>Registro de salida</h2>
    <textarea class="myshell-log" id="myshell-output" readonly spellcheck="false">Cargando registro...</textarea>
    <p class="myshell-muted" id="myshell-status">Actualización automática cada 3 segundos.</p>
    <div class="myshell-actions">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
            <input type="hidden" name="action" value="clear">
            <input type="hidden" name="id_cliente" value="<?=h($selected)?>">
            <button class="myshell-danger" type="submit">Limpiar log del cliente</button>
        </form>
    </div>
</section>
</div>
<?php endif; ?>

<div class="myshell-panel">
    <form method="post" onsubmit="return confirm('¿Limpiar el log de todos los clientes?');">
        <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
        <input type="hidden" name="action" value="clear_all">
        <button class="myshell-danger" type="submit">Limpiar todos los logs</button>
    </form>
</div>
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
     const data = await response.json();
     if (!data.ok) throw new Error(data.error || 'Error');
     const old = area.value;
     area.value = data.output || '';
     if (old !== area.value) area.scrollTop = area.scrollHeight;
     status.textContent = 'Actualizado: ' + new Date().toLocaleTimeString();
   } catch (e) { status.textContent = 'No se pudo actualizar: ' + e.message; }
 }
 refreshLog();
 setInterval(refreshLog, 3000);
})();
</script>
<?php endif; ?>
</body></html>
