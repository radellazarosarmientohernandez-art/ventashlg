<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../conexion.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Acceso restringido.']); exit;
}
$id = trim((string)($_GET['id'] ?? ''));
if ($id === '' || strlen($id) > 64) {
    http_response_code(400); echo json_encode(['ok'=>false,'error'=>'ID no válido.']); exit;
}
$q = $conexion->prepare('SELECT output FROM myshell_clientes WHERE id_cliente = ? LIMIT 1');
$q->execute([$id]);
$row = $q->fetch(PDO::FETCH_ASSOC);
if (!$row) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Cliente no encontrado.']); exit; }
echo json_encode(['ok'=>true,'output'=>(string)$row['output']], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
