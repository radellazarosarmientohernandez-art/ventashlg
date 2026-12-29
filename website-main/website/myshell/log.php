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

$file = __DIR__ . '/clientes/' . $id . '/output.txt';
if (!is_file($file)) {
    http_response_code(404);
    exit('Cliente no encontrado.');
}

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

/* Este endpoint solo lee output.txt; nunca lo modifica. */
readfile($file);
