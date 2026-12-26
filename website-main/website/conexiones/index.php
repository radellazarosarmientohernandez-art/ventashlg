<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';

// Registra la conexión HTTP observada por el servidor. No se confía en
// X-Forwarded-For porque puede ser falsificado si no hay proxy confiable.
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
        'INSERT INTO conexiones_prueba (ip_publica, hostname, puerto_origen, fecha_hora, navegador)
         VALUES (:ip, :hostname, :port, UTC_TIMESTAMP(), :agent)'
    );
    $insert->execute([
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
$registros = [];
$total = 0;
if ($esAdmin) {
    if (empty($_SESSION['csrf_conexiones'])) {
        $_SESSION['csrf_conexiones'] = bin2hex(random_bytes(32));
    }
    $total = (int)$pdo->query('SELECT COUNT(*) FROM conexiones_prueba')->fetchColumn();
    $registros = $pdo->query(
        'SELECT id, ip_publica, hostname, puerto_origen, fecha_hora, navegador
         FROM conexiones_prueba ORDER BY id DESC LIMIT 100'
    )->fetchAll();
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prueba de conexión - VentasHLG</title>
<style>
:root{color-scheme:light;--azul:#174b78;--fondo:#f2f6fa;--borde:#d8e2ec}
*{box-sizing:border-box}body{margin:0;background:var(--fondo);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;color:#203246}
main{max-width:1100px;margin:36px auto;padding:0 18px}.panel{background:#fff;border:1px solid var(--borde);border-radius:12px;padding:24px;margin-bottom:20px;box-shadow:0 4px 18px #193b5910}
h1{margin:0 0 8px;color:var(--azul);font-size:26px}h2{font-size:19px;margin:0 0 14px}
.muted{color:#64748b}.ok{color:#17633b;font-weight:600}.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--borde);vertical-align:top}th{background:#f5f8fb;color:#42566b;font-size:13px}
button{background:var(--azul);color:#fff;border:0;border-radius:7px;padding:10px 16px;font:inherit;cursor:pointer}button.danger{background:#a52d36}
code{overflow-wrap:anywhere}.agent{max-width:280px;overflow-wrap:anywhere;font-size:12px}
@media(max-width:600px){main{margin:18px auto}.panel{padding:17px}h1{font-size:22px}}
</style>
</head>
<body>
<main>
<section class="panel">
<h1>Prueba de conexión pública</h1>
<p class="ok">La conexión se registró correctamente.</p>
<p>Esta página registra la dirección IP que ve el servidor, el nombre obtenido por DNS inverso (si existe), el puerto TCP de origen observado, la fecha y el navegador.</p>
<p class="muted">El puerto mostrado es el puerto de origen de esta conexión TCP después del NAT. No es necesariamente el puerto local del dispositivo y esta página no mide puertos UDP.</p>
<?php if (!$esAdmin): ?>
<p class="muted">Los registros solo pueden consultarse desde una sesión de administrador de VentasHLG.</p>
<?php else: ?>
<p><strong>Registros almacenados:</strong> <?= $total ?>. Se muestran los últimos 100.</p>
<?php endif; ?>
</section>
<?php if ($esAdmin): ?>
<section class="panel">
<div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
<h2>Conexiones registradas</h2>
<form method="post" action="resetear.php" onsubmit="return confirm('¿Vaciar todos los registros de conexiones? Esta acción no se puede deshacer.');">
<input type="hidden" name="csrf_token" value="<?= conexiones_h($_SESSION['csrf_conexiones']) ?>">
<button class="danger" type="submit">Resetear registros</button>
</form>
</div>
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
<?php if (!$registros): ?><tr><td colspan="5">Todavía no hay registros.</td></tr><?php endif; ?>
</tbody></table></div>
</section>
<?php endif; ?>
<p class="muted"><a href="../index.php">Volver a VentasHLG</a></p>
</main>
</body>
</html>
