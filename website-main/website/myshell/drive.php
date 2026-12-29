<?php
declare(strict_types=1);

/*
 * MyShell Google Drive helper.
 * Secrets and OAuth tokens stay in /private, outside the public website.
 */

function ms_drive_config(): array
{
    $path = dirname(__DIR__) . '/private/myshell_google_config.php';
    if (!is_file($path)) {
        throw new RuntimeException('Falta private/myshell_google_config.php. Consulta README.md.');
    }
    $config = require $path;
    if (!is_array($config) || empty($config['client_id']) || empty($config['client_secret']) || empty($config['redirect_uri'])) {
        throw new RuntimeException('La configuración OAuth de Google Drive está incompleta.');
    }
    return $config;
}

function ms_drive_token_path(): string
{
    return dirname(__DIR__) . '/private/myshell_google_token.json';
}

function ms_drive_save_token(array $token): void
{
    $path = ms_drive_token_path();
    $json = json_encode($token, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($path, $json, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo guardar el token OAuth en private/.');
    }
    @chmod($path, 0600);
}

function ms_drive_access_token(): string
{
    $config = ms_drive_config();
    $path = ms_drive_token_path();
    if (!is_file($path)) {
        throw new RuntimeException('Google Drive no está conectado. Pulsa «Conectar Google Drive».');
    }

    $token = json_decode((string)file_get_contents($path), true);
    if (!is_array($token) || empty($token['refresh_token'])) {
        throw new RuntimeException('El token de Google Drive no contiene refresh_token. Vuelve a conectar Google Drive.');
    }

    $expiresAt = (int)($token['created'] ?? 0) + (int)($token['expires_in'] ?? 0);
    if (!empty($token['access_token']) && $expiresAt > time() + 90) {
        return (string)$token['access_token'];
    }

    $response = ms_http_request('POST', 'https://oauth2.googleapis.com/token', [
        'Content-Type: application/x-www-form-urlencoded',
    ], http_build_query([
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'refresh_token' => $token['refresh_token'],
        'grant_type' => 'refresh_token',
    ]));
    $fresh = json_decode($response['body'], true);
    if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($fresh) || empty($fresh['access_token'])) {
        throw new RuntimeException('Google no pudo renovar el acceso. Vuelve a conectar Google Drive desde MyShell.');
    }

    $token = array_merge($token, $fresh, ['created' => time()]);
    ms_drive_save_token($token);
    return (string)$token['access_token'];
}

function ms_http_request(string $method, string $url, array $headers = [], ?string $body = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión cURL de PHP no está disponible en el alojamiento.');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $result = curl_exec($ch);
    if ($result === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('Error de conexión: ' . $error);
    }
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => (string)$result];
}

function ms_drive_request(string $method, string $url, ?string $body = null, string $contentType = 'application/json'): array
{
    $headers = ['Authorization: Bearer ' . ms_drive_access_token()];
    if ($body !== null) {
        $headers[] = 'Content-Type: ' . $contentType;
    }
    $response = ms_http_request($method, $url, $headers, $body);
    $data = json_decode($response['body'], true);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        $message = is_array($data) ? (string)($data['error']['message'] ?? 'Error de Google Drive') : 'Error de Google Drive';
        throw new RuntimeException('Google Drive (' . $response['status'] . '): ' . $message);
    }
    return is_array($data) ? $data : ['raw' => $response['body']];
}

function ms_drive_escape_query(string $value): string
{
    return str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
}

function ms_drive_list(string $query): array
{
    $url = 'https://www.googleapis.com/drive/v3/files?' . http_build_query([
        'q' => $query . " and trashed = false",
        'pageSize' => 1000,
        'orderBy' => 'name',
        'fields' => 'files(id,name,mimeType,modifiedTime,webViewLink),nextPageToken',
        'spaces' => 'drive',
    ]);
    $result = ms_drive_request('GET', $url);
    return is_array($result['files'] ?? null) ? $result['files'] : [];
}

function ms_drive_find_folder(string $name, ?string $parentId = null): ?array
{
    $q = "mimeType = 'application/vnd.google-apps.folder' and name = '" . ms_drive_escape_query($name) . "'";
    if ($parentId !== null) {
        $q .= " and '" . ms_drive_escape_query($parentId) . "' in parents";
    }
    $items = ms_drive_list($q);
    return $items[0] ?? null;
}

function ms_drive_children(string $parentId): array
{
    return ms_drive_list("'" . ms_drive_escape_query($parentId) . "' in parents");
}

function ms_drive_find_file(string $name, string $parentId): ?array
{
    $q = "name = '" . ms_drive_escape_query($name) . "' and '" . ms_drive_escape_query($parentId) . "' in parents";
    $items = ms_drive_list($q);
    foreach ($items as $item) {
        if (($item['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') return $item;
    }
    return null;
}

function ms_drive_read_file(string $fileId): string
{
    $url = 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId) . '?alt=media';
    $response = ms_http_request('GET', $url, [
        'Authorization: Bearer ' . ms_drive_access_token(),
    ]);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('Google Drive no pudo leer el archivo (' . $response['status'] . ').');
    }
    return $response['body'];
}

function ms_drive_create_file(string $name, string $parentId, string $content = ''): array
{
    $metadata = json_encode(['name' => $name, 'mimeType' => 'text/plain', 'parents' => [$parentId]]);
    $created = ms_drive_request('POST', 'https://www.googleapis.com/drive/v3/files?fields=id,name', $metadata ?: '{}');
    if (empty($created['id'])) throw new RuntimeException('No se pudo crear ' . $name . ' en Google Drive.');
    if ($content !== '') ms_drive_write_file((string)$created['id'], $content);
    return $created;
}

function ms_drive_write_file(string $fileId, string $content): void
{
    ms_drive_request(
        'PATCH',
        'https://www.googleapis.com/upload/drive/v3/files/' . rawurlencode($fileId) . '?uploadType=media',
        $content,
        'text/plain; charset=utf-8'
    );
}

function ms_drive_file_content(?array $file, string $default = ''): string
{
    return $file && !empty($file['id']) ? ms_drive_read_file((string)$file['id']) : $default;
}

function ms_drive_context(): array
{
    $root = ms_drive_find_folder('MyShell');
    if (!$root) return ['root' => null, 'clients_folder' => null, 'server_folder' => null, 'clients' => []];

    $clientsFolder = ms_drive_find_folder('clientes', (string)$root['id']);
    $serverFolder = ms_drive_find_folder('servidor', (string)$root['id']);
    if (!$clientsFolder) return ['root' => $root, 'clients_folder' => null, 'server_folder' => $serverFolder, 'clients' => []];

    /* El índice central aporta metadatos descriptivos; las carpetas UUID siguen siendo la fuente de los archivos. */
    $registryNames = [];
    $registryFile = $serverFolder ? ms_drive_find_file('clients.json', (string)$serverFolder['id']) : null;
    if ($registryFile) {
        $registryData = json_decode(ms_drive_read_file((string)$registryFile['id']), true);
        $records = is_array($registryData['clients'] ?? null) ? $registryData['clients'] : $registryData;
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!is_array($record)) continue;
                $registryId = strtolower((string)($record['uuid'] ?? $record['id'] ?? $record['client_id'] ?? ''));
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $registryId)) continue;
                $registryNames[$registryId] = trim((string)($record['name'] ?? $record['nombre'] ?? ''));
            }
        }
    }

    $items = [];
    foreach (ms_drive_children((string)$clientsFolder['id']) as $folder) {
        if (($folder['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') continue;
        $id = strtolower((string)$folder['name']);
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id)) continue;
        $files = [];
        foreach (ms_drive_children((string)$folder['id']) as $file) $files[(string)$file['name']] = $file;
        $fileName = trim(ms_drive_file_content($files['name.txt'] ?? null));
        $items[] = [
            'id' => $id,
            'folder_id' => (string)$folder['id'],
            'nombre' => $fileName !== '' ? $fileName : (string)($registryNames[$id] ?? ''),
            'status' => trim(ms_drive_file_content($files['status.txt'] ?? null)),
            'pending' => trim(ms_drive_file_content($files['cmd.txt'] ?? null)) !== '',
            'cmd_file' => $files['cmd.txt'] ?? null,
            'output_file' => $files['output.txt'] ?? null,
            'name_file' => $files['name.txt'] ?? null,
            'status_file' => $files['status.txt'] ?? null,
        ];
    }
    usort($items, static fn($a, $b) => strcasecmp($a['nombre'] ?: $a['id'], $b['nombre'] ?: $b['id']));
    return ['root' => $root, 'clients_folder' => $clientsFolder, 'server_folder' => $serverFolder, 'clients' => $items];
}

function ms_drive_client(array $context, string $id): ?array
{
    foreach ($context['clients'] as $client) if ($client['id'] === strtolower($id)) return $client;
    return null;
}
