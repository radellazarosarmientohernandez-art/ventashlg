<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || (($_SESSION['rol'] ?? '') !== 'admin')) {
    http_response_code(403);
    exit('Acceso denegado. Solo un administrador puede resetear los registros.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_conexiones']) || !hash_equals($_SESSION['csrf_conexiones'], $token)) {
    http_response_code(403);
    exit('Solicitud no válida o sesión caducada. Regresa y vuelve a intentarlo.');
}

require_once __DIR__ . '/config.php';
try {
    $pdo->exec('TRUNCATE TABLE conexiones_prueba');
    $_SESSION['csrf_conexiones'] = bin2hex(random_bytes(32));
    header('Location: index.php?reset=1', true, 303);
    exit;
} catch (Throwable $e) {
    error_log('No se pudieron resetear los registros de conexiones: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudieron resetear los registros.');
}
