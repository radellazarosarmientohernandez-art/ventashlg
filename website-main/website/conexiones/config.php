<?php
declare(strict_types=1);

$configFile = dirname(__DIR__) . '/private/conexiones_db.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('El módulo aún no está configurado. Falta el archivo privado private/conexiones_db.php.');
}

$dbConfig = require $configFile;
foreach (['host', 'database', 'username', 'password'] as $key) {
    if (!isset($dbConfig[$key]) || !is_string($dbConfig[$key]) || $dbConfig[$key] === '') {
        http_response_code(503);
        exit('La configuración privada de la base de datos está incompleta.');
    }
}

try {
    $pdo = new PDO(
        'mysql:host=' . $dbConfig['host'] . ';dbname=' . $dbConfig['database'] . ';charset=utf8mb4',
        $dbConfig['username'],
        $dbConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // La tabla se crea si no existe. Las migraciones siguientes son aditivas:
    // no eliminan ni reemplazan los registros que ya estén guardados.
    $pdo->exec("CREATE TABLE IF NOT EXISTS conexiones_prueba (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        visitor_id CHAR(64) NOT NULL,
        ip_publica VARCHAR(45) NOT NULL,
        hostname VARCHAR(255) NULL,
        puerto_origen INT UNSIGNED NULL,
        fecha_hora DATETIME NOT NULL,
        navegador TEXT NULL,
        fingerprint_hash CHAR(64) NULL,
        device_info TEXT NULL,
        device_status VARCHAR(40) NULL,
        INDEX idx_fecha_hora (fecha_hora),
        INDEX idx_ip_publica (ip_publica),
        INDEX idx_visitor_id (visitor_id),
        INDEX idx_fingerprint_hash (fingerprint_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Compatibilidad con instalaciones anteriores de la tabla.
    $columnas = [
        'visitor_id' => "ALTER TABLE conexiones_prueba ADD visitor_id CHAR(64) NOT NULL DEFAULT '' AFTER id",
        'fingerprint_hash' => "ALTER TABLE conexiones_prueba ADD fingerprint_hash CHAR(64) NULL AFTER navegador",
        'device_info' => "ALTER TABLE conexiones_prueba ADD device_info TEXT NULL AFTER fingerprint_hash",
        'device_status' => "ALTER TABLE conexiones_prueba ADD device_status VARCHAR(40) NULL AFTER device_info",
    ];
    foreach ($columnas as $nombre => $sql) {
        $check = $pdo->prepare("SHOW COLUMNS FROM conexiones_prueba LIKE :columna");
        $check->execute([':columna' => $nombre]);
        if (!$check->fetch()) {
            $pdo->exec($sql);
        }
    }

    $indices = [
        'idx_visitor_id' => 'visitor_id',
        'idx_fingerprint_hash' => 'fingerprint_hash',
    ];
    foreach ($indices as $indice => $columna) {
        $check = $pdo->prepare("SHOW INDEX FROM conexiones_prueba WHERE Key_name = :indice");
        $check->execute([':indice' => $indice]);
        if (!$check->fetch()) {
            $pdo->exec("CREATE INDEX {$indice} ON conexiones_prueba ({$columna})");
        }
    }
} catch (Throwable $e) {
    error_log('Conexiones prueba DB: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo conectar o preparar la base de datos de pruebas.');
}

function conexiones_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
