# MyShell para VentasHLG

Módulo independiente de administración de clientes. La comunicación entre el cliente Python y el alojamiento se realiza mediante FTPS y archivos de texto plano. No utiliza la API HTTP ni JSON, y no necesita una tabla MySQL para registrar clientes.

## Estructura

En `myshell/clientes/IDENTIFICADOR/` se mantienen:

- `cmd.txt`: tarea pendiente que escribe el administrador y consume el cliente.
- `output.txt`: resultados acumulados del cliente.
- `name.txt`: nombre descriptivo asignado exclusivamente por el administrador.
- `.htaccess`: impide descargar estos archivos directamente por HTTP.

El programa Python crea el directorio y los archivos de comunicación al conectarse por FTP. El panel PHP administra los mismos archivos en el sistema de archivos del alojamiento.

## Configuración del cliente

En `client/conf.ini` del repositorio TMP configura `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_PORT` y, si fuera necesario, `FTP_REMOTE_DIR`. No subas `conf.ini` a GitHub.

Se recomienda FTPS explícito (`FTP_TLS = true`). La ruta remota predeterminada es `myshell/clientes`, relativa al directorio inicial de la cuenta FTP.

## Panel

Accede a `/myshell/` con una cuenta cuyo rol sea `admin`. Desde allí puedes asignar nombres, enviar tareas permitidas, consultar el registro automáticamente y limpiar registros.

## Tareas permitidas

- `status`
- `hostname`
- `uptime`
- `disk_usage`

No se admiten comandos arbitrarios del sistema.
