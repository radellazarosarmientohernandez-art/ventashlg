<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

require __DIR__ . '/drive.php';

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

$error = '';
$notice = isset($_GET['drive']) && $_GET['drive'] === 'connected' ? 'Google Drive se conectó correctamente.' : '';
$context = ['root' => null, 'clients_folder' => null, 'server_folder' => null, 'clients' => []];

try {
    $context = ms_drive_context();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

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
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id)) {
            throw new RuntimeException('Identificador de cliente no válido.');
        }
        $client = ms_drive_client($context, $id);
        if (!$client) throw new RuntimeException('No se encontró la carpeta de este cliente en Google Drive.');

        if ($action === 'rename') {
            $name = trim((string)($_POST['nombre'] ?? ''));
            if (function_exists('mb_strlen') ? mb_strlen($name) > 120 : strlen($name) > 360) {
                throw new RuntimeException('El nombre no puede superar 120 caracteres.');
            }
            if (!empty($client['name_file']['id'])) {
                ms_drive_write_file((string)$client['name_file']['id'], $name);
            } else {
                ms_drive_create_file('name.txt', $client['folder_id'], $name);
            }
            header('Location: index.php?id=' . rawurlencode($id) . '&saved=1');
            exit;
        }

        if ($action === 'send') {
            $command = (string)($_POST['cmd'] ?? '');
            if (trim($command) === '') throw new RuntimeException('Escribe un comando antes de enviarlo.');

            $pending = ms_drive_file_content($client['cmd_file'] ?? null);
            if (trim($pending) !== '') {
                $error = 'El cliente todavía no ha recogido el comando pendiente. Espera a que cmd.txt quede vacío antes de enviar otro.';
            } elseif (!empty($client['cmd_file']['id'])) {
                ms_drive_write_file((string)$client['cmd_file']['id'], $command);
                header('Location: index.php?id=' . rawurlencode($id) . '&sent=1');
                exit;
            } else {
                ms_drive_create_file('cmd.txt', $client['folder_id'], $command);
                header('Location: index.php?id=' . rawurlencode($id) . '&sent=1');
                exit;
            }
        } else {
            if ($action !== 'rename') throw new RuntimeException('Solicitud no válida.');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET['saved'])) $notice = 'Nombre del cliente actualizado.';
if (isset($_GET['sent'])) $notice = 'Comando enviado. El cliente lo recogerá en su próxima consulta.';

$clients = $context['clients'] ?? [];
$client = $selected !== '' ? ms_drive_client($context, $selected) : null;
if (!$client && $clients) {
    $client = $clients[0];
    $selected = $client['id'];
}
$connected = is_file(ms_drive_token_path());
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
.myshell-muted{color:#64748b;font-size:.9rem}
.myshell-state{padding:9px 12px;border-radius:7px;background:#eef4fa;color:#334155;margin:10px 0}
.myshell-error,.myshell-notice{padding:12px 14px;border-radius:8px;margin:14px 0}
.myshell-error{background:#fff1f0;border:1px solid #f0c5c1;color:#8b2720}
.myshell-notice{background:#eef6ff;border:1px solid #cbdff5;color:#24476b}
.myshell-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.myshell-connect{display:inline-block;padding:10px 15px;border-radius:7px;background:#245b91;color:#fff;text-decoration:none}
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
<section class="myshell-panel">
 <div class="myshell-top">
  <div><h2>Google Drive</h2><p class="myshell-muted"><?= $connected ? 'Conexión OAuth configurada.' : 'Es necesario autorizar el acceso a Google Drive.' ?></p></div>
  <a class="myshell-connect" href="oauth_start.php"> <?= $connected ? 'Renovar conexión' : 'Conectar Google Drive' ?> </a>
 </div>
 <?php if ($notice !== ''): ?><div class="myshell-notice" role="status"><?=h($notice)?></div><?php endif; ?>
 <?php if ($error !== ''): ?><div class="myshell-error" role="alert"><?=h($error)?></div><?php endif; ?>
 <?php if (!$context['root'] && $connected && $error === ''): ?>
 <p class="myshell-muted">No se encontró la carpeta <strong>MyShell</strong> en la cuenta de Google Drive autorizada. Inicia el cliente Python para que cree la estructura de carpetas.</p>
 <?php elseif ($context['root'] && !$context['clients_folder']): ?>
 <p class="myshell-muted">La carpeta MyShell existe, pero todavía no aparece su subcarpeta <strong>clientes</strong>.</p>
 <?php endif; ?>
</section>

<?php if ($connected && $context['root']): ?>
<section class="myshell-panel">
 <h2>Clientes registrados</h2>
 <?php if (!$clients): ?>
 <p class="myshell-muted">Todavía no hay clientes registrados en MyShell/clientes/. Inicia el cliente Python para registrarlo.</p>
 <?php else: ?>
 <form method="get">
  <label for="cliente">Seleccionar cliente</label>
  <select class="myshell-field" id="cliente" name="id" onchange="this.form.submit()">
   <?php foreach ($clients as $item): ?>
   <option value="<?=h($item['id'])?>" <?=$selected === $item['id'] ? 'selected' : ''?>>
    <?=h($item['nombre'] !== '' ? $item['nombre'] : '(Sin nombre)')?> — <?=h($item['id'])?><?=$item['pending'] ? ' — (comando pendiente)' : ''?>
   </option>
   <?php endforeach; ?>
  </select>
 </form>
 <?php endif; ?>
</section>

<?php if ($client): ?>
<div class="myshell-grid">
 <section class="myshell-panel">
  <h2>Datos del cliente</h2>
  <p><strong>UUID:</strong><br><?=h($client['id'])?></p>
  <p><strong>Última comunicación:</strong><br><?=h($client['status'] !== '' ? $client['status'] : 'Sin datos')?></p>
  <div class="myshell-state"><?= $client['pending'] ? 'Hay un comando pendiente de recoger.' : 'cmd.txt está vacío; puedes enviar un comando.' ?></div>

  <form method="post">
   <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
   <input type="hidden" name="action" value="rename">
   <input type="hidden" name="id_cliente" value="<?=h($client['id'])?>">
   <label for="nombre">Nombre descriptivo</label>
   <input class="myshell-field" id="nombre" name="nombre" maxlength="120" value="<?=h($client['nombre'])?>" placeholder="Nombre asignado al cliente">
   <button type="submit">Guardar nombre</button>
  </form>

  <hr>
  <form method="post" id="send-command-form">
   <input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>">
   <input type="hidden" name="action" value="send">
   <input type="hidden" name="id_cliente" value="<?=h($client['id'])?>">
   <label for="cmd">Comando para el proceso hijo</label>
   <textarea class="myshell-field myshell-command" id="cmd" name="cmd" placeholder="Escribe aquí el comando que recibirá el cliente..." required></textarea>
   <button type="submit">Enviar comando</button>
   <p class="myshell-muted">Solo se escribirá si cmd.txt está vacío. El cliente lo leerá y eliminará su contenido al recogerlo.</p>
  </form>
 </section>

 <section class="myshell-panel">
  <h2>Salida del proceso</h2>
  <textarea class="myshell-log" id="myshell-output" readonly spellcheck="false" aria-label="Salida acumulada del proceso"></textarea>
  <p class="myshell-muted" id="myshell-status">Consultando output.txt cada 3 segundos.</p>
  <p class="myshell-muted">Se muestra la salida acumulada de stdout y stderr en un único texto.</p>
 </section>
</div>
<?php endif; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>

<?php if ($client && $connected): ?>
<script>
(() => {
 const id = <?=json_encode($client['id'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const area = document.getElementById('myshell-output');
 const status = document.getElementById('myshell-status');
 let knownOutput = '';
 let busy = false;

 async function refreshLog() {
   if (busy) return;
   busy = true;
   try {
     const response = await fetch('log.php?id=' + encodeURIComponent(id), {credentials:'same-origin',cache:'no-store'});
     if (!response.ok) throw new Error('HTTP ' + response.status);
     const latest = await response.text();
     if (latest !== knownOutput) {
       const follow = (area.scrollHeight - area.scrollTop - area.clientHeight) < 45;
       if (latest.startsWith(knownOutput)) area.value += latest.slice(knownOutput.length);
       else area.value = latest;
       knownOutput = latest;
       if (follow) area.scrollTop = area.scrollHeight;
     }
     status.textContent = 'Última consulta: ' + new Date().toLocaleTimeString();
   } catch (error) {
     status.textContent = 'No se pudo consultar output.txt: ' + error.message;
   } finally { busy = false; }
 }
 refreshLog();
 setInterval(refreshLog, 3000);
})();
</script>
<?php endif; ?>
</body>
</html>
