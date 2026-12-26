<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';

// Cada navegador recibe un identificador aleatorio propio. Solo se almacena
// su hash en MySQL; no se usa la IP como identificador porque puede cambiar
// o ser compartida por varios clientes.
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

// Datos de la conexión que el servidor observa. No se confía en cabeceras
// X-Forwarded-For enviadas por el navegador.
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
        'SELECT id, ip_publica, hostname, puerto_origen, fecha_hora, navegador
         FROM conexiones_prueba ORDER BY id DESC LIMIT 100'
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT id, ip_publica, hostname, puerto_origen, fecha_hora, navegador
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
table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--borde);vertical-align:top}th{background:#f5f8fb;color:#42566b;font-size:13px}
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
<thead><tr><th>Fecha y hora (UTC)</th><th>IP pública</th><th>Hostname inverso</th><th>Puerto TCP</th><th>Navegador</th></tr></thead>
<tbody>
<?php foreach ($registros as $r): ?>
<tr>
<td><?= conexiones_h((string)$r['fecha_hora']) ?></td>
<td><code><?= conexiones_h((string)$r['ip_publica']) ?></code></td>
<td><?= conexiones_h((string)($r['hostname'] ?? 'No disponible')) ?></td>
<td><?= $r['puerto_origen'] === null ? 'No disponible' : (int)$r['puerto_origen'] ?></td>
<td class="agent"><?= conexiones_h((string)($r['navegador'] ?? '')) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$registros): ?><tr><td colspan="5">Todavía no hay accesos registrados desde este navegador.</td></tr><?php endif; ?>
</tbody></table></div>
</section>
</main>
</body>
</html>
