<?php
declare(strict_types=1);
session_start();
if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}
$id = trim((string)($_GET['id'] ?? ''));
if ($id === '' || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $id)) {
    http_response_code(400);
    exit('ID no válido.');
}
$dir = __DIR__ . '/clientes/' . $id;
$file = $dir . '/output.txt';
if (!is_file($file)) {
    http_response_code(404);
    exit('Cliente no encontrado.');
}
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
readfile($file);
