CREATE TABLE IF NOT EXISTS myshell_clientes (
    id_cliente VARCHAR(64) NOT NULL,
    nombre VARCHAR(120) NOT NULL DEFAULT '',
    cmd VARCHAR(64) NOT NULL DEFAULT '',
    output LONGTEXT NOT NULL,
    PRIMARY KEY (id_cliente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
