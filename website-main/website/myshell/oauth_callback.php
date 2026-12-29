<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}

require __DIR__ . '/drive.php';

try {
    $expectedState = (string)($_SESSION['myshell_google_oauth_state'] ?? '');
    $receivedState = (string)($_GET['state'] ?? '');
    unset($_SESSION['myshell_google_oauth_state']);
    if ($expectedState === '' || !hash_equals($expectedState, $receivedState)) {
        throw new RuntimeException('La validación de seguridad OAuth no coincide. Vuelve a iniciar la conexión.');
    }
    if (!empty($_GET['error'])) {
        throw new RuntimeException('Google canceló o rechazó la autorización: ' . (string)$_GET['error']);
    }
    $code = (string)($_GET['code'] ?? '');
    if ($code === '') throw new RuntimeException('Google no devolvió el código de autorización.');

    $config = ms_drive_config();
    $response = ms_http_request('POST', 'https://oauth2.googleapis.com/token', [
        'Content-Type: application/x-www-form-urlencoded',
    ], http_build_query([
        'code' => $code,
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'redirect_uri' => $config['redirect_uri'],
        'grant_type' => 'authorization_code',
    ]));
    $token = json_decode($response['body'], true);
    if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($token) || empty($token['access_token'])) {
        throw new RuntimeException('No se pudo obtener el token de Google: ' . (string)($token['error_description'] ?? $token['error'] ?? 'respuesta no válida'));
    }

    $old = [];
    if (is_file(ms_drive_token_path())) {
        $old = json_decode((string)file_get_contents(ms_drive_token_path()), true) ?: [];
    }
    if (empty($token['refresh_token']) && !empty($old['refresh_token'])) {
        $token['refresh_token'] = $old['refresh_token'];
    }
    if (empty($token['refresh_token'])) {
        throw new RuntimeException('Google no entregó refresh_token. Pulsa «Conectar Google Drive» de nuevo para autorizar con consentimiento.');
    }
    $token['created'] = time();
    ms_drive_save_token($token);
    header('Location: index.php?drive=connected');
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Error OAuth</title><body><h2>No se pudo conectar Google Drive</h2><p>' .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') .
        '</p><p><a href="index.php">Volver a MyShell</a></p></body></html>';
}
