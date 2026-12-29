<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}

$id = strtolower(trim((string)($_GET['id'] ?? '')));
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id)) {
    http_response_code(400);
    exit('ID no válido.');
}

require __DIR__ . '/drive.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

try {
    $context = ms_drive_context();
    $client = ms_drive_client($context, $id);
    if (!$client) {
        http_response_code(404);
        exit('Cliente no encontrado.');
    }
    /* PHP solo consulta output.txt; nunca lo modifica. */
    echo ms_drive_file_content($client['output_file'] ?? null);
} catch (Throwable $e) {
    http_response_code(503);
    echo 'No se pudo consultar Google Drive: ' . $e->getMessage();
}
