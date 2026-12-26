<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';

// Identificador aleatorio persistente por navegador. En la base de datos solo
// se guarda su hash; la IP no se utiliza como identidad del visitante.
$cookieName = 'ventashlg_conexiones_id';
$visitorToken = (string)($_COOKIE[$cookieName] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $visitorToken)) {
    $visitorToken = bin2hex(random_bytes(32));
    setcookie($cookieName, $visitorToken, [
        'expires' => time() + (365 * 24 * 60 * 60),
        'path' => '/conexiones/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
$visitorId = hash('sha256', $visitorToken);

// El navegador envía una huella parcial. Este endpoint solo actualiza el
// registro recién creado que pertenezca a la cookie actual.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'actualizar_huella') {
    header('Content-Type: application/json; charset=utf-8');
    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    $rawInfo = (string)($_POST['device_info'] ?? '');
    $info = json_decode($rawInfo, true);

    if (!$recordId || !is_array($info)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Datos de identificación no válidos.']);
        exit;
    }

    // Lista blanca de atributos no sensibles y disponibles en el navegador.
    $allowed = ['platform', 'language', 'timezone', 'screen', 'pixel_ratio', 'cores', 'memory', 'touch_points'];
    $device = [];
    foreach ($allowed as $key) {
        if (!array_key_exists($key, $info) || !is_scalar($info[$key])) {
            continue;
        }
        $value = trim((string)$info[$key]);
        $device[$key] = substr($value, 0, 120);
    }
    if (!$device) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'No se recibieron características compatibles.']);
        exit;
    }

    $deviceJson = json_encode($device, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($deviceJson === false) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'No se pudieron procesar los datos.']);
        exit;
    }
    $fingerprint = hash('sha256', $deviceJson);

    try {
        $ownsRecord = $pdo->prepare(
            'SELECT id FROM conexiones_prueba WHERE id = :id AND visitor_id = :visitor LIMIT 1'
        );
        $ownsRecord->execute([':id' => $recordId, ':visitor' => $visitorId]);
        if (!$ownsRecord->fetch()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'El registro no pertenece a este navegador.']);
            exit;
        }

        $sameBrowser = $pdo->prepare(
            'SELECT id FROM conexiones_prueba
             WHERE fingerprint_hash = :fingerprint AND visitor_id = :visitor AND id <> :id
             LIMIT 1'
        );
        $sameBrowser->execute([
            ':fingerprint' => $fingerprint,
            ':visitor' => $visitorId,
            ':id' => $recordId,
        ]);

        if ($sameBrowser->fetch()) {
            $status = 'Navegador conocido';
        } else {
            $otherBrowser = $pdo->prepare(
                'SELECT id FROM conexiones_prueba
                 WHERE fingerprint_hash = :fingerprint AND visitor_id <> :visitor
                 LIMIT 1'
            );
            $otherBrowser->execute([
                ':fingerprint' => $fingerprint,
                ':visitor' => $visitorId,
            ]);
            $status = $otherBrowser->fetch()
                ? 'Posible mismo dispositivo'
                : 'Nuevo dispositivo';
        }

        $update = $pdo->prepare(
            'UPDATE conexiones_prueba
             SET fingerprint_hash = :fingerprint, device_info = :info, device_status = :status
             WHERE id = :id AND visitor_id = :visitor'
        );
        $update->execute([
            ':fingerprint' => $fingerprint,
            ':info' => $deviceJson,
            ':status' => $status,
            ':id' => $recordId,
            ':visitor' => $visitorId,
        ]);

        echo json_encode(['ok' => true, 'status' => $status], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('No se pudo actualizar la huella del dispositivo: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'No se pudo guardar la identificación.']);
    }
    exit;
}

// Datos observados por el servidor. No se confía en X-Forwarded-For.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
    $ip = '0.0.0.0';
}
$portRaw = $_SERVER['REMOTE_PORT'] ?? '';
$port = (is_numeric($portRaw) && (int)$portRaw >= 1 && (int)$portRaw <= 65535)
    ? (int)$portRaw : null;

$hostname = null;
$reverse = @gethostbyaddr($ip);
if (is_string($reverse) && $reverse !== '' && $reverse !== $ip) {
    $hostname = substr($reverse, 0, 255);
}
$userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 2000);

try {
    $insert = $pdo->prepare(
        'INSERT INTO conexiones_prueba
         (visitor_id, ip_publica, hostname, puerto_origen, fecha_hora, navegador)
         VALUES (:visitor, :ip, :hostname, :port, UTC_TIMESTAMP(), :agent)'
    );
    $insert->execute([
        ':visitor' => $visitorId,
        ':ip' => $ip,
        ':hostname' => $hostname,
        ':port' => $port,
        ':agent' => $userAgent,
    ]);
    $recordId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    error_log('No se pudo registrar una conexión de prueba: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo guardar el registro de esta conexión.');
}

$esAdmin = isset($_SESSION['usuario_id']) && (($_SESSION['rol'] ?? '') === 'admin');
$estaAutenticado = isset($_SESSION['usuario_id'], $_SESSION['usuario']);
if ($esAdmin && empty($_SESSION['csrf_conexiones'])) {
    $_SESSION['csrf_conexiones'] = bin2hex(random_bytes(32));
}

$totalStmt = $esAdmin
    ? $pdo->query('SELECT COUNT(*) FROM conexiones_prueba')
    : $pdo->prepare('SELECT COUNT(*) FROM conexiones_prueba WHERE visitor_id = :visitor');
if (!$esAdmin) {
    $totalStmt->execute([':visitor' => $visitorId]);
}
$total = (int)$totalStmt->fetchColumn();

if ($esAdmin) {
    $registros = $pdo->query(
        'SELECT id, ip_publica, hostname, puerto_origen, fecha_hora, navegador, device_status
         FROM conexiones_prueba ORDER BY id DESC LIMIT 100'
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT id, ip_publica, hostname, puerto_origen, fecha_hora, navegador, device_status
         FROM conexiones_prueba WHERE visitor_id = :visitor
         ORDER BY id DESC LIMIT 100'
    );
    $stmt->execute([':visitor' => $visitorId]);
    $registros = $stmt->fetchAll();
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mis conexiones - VentasHLG</title>
<style>
:root{color-scheme:light;--azul:#174b78;--fondo:#f2f6fa;--borde:#d8e2ec}
*{box-sizing:border-box}body{margin:0;background:var(--fondo);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;color:#203246}
main{max-width:1100px;margin:36px auto;padding:0 18px}.panel{background:#fff;border:1px solid var(--borde);border-radius:12px;padding:24px;margin-bottom:20px;box-shadow:0 4px 18px #193b5910}
h1{margin:0 0 8px;color:var(--azul);font-size:26px}h2{font-size:19px;margin:0 0 14px}
.muted{color:#64748b}.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:980px}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--borde);vertical-align:top}th{background:#f5f8fb;color:#42566b;font-size:13px}
button{background:var(--azul);color:#fff;border:0;border-radius:7px;padding:10px 16px;font:inherit;cursor:pointer}button.danger{background:#a52d36}
code{overflow-wrap:anywhere}.agent{max-width:280px;overflow-wrap:anywhere;font-size:12px}
.enlace-sesion{display:inline-block;padding:9px 14px;border:1px solid var(--azul);border-radius:7px;color:var(--azul);text-decoration:none;font-weight:600}
.enlace-sesion:hover{background:#eaf2f9}
@media(max-width:600px){main{margin:18px auto}.panel{padding:17px}h1{font-size:22px}}
</style>
</head>
<body>
<main>
<section class="panel">
<h1><?= $esAdmin ? 'Registro general de conexiones' : 'Mis conexiones' ?></h1>
<p>Este acceso se ha registrado automáticamente.</p>
<p class="muted">
<?php if ($esAdmin): ?>
Has iniciado sesión como administrador de VentasHLG. Puedes consultar todos los accesos y vaciar el registro.
<?php else: ?>
Aquí solo se muestran los accesos asociados a este navegador. Si borras sus cookies o utilizas otro navegador o dispositivo, se creará un identificador distinto.
<?php endif; ?>
</p>
<p class="muted">Para estimar si dos accesos proceden del mismo equipo se compara una combinación limitada de características del navegador (plataforma, idioma, zona horaria, pantalla y capacidades generales). No se utilizan Canvas ni WebGL. Esta comparación es orientativa y no identifica de forma infalible una computadora.</p>
<p id="estado-huella" class="muted">Analizando características de este navegador…</p>
<p><strong><?= $esAdmin ? 'Total de accesos registrados:' : 'Tus accesos registrados:' ?></strong> <?= $total ?>. Se muestran los últimos 100.</p>
<p>
<?php if ($estaAutenticado): ?>
<a class="enlace-sesion" href="../cerrar_sesion.php">Cerrar sesión</a>
<?php else: ?>
<a class="enlace-sesion" href="../login.php?return=conexiones%2Findex.php">Iniciar sesión</a>
<?php endif; ?>
</p>
</section>
<section class="panel">
<?php if ($esAdmin): ?>
<div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
<h2>Todos los accesos</h2>
<form method="post" action="resetear.php" onsubmit="return confirm('¿Vaciar todos los registros de conexiones? Esta acción no se puede deshacer.');">
<input type="hidden" name="csrf_token" value="<?= conexiones_h($_SESSION['csrf_conexiones']) ?>">
<button class="danger" type="submit">Vaciar registro completo</button>
</form>
</div>
<?php else: ?>
<h2>Historial de este navegador</h2>
<?php endif; ?>
<div class="scroll"><table>
<thead><tr><th>Fecha y hora (UTC)</th><th>IP pública</th><th>Hostname inverso</th><th>Puerto TCP</th><th>Identificación estimada</th><th>Navegador</th></tr></thead>
<tbody>
<?php foreach ($registros as $r): ?>
<tr>
<td><?= conexiones_h((string)$r['fecha_hora']) ?></td>
<td><code><?= conexiones_h((string)$r['ip_publica']) ?></code></td>
<td><?= conexiones_h((string)($r['hostname'] ?? 'No disponible')) ?></td>
<td><?= $r['puerto_origen'] === null ? 'No disponible' : (int)$r['puerto_origen'] ?></td>
<td><?= conexiones_h((string)($r['device_status'] ?? 'Pendiente de análisis')) ?></td>
<td class="agent"><?= conexiones_h((string)($r['navegador'] ?? '')) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$registros): ?><tr><td colspan="6">Todavía no hay accesos registrados desde este navegador.</td></tr><?php endif; ?>
</tbody></table></div>
</section>
</main>
<script>
(() => {
    const status = document.getElementById('estado-huella');
    const nav = window.navigator;
    const screenInfo = window.screen || {};
    let timezone = '';
    try { timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (_) {}

    const info = {
        platform: (nav.userAgentData && nav.userAgentData.platform) || nav.platform || '',
        language: nav.language || '',
        timezone,
        screen: [screenInfo.width || 0, screenInfo.height || 0, screenInfo.colorDepth || 0].join('x'),
        pixel_ratio: window.devicePixelRatio || 1,
        cores: nav.hardwareConcurrency || '',
        memory: nav.deviceMemory || '',
        touch_points: nav.maxTouchPoints || 0
    };

    const form = new URLSearchParams();
    form.set('action', 'actualizar_huella');
    form.set('record_id', <?= json_encode((string)$recordId) ?>);
    form.set('device_info', JSON.stringify(info));

    fetch(window.location.pathname, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
        body: form.toString(),
        keepalive: true
    }).then(response => response.json()).then(result => {
        if (result && result.ok) {
            status.textContent = 'Identificación estimada de este acceso: ' + result.status + '.';
        } else {
            status.textContent = 'No fue posible completar la identificación del dispositivo.';
        }
    }).catch(() => {
        status.textContent = 'No fue posible completar la identificación del dispositivo.';
    });
})();
</script>
</body>
</html>
