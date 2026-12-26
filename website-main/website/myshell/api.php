<?php
declare(strict_types=1);
require_once __DIR__ . '/../conexion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respuesta(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$configPath = __DIR__ . '/../private/myshell_config.php';
if (!is_file($configPath)) {
    respuesta(503, ['ok' => false, 'error' => 'Falta configurar la clave privada de MyShell.']);
}
$config = require $configPath;
$expected = (string)($config['api_key'] ?? '');
$provided = (string)($_SERVER['HTTP_X_MYSHELL_KEY'] ?? '');
if ($expected === '' || strlen($expected) < 32 || !hash_equals($expected, $provided)) {
    respuesta(401, ['ok' => false, 'error' => 'No autorizado.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuesta(405, ['ok' => false, 'error' => 'Método no permitido.']);
}
$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) respuesta(400, ['ok' => false, 'error' => 'JSON no válido.']);

$action = (string)($input['action'] ?? '');
$id = trim((string)($input['id_cliente'] ?? ''));
if ($id === '' || strlen($id) > 64 || !preg_match('/^[A-Za-z0-9._:-]+$/', $id)) {
    respuesta(400, ['ok' => false, 'error' => 'Identificador no válido.']);
}

try {
    if ($action === 'register') {
        $q = $conexion->prepare("INSERT IGNORE INTO myshell_clientes (id_cliente, nombre, cmd, output) VALUES (?, '', '', '')");
        $q->execute([$id]);
        respuesta(200, ['ok' => true, 'registered' => true]);
    }

    if ($action === 'poll') {
        $conexion->beginTransaction();
        $q = $conexion->prepare("SELECT cmd FROM myshell_clientes WHERE id_cliente = ? FOR UPDATE");
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $conexion->rollBack();
            respuesta(404, ['ok' => false, 'error' => 'Cliente no registrado.']);
        }
        $cmd = (string)$row['cmd'];
        if ($cmd !== '') {
            $clear = $conexion->prepare("UPDATE myshell_clientes SET cmd = '' WHERE id_cliente = ?");
            $clear->execute([$id]);
        }
        $conexion->commit();
        respuesta(200, ['ok' => true, 'cmd' => $cmd]);
    }

    if ($action === 'output') {
        $output = (string)($input['output'] ?? '');
        if ($output === '') respuesta(200, ['ok' => true, 'appended' => false]);
        if (strlen($output) > 20000) respuesta(413, ['ok' => false, 'error' => 'Salida demasiado grande.']);
        $q = $conexion->prepare("UPDATE myshell_clientes SET output = CONCAT(output, ?) WHERE id_cliente = ?");
        $q->execute(["\n" . $output, $id]);
        if ($q->rowCount() === 0) {
            $check = $conexion->prepare("SELECT 1 FROM myshell_clientes WHERE id_cliente = ?");
            $check->execute([$id]);
            if (!$check->fetchColumn()) respuesta(404, ['ok' => false, 'error' => 'Cliente no registrado.']);
        }
        respuesta(200, ['ok' => true, 'appended' => true]);
    }

    respuesta(400, ['ok' => false, 'error' => 'Acción desconocida.']);
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('MyShell API: ' . $e->getMessage());
    respuesta(500, ['ok' => false, 'error' => 'Error interno.']);
}
