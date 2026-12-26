<?php
declare(strict_types=1);

$configFile = dirname(__DIR__) . '/private/conexiones_db.php';
if (!is_file($configFile)) {
    error_log('Conexiones prueba DB: no existe el archivo privado de configuración.');
    http_response_code(503);
    exit('El módulo aún no está configurado. Falta el archivo privado private/conexiones_db.php.');
}

$dbConfig = require $configFile;
foreach (['host', 'database', 'username', 'password'] as $key) {
    if (!isset($dbConfig[$key]) || !is_string($dbConfig[$key]) || ($key !== 'password' && $dbConfig[$key] === '')) {
        error_log('Conexiones prueba DB: configuración incompleta (' . $key . ').');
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

    // Crear la tabla cuando no exista. No se eliminan tablas ni registros.
    $pdo->exec("CREATE TABLE IF NOT EXISTS conexiones_prueba (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        visitor_id CHAR(64) NOT NULL DEFAULT '',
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

    // INFORMATION_SCHEMA evita depender de parámetros dentro de SHOW,
    // cuyo soporte varía entre versiones de MySQL y MariaDB.
    $columnas = [
        'visitor_id' => "ALTER TABLE conexiones_prueba ADD visitor_id CHAR(64) NOT NULL DEFAULT '' AFTER id",
        'fingerprint_hash' => "ALTER TABLE conexiones_prueba ADD fingerprint_hash CHAR(64) NULL AFTER navegador",
        'device_info' => "ALTER TABLE conexiones_prueba ADD device_info TEXT NULL AFTER fingerprint_hash",
        'device_status' => "ALTER TABLE conexiones_prueba ADD device_status VARCHAR(40) NULL AFTER device_info",
    ];

    $checkColumna = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabla AND COLUMN_NAME = :columna'
    );

    foreach ($columnas as $nombre => $sql) {
        $checkColumna->execute([':tabla' => 'conexiones_prueba', ':columna' => $nombre]);
        if ((int)$checkColumna->fetchColumn() === 0) {
            $pdo->exec($sql);
        }
    }

    $indices = [
        'idx_visitor_id' => 'visitor_id',
        'idx_fingerprint_hash' => 'fingerprint_hash',
    ];
    $checkIndice = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabla AND INDEX_NAME = :indice'
    );

    foreach ($indices as $indice => $columna) {
        $checkIndice->execute([':tabla' => 'conexiones_prueba', ':indice' => $indice]);
        if ((int)$checkIndice->fetchColumn() === 0) {
            $pdo->exec("CREATE INDEX {$indice} ON conexiones_prueba ({$columna})");
        }
    }
} catch (Throwable $e) {
    // El detalle queda en el registro de errores del servidor, no se muestra
    // al visitante para no revelar nombres internos ni datos de conexión.
    error_log('Conexiones prueba DB [' . get_class($e) . ']: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo conectar o preparar la base de datos de pruebas. El administrador puede consultar el registro de errores PHP.');
}

function conexiones_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
