<?php
declare(strict_types=1);

/*
 * API HTTP de MyShell para VentasHLG.
 * Protocolo principal: texto plano UTF-8, campos URL-encoded.
 * Entrada: POST text/plain con action=...&id=...
 * Autenticación: cabecera X-API-Key.
 * Acciones: register, pull, report.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function api_response($status, $lines)
{
    http_response_code($status);
    echo implode("\n", $lines) . "\n";
    exit;
}

function api_id($value)
{
    if (!is_string($value)) {
        api_response(400, array('ERROR', 'code=invalid_id'));
    }

    $id = trim($value);
    if ($id === '' || $id === '.' || $id === '..' ||
        !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/D', $id)) {
        api_response(400, array('ERROR', 'code=invalid_id'));
    }
    return $id;
}

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_response(405, array('ERROR', 'code=method_not_allowed'));
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 100000) {
    api_response(413, array('ERROR', 'code=request_too_large'));
}

/* Acepta texto plano URL-encoded y, durante la transición, JSON antiguo. */
$input = array();
$trimmed = ltrim($raw);
if ($trimmed !== '' && substr($trimmed, 0, 1) === '{') {
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        api_response(400, array('ERROR', 'code=invalid_request'));
    }
    $input = $decoded;
} else {
    parse_str($raw, $input);
}

$configFile = dirname(__DIR__) . '/private/myshell_config.php';
if (!is_file($configFile)) {
    error_log('MyShell API: falta private/myshell_config.php');
    api_response(503, array('ERROR', 'code=server_not_configured'));
}

$config = require $configFile;
$expectedKey = is_array($config) ? (string)($config['api_key'] ?? '') : '';
$providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');

if ($expectedKey === '' ||
    strpos($expectedKey, 'REEMPLAZA_') === 0 ||
    !hash_equals($expectedKey, $providedKey)) {
    api_response(401, array('ERROR', 'code=unauthorized'));
}

$action = (string)($input['action'] ?? '');
$id = api_id($input['id'] ?? null);
$clientsDir = __DIR__ . '/clientes';

if (!is_dir($clientsDir) && !mkdir($clientsDir, 0755, true) && !is_dir($clientsDir)) {
    api_response(500, array('ERROR', 'code=storage_unavailable'));
}
if (is_link($clientsDir)) {
    api_response(500, array('ERROR', 'code=storage_unavailable'));
}

$clientDir = $clientsDir . '/' . $id;
if (is_link($clientDir)) {
    api_response(400, array('ERROR', 'code=invalid_client'));
}

$allowedTasks = array('status', 'hostname', 'uptime', 'disk_usage');

if ($action === 'register') {
    if (!is_dir($clientDir) && !mkdir($clientDir, 0755, true) && !is_dir($clientDir)) {
        api_response(500, array('ERROR', 'code=client_creation_failed'));
    }

    $files = array('cmd.txt' => '', 'output.txt' => '', 'name.txt' => '');
    foreach ($files as $file => $initial) {
        $fullPath = $clientDir . '/' . $file;
        if (!is_file($fullPath) && file_put_contents($fullPath, $initial, LOCK_EX) === false) {
            api_response(500, array('ERROR', 'code=client_initialization_failed'));
        }
    }

    if (!is_file($clientsDir . '/.htaccess')) {
        @file_put_contents($clientsDir . '/.htaccess', "Require all denied\n", LOCK_EX);
    }

    api_response(200, array('OK', 'action=register', 'id=' . $id, 'message=client_registered'));
}

if (!is_dir($clientDir)) {
    api_response(404, array('ERROR', 'code=client_not_found'));
}

if ($action === 'pull') {
    $cmdFile = $clientDir . '/cmd.txt';
    if (!is_file($cmdFile)) {
        api_response(200, array('OK', 'action=pull', 'task=none'));
    }

    $fp = fopen($cmdFile, 'c+');
    if ($fp === false) {
        api_response(500, array('ERROR', 'code=task_storage_unavailable'));
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        api_response(500, array('ERROR', 'code=task_lock_failed'));
    }

    rewind($fp);
    $task = trim((string)stream_get_contents($fp));
    $warning = false;

    if ($task !== '' && !in_array($task, $allowedTasks, true)) {
        $task = '';
        $warning = true;
    }

    if ($task !== '' || $warning) {
        ftruncate($fp, 0);
        fflush($fp);
    }

    flock($fp, LOCK_UN);
    fclose($fp);

    $lines = array('OK', 'action=pull', 'task=' . ($task !== '' ? $task : 'none'));
    if ($warning) {
        $lines[] = 'warning=discarded_unknown_task';
    }
    api_response(200, $lines);
}

if ($action === 'report') {
    $output = $input['output'] ?? null;
    if (!is_string($output)) {
        api_response(400, array('ERROR', 'code=invalid_output'));
    }
    if (strlen($output) > 80000 || strpos($output, "\0") !== false) {
        api_response(413, array('ERROR', 'code=invalid_output'));
    }

    $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $output;
    $logFile = $clientDir . '/output.txt';
    if (file_put_contents($logFile, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
        api_response(500, array('ERROR', 'code=output_write_failed'));
    }

    api_response(200, array('OK', 'action=report', 'bytes_received=' . strlen($output)));
}

api_response(400, array('ERROR', 'code=unknown_action'));
