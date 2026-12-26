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

    $pdo->exec("CREATE TABLE IF NOT EXISTS conexiones_prueba (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        visitor_id CHAR(64) NOT NULL,
        ip_publica VARCHAR(45) NOT NULL,
        hostname VARCHAR(255) NULL,
        puerto_origen INT UNSIGNED NULL,
        fecha_hora DATETIME NOT NULL,
        navegador TEXT NULL,
        INDEX idx_fecha_hora (fecha_hora),
        INDEX idx_ip_publica (ip_publica),
        INDEX idx_visitor_id (visitor_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Migración automática si la tabla ya existía de la primera versión.
    $column = $pdo->query("SHOW COLUMNS FROM conexiones_prueba LIKE 'visitor_id'")->fetch();
    if (!$column) {
        $pdo->exec("ALTER TABLE conexiones_prueba
                    ADD visitor_id CHAR(64) NOT NULL DEFAULT '' AFTER id,
                    ADD INDEX idx_visitor_id (visitor_id)");
    }
} catch (Throwable $e) {
    error_log('Conexiones prueba DB: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo conectar o preparar la base de datos de pruebas.');
}

function conexiones_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
