<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['usuario_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido al administrador.');
}

require __DIR__ . '/drive.php';

try {
    $config = ms_drive_config();
    $state = bin2hex(random_bytes(24));
    $_SESSION['myshell_google_oauth_state'] = $state;

    $params = [
        'client_id' => $config['client_id'],
        'redirect_uri' => $config['redirect_uri'],
        'response_type' => 'code',
        'scope' => 'https://www.googleapis.com/auth/drive.file',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'include_granted_scopes' => 'true',
        'state' => $state,
    ];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Configuración MyShell</title><body><h2>No se pudo iniciar la conexión con Google Drive</h2><p>' .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') .
        '</p><p>Configura private/myshell_google_config.php siguiendo README.md.</p><p><a href="index.php">Volver a MyShell</a></p></body></html>';
}
