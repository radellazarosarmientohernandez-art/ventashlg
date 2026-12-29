<?php
declare(strict_types=1);

/*
 * API MyShell.
 * register: crea el directorio del cliente.
 * pull: lee y vacía cmd.txt y devuelve el comando codificado en Base64.
 * report: reemplaza output.txt con la salida acumulada completa.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function api_response(int $status, array $lines): void
{
    http_response_code($status);
    echo implode("\n", $lines) . "\n";
    exit;
}

function api_id($value): string
{
    if (!is_string($value)) {
        api_response(400, ['ERROR', 'code=invalid_id']);
    }

    $id = strtolower(trim($value));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id)) {
        api_response(400, ['ERROR', 'code=invalid_id']);
    }
    return $id;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    api_response(405, ['ERROR', 'code=method_not_allowed']);
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 1000000) {
    api_response(413, ['ERROR', 'code=request_too_large']);
}

$input = [];
parse_str($raw, $input);

$configFile = dirname(__DIR__) . '/private/myshell_config.php';
if (!is_file($configFile)) {
    error_log('MyShell API: falta private/myshell_config.php');
    api_response(503, ['ERROR', 'code=server_not_configured']);
}

$config = require $configFile;
$expectedKey = is_array($config) ? (string)($config['api_key'] ?? '') : '';
$providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');

if ($expectedKey === '' || strpos($expectedKey, 'REEMPLAZA_') === 0 ||
    !hash_equals($expectedKey, $providedKey)) {
    api_response(401, ['ERROR', 'code=unauthorized']);
}

$action = (string)($input['action'] ?? '');
$id = api_id($input['id'] ?? null);

$clientsDir = __DIR__ . '/clientes';
if (!is_dir($clientsDir) && !mkdir($clientsDir, 0755, true) && !is_dir($clientsDir)) {
    api_response(500, ['ERROR', 'code=storage_unavailable']);
}
if (is_link($clientsDir)) {
    api_response(500, ['ERROR', 'code=storage_unavailable']);
}

$clientDir = $clientsDir . '/' . $id;
if (is_link($clientDir)) {
    api_response(400, ['ERROR', 'code=invalid_client']);
}

if ($action === 'register') {
    if (!is_dir($clientDir) && !mkdir($clientDir, 0755, true) && !is_dir($clientDir)) {
        api_response(500, ['ERROR', 'code=client_creation_failed']);
    }

    foreach (['cmd.txt', 'output.txt', 'name.txt', 'status.txt'] as $file) {
        $path = $clientDir . '/' . $file;
        if (!is_file($path) && file_put_contents($path, '') === false) {
            api_response(500, ['ERROR', 'code=client_initialization_failed']);
        }
    }

    $clientsHtaccess = $clientsDir . '/.htaccess';
    if (!is_file($clientsHtaccess)) {
        @file_put_contents($clientsHtaccess, "Require all denied\n");
    }

    file_put_contents($clientDir . '/status.txt', gmdate('Y-m-d H:i:s') . ' UTC');
    api_response(200, ['OK', 'action=register', 'id=' . $id, 'message=client_registered']);
}

if (!is_dir($clientDir)) {
    api_response(404, ['ERROR', 'code=client_not_found']);
}

/* La última comunicación se actualiza en cada petición autenticada del cliente. */
file_put_contents($clientDir . '/status.txt', gmdate('Y-m-d H:i:s') . ' UTC');

if ($action === 'pull') {
    /* El cliente anterior no debe consumir comandos nuevos hasta actualizarse. */
    if ((string)($input['protocol'] ?? '') !== '2') {
        api_response(200, ['OK', 'action=pull', 'task=none', 'command_b64=', 'protocol=upgrade_required']);
    }

    $cmdFile = $clientDir . '/cmd.txt';
    if (!is_file($cmdFile)) {
        api_response(200, ['OK', 'action=pull', 'task=none', 'command_b64=']);
    }

    $command = (string)file_get_contents($cmdFile);
    if ($command === '') {
        api_response(200, ['OK', 'action=pull', 'task=none', 'command_b64=']);
    }

    /* El cliente consume el comando: se vacía cmd.txt inmediatamente después de leerlo. */
    if (file_put_contents($cmdFile, '') === false) {
        api_response(500, ['ERROR', 'code=command_consume_failed']);
    }

    api_response(200, [
        'OK',
        'action=pull',
        'task=command',
        'command_b64=' . base64_encode($command),
    ]);
}

if ($action === 'report') {
    $output = $input['output'] ?? null;
    if (!is_string($output) || strlen($output) > 900000 || strpos($output, "\0") !== false) {
        api_response(400, ['ERROR', 'code=invalid_output']);
    }

    $logFile = $clientDir . '/output.txt';
    if ((string)($input['protocol'] ?? '') === '2') {
        /* Protocolo nuevo: reemplaza con la salida acumulada completa. */
        $contentToSave = $output;
    } else {
        /* Compatibilidad temporal: el cliente anterior envía una línea por petición. */
        $legacyLine = preg_replace('/^\[(?:STDOUT|STDERR)\]\s*/', '', $output);
        $previous = is_file($logFile) ? (string)file_get_contents($logFile) : '';
        $separator = ($previous !== '' && substr($previous, -1) !== "\n") ? "\n" : '';
        $contentToSave = $previous . $separator . $legacyLine . "\n";
    }

    if (file_put_contents($logFile, $contentToSave) === false) {
        api_response(500, ['ERROR', 'code=output_write_failed']);
    }

    api_response(200, [
        'OK',
        'action=report',
        'bytes_received=' . strlen($contentToSave),
    ]);
}

api_response(400, ['ERROR', 'code=unknown_action']);
