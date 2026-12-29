<?php
declare(strict_types=1);

/*
 * API HTTP de MyShell para VentasHLG.
 * Entrada: JSON UTF-8 mediante POST.
 * Autenticación: cabecera X-API-Key o propiedad api_key.
 * Acciones: register, pull, report.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function api_response(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function api_id(mixed $value): string {
    if (!is_string($value)) api_response(400, ['ok' => false, 'error' => 'invalid_id']);
    $id = trim($value);
    if ($id === '' || $id === '.' || $id === '..' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/D', $id)) {
        api_response(400, ['ok' => false, 'error' => 'invalid_id']);
    }
    return $id;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    api_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 100000) {
    api_response(413, ['ok' => false, 'error' => 'request_too_large']);
}

try {
    $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    api_response(400, ['ok' => false, 'error' => 'invalid_json']);
}
if (!is_array($input)) api_response(400, ['ok' => false, 'error' => 'invalid_request']);

$configFile = dirname(__DIR__) . '/private/myshell_config.php';
if (!is_file($configFile)) {
    error_log('MyShell API: falta private/myshell_config.php');
    api_response(503, ['ok' => false, 'error' => 'server_not_configured']);
}
$config = require $configFile;
$expectedKey = is_array($config) ? (string)($config['api_key'] ?? '') : '';
$providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? ($input['api_key'] ?? ''));
if ($expectedKey === '' || str_contains($expectedKey, 'REEMPLAZA_') || !hash_equals($expectedKey, $providedKey)) {
    api_response(401, ['ok' => false, 'error' => 'unauthorized']);
}

$action = (string)($input['action'] ?? '');
$id = api_id($input['id'] ?? null);
$clientsDir = __DIR__ . '/clientes';

if (!is_dir($clientsDir) && !mkdir($clientsDir, 0755, true) && !is_dir($clientsDir)) {
    api_response(500, ['ok' => false, 'error' => 'storage_unavailable']);
}
if (is_link($clientsDir)) api_response(500, ['ok' => false, 'error' => 'storage_unavailable']);

$clientDir = $clientsDir . '/' . $id;
if (is_link($clientDir)) api_response(400, ['ok' => false, 'error' => 'invalid_client']);
$allowedTasks = ['status', 'hostname', 'uptime', 'disk_usage'];

if ($action === 'register') {
    if (!is_dir($clientDir) && !mkdir($clientDir, 0755, true) && !is_dir($clientDir)) {
        api_response(500, ['ok' => false, 'error' => 'client_creation_failed']);
    }
    foreach (['cmd.txt' => '', 'output.txt' => '', 'name.txt' => ''] as $file => $initial) {
        $fullPath = $clientDir . '/' . $file;
        if (!is_file($fullPath) && file_put_contents($fullPath, $initial, LOCK_EX) === false) {
            api_response(500, ['ok' => false, 'error' => 'client_initialization_failed']);
        }
    }
    if (!is_file($clientsDir . '/.htaccess')) {
        @file_put_contents($clientsDir . '/.htaccess', "Require all denied\n", LOCK_EX);
    }
    api_response(200, ['ok' => true, 'action' => 'register', 'id' => $id, 'message' => 'client_registered']);
}

if (!is_dir($clientDir)) api_response(404, ['ok' => false, 'error' => 'client_not_found']);

if ($action === 'pull') {
    $cmdFile = $clientDir . '/cmd.txt';
    if (!is_file($cmdFile)) api_response(200, ['ok' => true, 'action' => 'pull', 'task' => null]);
    $fp = fopen($cmdFile, 'c+');
    if ($fp === false) api_response(500, ['ok' => false, 'error' => 'task_storage_unavailable']);
    try {
        if (!flock($fp, LOCK_EX)) api_response(500, ['ok' => false, 'error' => 'task_lock_failed']);
        rewind($fp);
        $task = trim((string)stream_get_contents($fp));
        if ($task !== '' && !in_array($task, $allowedTasks, true)) {
            ftruncate($fp, 0);
            fflush($fp);
            api_response(200, ['ok' => true, 'action' => 'pull', 'task' => null, 'warning' => 'discarded_unknown_task']);
        }
        if ($task !== '') {
            ftruncate($fp, 0);
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }
    api_response(200, ['ok' => true, 'action' => 'pull', 'task' => ($task !== '' ? $task : null)]);
}

if ($action === 'report') {
    $output = $input['output'] ?? null;
    if (!is_string($output)) api_response(400, ['ok' => false, 'error' => 'invalid_output']);
    if (strlen($output) > 80000) api_response(413, ['ok' => false, 'error' => 'output_too_large']);
    if (str_contains($output, "\0")) api_response(400, ['ok' => false, 'error' => 'invalid_output']);
    $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $output;
    $logFile = $clientDir . '/output.txt';
    if (file_put_contents($logFile, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
        api_response(500, ['ok' => false, 'error' => 'output_write_failed']);
    }
    api_response(200, ['ok' => true, 'action' => 'report', 'bytes_received' => strlen($output)]);
}

api_response(400, ['ok' => false, 'error' => 'unknown_action']);
