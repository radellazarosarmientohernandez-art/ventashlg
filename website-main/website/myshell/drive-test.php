<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}

require __DIR__ . '/drive.php';

function dt_json(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function dt_meta(string $id): array {
    $url = 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($id) .
        '?' . http_build_query(['fields' => 'id,name,mimeType,size,modifiedTime,parents,webViewLink']);
    return ms_drive_request('GET', $url);
}

function dt_breadcrumb(string $id): array {
    $crumbs = [];
    $seen = [];
    for ($i = 0; $id !== '' && $i < 12 && !isset($seen[$id]); $i++) {
        $seen[$id] = true;
        $meta = dt_meta($id);
        array_unshift($crumbs, ['id' => $meta['id'], 'name' => $meta['name'] ?? '(sin nombre)']);
        $parents = $meta['parents'] ?? [];
        $id = (string)($parents[0] ?? '');
    }
    return $crumbs;
}

try {
    if (isset($_GET['ajax'])) {
        $action = (string)($_GET['action'] ?? 'list');
        if ($action === 'list') {
            $folderId = trim((string)($_GET['folder'] ?? ''));
            if ($folderId === '') {
                $root = ms_drive_find_folder('MyShell');
                if (!$root) dt_json(['ok' => true, 'root_missing' => true, 'items' => [], 'crumbs' => []]);
                $folderId = (string)$root['id'];
            }
            $folder = dt_meta($folderId);
            if (($folder['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
                dt_json(['ok' => false, 'error' => 'El elemento solicitado no es una carpeta.'], 400);
            }
            $items = ms_drive_children($folderId);
            usort($items, static function ($a, $b) {
                $af = ($a['mimeType'] ?? '') === 'application/vnd.google-apps.folder';
                $bf = ($b['mimeType'] ?? '') === 'application/vnd.google-apps.folder';
                return ($af === $bf) ? strcasecmp((string)$a['name'], (string)$b['name']) : ($af ? -1 : 1);
            });
            $safe = [];
            foreach ($items as $item) {
                $safe[] = [
                    'id' => (string)($item['id'] ?? ''),
                    'name' => (string)($item['name'] ?? ''),
                    'mimeType' => (string)($item['mimeType'] ?? ''),
                    'modifiedTime' => (string)($item['modifiedTime'] ?? ''),
                    'size' => (string)($item['size'] ?? ''),
                    'webViewLink' => (string)($item['webViewLink'] ?? ''),
                ];
            }
            dt_json(['ok' => true, 'folder' => ['id' => $folderId, 'name' => $folder['name'] ?? ''],
                'items' => $safe, 'crumbs' => dt_breadcrumb($folderId)]);
        }
        if ($action === 'read') {
            $fileId = trim((string)($_GET['file'] ?? ''));
            if ($fileId === '') dt_json(['ok' => false, 'error' => 'Falta el identificador del archivo.'], 400);
            $meta = dt_meta($fileId);
            $mime = (string)($meta['mimeType'] ?? '');
            $isText = str_starts_with($mime, 'text/') || in_array($mime, [
                'application/json', 'application/xml', 'application/javascript',
                'application/x-javascript', 'application/sql'
            ], true) || preg_match('/\.(txt|json|csv|log|xml|md|ini|py|php|html|css|js)$/i', (string)($meta['name'] ?? ''));
            if (!$isText) dt_json(['ok' => false, 'error' => 'Vista previa disponible solo para archivos de texto. Tipo: ' . $mime], 415);
            $body = ms_drive_read_file($fileId);
            $truncated = strlen($body) > 150000;
            if ($truncated) $body = substr($body, 0, 150000);
            dt_json(['ok' => true, 'name' => $meta['name'] ?? '', 'mimeType' => $mime,
                'size' => $meta['size'] ?? (string)strlen($body), 'content' => $body, 'truncated' => $truncated]);
        }
        dt_json(['ok' => false, 'error' => 'Acción desconocida.'], 400);
    }

    $connected = is_file(ms_drive_token_path());
    $root = $connected ? ms_drive_find_folder('MyShell') : null;
    $initialError = '';
} catch (Throwable $e) {
    if (isset($_GET['ajax'])) dt_json(['ok' => false, 'error' => $e->getMessage()], 500);
    $connected = is_file(ms_drive_token_path());
    $root = null;
    $initialError = $e->getMessage();
}
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MyShell · Explorador de Google Drive</title>
<style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#111c2d;--line:#26364d;--text:#e7eef8;--muted:#9aabc1;--blue:#4c9aff;--hover:#1a2b43}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:14px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}
header{padding:20px clamp(16px,4vw,42px);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:16px}
h1{font-size:20px;font-weight:600;margin:0}header p{margin:3px 0 0;color:var(--muted)}main{max-width:1180px;margin:24px auto;padding:0 16px}
.toolbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:16px}
button,a.btn{border:1px solid var(--line);background:var(--panel);color:var(--text);padding:9px 13px;border-radius:8px;text-decoration:none;cursor:pointer;font:inherit}
button:hover,a.btn:hover{background:var(--hover);border-color:#42658c}.primary{background:#174477;border-color:#2866a5}
.status{color:var(--muted);margin-left:auto}.layout{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(280px,.85fr);gap:16px}
.panel{background:var(--panel);border:1px solid var(--line);border-radius:12px;overflow:hidden;min-width:0}
.panel h2{font-size:14px;font-weight:600;margin:0;padding:14px 16px;border-bottom:1px solid var(--line)}
.path{padding:10px 14px;border-bottom:1px solid var(--line);display:flex;gap:6px;flex-wrap:wrap;color:var(--muted)}
.path button{padding:2px 6px;border:0;background:transparent;color:var(--blue)}
table{width:100%;border-collapse:collapse}td{padding:10px 12px;border-bottom:1px solid #202e42;vertical-align:middle}tr:last-child td{border-bottom:0}
tr.item{cursor:pointer}tr.item:hover{background:var(--hover)}.name{display:flex;align-items:center;gap:9px;overflow-wrap:anywhere}.kind{color:var(--muted);font-size:12px}.size,.date{white-space:nowrap;color:var(--muted);font-size:12px}
.preview{padding:14px;min-height:250px}.preview pre{white-space:pre-wrap;overflow-wrap:anywhere;max-height:65vh;overflow:auto;margin:0;font:12px/1.55 ui-monospace,SFMono-Regular,Consolas,monospace}
.placeholder{color:var(--muted)}.error{padding:12px 14px;color:#ffb4b4;background:#421d27;border:1px solid #713040;border-radius:8px;margin-bottom:14px}
.empty{padding:28px;text-align:center;color:var(--muted)}.meta{color:var(--muted);font-size:12px;margin-bottom:10px}
@media(max-width:760px){.layout{grid-template-columns:1fr}.status{width:100%;margin:0}.date{display:none}header{align-items:flex-start;flex-direction:column}}
</style>
</head>
<body>
<header><div><h1>MyShell · Explorador de Google Drive</h1><p>Vista de solo lectura de carpetas y archivos</p></div><a class="btn" href="index.php">Volver a MyShell</a></header>
<main>
<div class="toolbar">
<button class="primary" id="refresh">↻ Actualizar</button>
<?php if (!$connected): ?><a class="btn primary" href="oauth_start.php">Conectar Google Drive</a><?php endif; ?>
<span class="status" id="status"><?= $connected ? 'Comprobando conexión…' : 'Google Drive no conectado' ?></span>
</div>
<?php if ($initialError !== ''): ?><div class="error"><?= htmlspecialchars($initialError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<div class="layout">
<section class="panel"><h2>Estructura de archivos</h2><div class="path" id="path">MyShell</div><div id="listing" class="empty">Cargando contenido de Google Drive…</div></section>
<section class="panel"><h2 id="preview-title">Contenido del archivo</h2><div class="preview" id="preview"><div class="placeholder">Selecciona un archivo de texto para ver su contenido.</div></div></section>
</div>
</main>
<script>
const listing=document.getElementById('listing'),pathBox=document.getElementById('path'),statusBox=document.getElementById('status');
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const folderIcon='📁',fileIcon='📄';
async function loadFolder(id=''){
 statusBox.textContent='Consultando Google Drive…';
 try{
  const r=await fetch('?ajax=1&action=list&folder='+encodeURIComponent(id),{cache:'no-store'});
  const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error||'No se pudo consultar Drive.');
  if(d.root_missing){listing.innerHTML='<div class="empty">No existe todavía la carpeta MyShell en esta cuenta de Google Drive.</div>';pathBox.textContent='MyShell';statusBox.textContent='Conectado · carpeta MyShell no encontrada';return;}
  pathBox.innerHTML=d.crumbs.map((c,i)=>'<button data-folder="'+esc(c.id)+'">'+esc(c.name)+'</button>'+(i<d.crumbs.length-1?' / ':'')).join('');
  pathBox.querySelectorAll('button').forEach(b=>b.addEventListener('click',()=>loadFolder(b.dataset.folder)));
  if(!d.items.length){listing.innerHTML='<div class="empty">Esta carpeta está vacía.</div>';}
  else{listing.innerHTML='<table><tbody>'+d.items.map(x=>{
   const folder=x.mimeType==='application/vnd.google-apps.folder';
   return '<tr class="item" data-id="'+esc(x.id)+'" data-folder="'+(folder?'1':'0')+'"><td><div class="name"><span>'+(folder?folderIcon:fileIcon)+'</span><span>'+esc(x.name)+'</span></div><div class="kind">'+esc(x.mimeType)+'</div></td><td class="size">'+(x.size?esc(x.size)+' bytes':'')+'</td><td class="date">'+esc(x.modifiedTime?new Date(x.modifiedTime).toLocaleString():'')+'</td></tr>';
  }).join('')+'</tbody></table>';
   listing.querySelectorAll('tr').forEach(tr=>tr.addEventListener('click',()=>tr.dataset.folder==='1'?loadFolder(tr.dataset.id):readFile(tr.dataset.id)));
  }
  statusBox.textContent=d.items.length+' elemento(s) · actualizado '+new Date().toLocaleTimeString();
 }catch(e){listing.innerHTML='<div class="empty">'+esc(e.message)+'</div>';statusBox.textContent='Error de conexión';}
}
async function readFile(id){
 const box=document.getElementById('preview'),title=document.getElementById('preview-title');
 box.innerHTML='<div class="placeholder">Leyendo archivo…</div>';
 try{
  const r=await fetch('?ajax=1&action=read&file='+encodeURIComponent(id),{cache:'no-store'}),d=await r.json();
  if(!r.ok||!d.ok)throw new Error(d.error||'No se pudo leer el archivo.');
  title.textContent=d.name;box.innerHTML='<div class="meta">'+esc(d.mimeType)+' · '+esc(d.size)+' bytes'+(d.truncated?' · vista previa limitada a 150 KB':'')+'</div><pre></pre>';
  box.querySelector('pre').textContent=d.content;
 }catch(e){box.innerHTML='<div class="error">'+esc(e.message)+'</div>';}
}
document.getElementById('refresh').addEventListener('click',()=>loadFolder());
loadFolder();
</script>
</body></html>
