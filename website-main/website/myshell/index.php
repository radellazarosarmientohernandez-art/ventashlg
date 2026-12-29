<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function valid_id(string $id): bool {
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id);
}
function client_dir(string $base, string $id): string {
    return $base . '/' . strtolower($id);
}
function list_clients(string $base): array {
    $items = [];
    foreach (scandir($base) ?: [] as $id) {
        if ($id === '.' || $id === '..' || !valid_id($id)) continue;
        $dir = client_dir($base, $id);
        if (!is_dir($dir)) continue;

        $nameFile = $dir . '/name.txt';
        $statusFile = $dir . '/status.txt';
        $cmdFile = $dir . '/cmd.txt';

        $items[] = [
            'id' => strtolower($id),
            'nombre' => is_file($nameFile) ? trim((string)file_get_contents($nameFile)) : '',
            'pending' => is_file($cmdFile) && trim((string)file_get_contents($cmdFile)) !== '',
            'status' => is_file($statusFile) ? trim((string)file_get_contents($statusFile)) : '',
        ];
    }
    usort($items, static fn($a, $b) => strcasecmp($a['nombre'] ?: $a['id'], $b['nombre'] ?: $b['id']));
    return $items;
}

$clientsDir = __DIR__ . '/clientes';
if (!is_dir($clientsDir) && !mkdir($clientsDir, 0755, true) && !is_dir($clientsDir)) {
    http_response_code(500);
    exit('No se pudo crear la carpeta de clientes.');
}
$clientsHtaccess = $clientsDir . '/.htaccess';
if (!is_file($clientsHtaccess)) {
    @file_put_contents($clientsHtaccess, "Require all denied\n");
}

$error = '';
$selected = strtolower(trim((string)($_GET['id'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Formulario caducado.');
    }

    $action = (string)($_POST['action'] ?? '');
    $id = strtolower(trim((string)($_POST['id_cliente'] ?? '')));
    $selected = $id;

    try {
        if (!valid_id($id) || !is_dir(client_dir($clientsDir, $id))) {
            throw new RuntimeException('Cliente no encontrado.');
        }

        $dir = client_dir($clientsDir, $id);

        if ($action === 'rename') {
            $name = trim((string)($_POST['nombre'] ?? ''));
            if (function_exists('mb_strlen') ? mb_strlen($name) > 120 : strlen($name) > 360) {
                throw new RuntimeException('El nombre no puede superar 120 caracteres.');
            }
            if (file_put_contents($dir . '/name.txt', $name) === false) {
                throw new RuntimeException('No se pudo guardar el nombre.');
            }
            header('Location: index.php?id=' . rawurlencode($id));
            exit;
        }

        if ($action === 'send') {
            $command = (string)($_POST['cmd'] ?? '');
            if (trim($command) === '') {
                throw new RuntimeException('Escribe un comando antes de enviarlo.');
            }

            $cmdFile = $dir . '/cmd.txt';
            $pending = is_file($cmdFile) ? (string)file_get_contents($cmdFile) : '';
            if (trim($pending) !== '') {
                $error = 'El cliente todavía no ha recogido el comando pendiente. Espera a que cmd.txt quede vacío antes de enviar otro.';
            } elseif (file_put_contents($cmdFile, $command) === false) {
                throw new RuntimeException('No se pudo escribir el comando.');
            } else {
                header('Location: index.php?id=' . rawurlencode($id));
                exit;
            }
        } else {
            if ($action !== 'rename') {
                throw new RuntimeException('Solicitud no válida.');
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$clientes = list_clients($clientsDir);
$exists = false;
foreach ($clientes as $client) {
    if ($client['id'] === $selected) $exists = true;
}
if (!$exists) {
    $selected = $clientes ? (string)$clientes[0]['id'] : '';
}

$currentName = '';
$currentStatus = '';
$currentPending = false;
foreach ($clientes as $client) {
    if ($client['id'] === $selected) {
        $currentName = $client['nombre'];
        $currentStatus = $client['status'];
        $currentPending = $client['pending'];
        break;
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MyShell - VentasHLG</title>
<link rel="stylesheet" href="../styles/estilos.css?v=<?= is_file(__DIR__ . '/../styles/estilos.css') ? filemtime(__DIR__ . '/../styles/estilos.css') : time() ?>">
<style>
.myshell-wrap{max-width:1120px;margin:28px auto;padding:0 18px}
.myshell-panel{background:#fff;border:1px solid #dce4ee;border-radius:12px;padding:20px;margin:16px 0}
.myshell-grid{display:grid;grid-template-columns:minmax(250px,1fr) 2fr;gap:18px}
.myshell-field{display:block;width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:7px;margin:7px 0 14px;font:inherit}
.myshell-command{min-height:115px;resize:vertical}
.myshell-log{width:100%;min-height:380px;box-sizing:border-box;resize:vertical;background:#101923;color:#dce9f7;border:1px solid #34465a;border-radius:8px;padding:14px;font:13px/1.55 monospace;white-space:pre;overflow:auto}
.myshell-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.myshell-muted{color:#64748b;font-size:.9rem}
.myshell-state{padding:9px 12px;border-radius:7px;background:#eef4fa;color:#334155;margin:10px 0}
.myshell-error{padding:12px 14px;border-radius:8px;background:#fff1f0;border:1px solid #f0c5c1;color:#8b2720;margin:14px 0}
@media(max-width:760px){.myshell-grid{grid-template-columns:1fr}}
</style>
</head>
<body class="cuenta-body">
<?php
$paginaActiva = 'myshell';
$tituloCabecera = 'MyShell';
$descripcionCabecera = 'Administración de clientes y salida de procesos.';
require __DIR__ . '/../includes/header.php';
?>
<main class="myshell-wrap">
<?php if ($error !== ''): ?>
<div class="myshell-error" role="alert"><?=h($error)?></div>
<script>window.addEventListener('DOMContentLoaded',()=>window.alert(<?=json_encode($error, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>));</script>
<?php endif; ?>

<section class="myshell-panel">
<h2>Clientes registrados</h2>
<?php if (!$clientes): ?>
<p class="myshell-muted">Todavía no hay clientes registrados. Inicia el cliente Python para que se registre automáticamente.</p>
<?php else: ?>
<form method="get">
<label for="cliente">Seleccionar cliente</label>
<select class="myshell-field" id="cliente" name="id" onchange="this.form.submit()">
<?php foreach ($clientes as $client): ?>
<option value="<?=h($client['id'])?>" <?=$selected === $client['id'] ? 'selected' : ''?>>
<?=h($client['nombre'] !== '' ? $client['nombre'] : '(Sin nombre)')?> — <?=h($client['id'])?><?=$client['pending'] ? ' — (comando pendiente)' : ''?>
</option>
<?php endforeach; ?>
</select>
</form>
<?php endif; ?>
</section>

<?php if ($selected !== ''): ?>
<div class="myshell-grid">
<section class="myshell-panel">
<h2>Datos del cliente</h2>
<p><strong>UUID:</strong><br><?=h($selected)?></p>
<p><strong>Última comunicación:</strong><br><?=h($currentStatus !== '' ? $currentStatus : 'Sin datos')?></p>
<div class="myshell-state"><?= $currentPending ? 'Hay un comando pendiente de recoger.' : 'cmd.txt está vacío; puedes enviar un comando.' ?></div>

<form method="post">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
<input type="hidden" name="action" value="rename">
<input type="hidden" name="id_cliente" value="<?=h($selected)?>">
<label for="nombre">Nombre descriptivo</label>
<input class="myshell-field" id="nombre" name="nombre" maxlength="120" value="<?=h($currentName)?>" placeholder="Nombre asignado al cliente">
<button type="submit">Guardar nombre</button>
</form>

<hr>
<form method="post" id="send-command-form">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
<input type="hidden" name="action" value="send">
<input type="hidden" name="id_cliente" value="<?=h($selected)?>">
<label for="cmd">Comando para el proceso hijo</label>
<textarea class="myshell-field myshell-command" id="cmd" name="cmd" placeholder="Escribe aquí el comando que recibirá el cliente..." required></textarea>
<button type="submit">Enviar comando</button>
<p class="myshell-muted">Solo se enviará si cmd.txt está vacío. El cliente lo leerá y vaciará al recogerlo.</p>
</form>
</section>

<section class="myshell-panel">
<h2>Salida del proceso</h2>
<textarea class="myshell-log" id="myshell-output" readonly spellcheck="false" aria-label="Salida acumulada del proceso"></textarea>
<p class="myshell-muted" id="myshell-status">Consultando output.txt cada 3 segundos.</p>
<p class="myshell-muted">Se muestra la salida acumulada de stdout y stderr, sin separarlos.</p>
</section>
</div>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>

<?php if ($selected !== ''): ?>
<script>
(() => {
 const id = <?=json_encode($selected, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const area = document.getElementById('myshell-output');
 const status = document.getElementById('myshell-status');
 let knownOutput = '';

 async function refreshLog() {
   try {
     const response = await fetch('log.php?id=' + encodeURIComponent(id), {
       credentials: 'same-origin',
       cache: 'no-store'
     });
     if (!response.ok) throw new Error('HTTP ' + response.status);

     const latest = await response.text();
     if (latest !== knownOutput) {
       const follow = (area.scrollHeight - area.scrollTop - area.clientHeight) < 45;
       if (latest.startsWith(knownOutput)) {
         area.value += latest.slice(knownOutput.length);
       } else {
         area.value = latest;
       }
       knownOutput = latest;
       if (follow) area.scrollTop = area.scrollHeight;
     }
     status.textContent = 'Última consulta: ' + new Date().toLocaleTimeString();
   } catch (error) {
     status.textContent = 'No se pudo consultar output.txt: ' + error.message;
   }
 }

 refreshLog();
 setInterval(refreshLog, 3000);
})();
</script>
<?php endif; ?>
</body>
</html>
