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

## API HTTP para el cliente Python

También está disponible `api.php`. Esta interfaz usa HTTP POST y JSON UTF-8; no requiere FTP ni conexiones remotas a MySQL. El cliente Python debe enviar la clave mediante la cabecera `X-API-Key` y un cuerpo JSON.

Antes de usarla, copia `private/myshell_config.example.php` como `private/myshell_config.php` en el alojamiento y configura `api_key` con una clave aleatoria larga. No publiques ese archivo ni incluyas la clave en Git.

URL: `https://TU-DOMINIO/myshell/api.php`

Ejemplo de registro:
```http
POST /myshell/api.php
Content-Type: application/json
X-API-Key: TU_CLAVE
```
```json
{"action":"register","id":"identificador-del-equipo"}
```

Consultar y consumir la tarea pendiente:
```json
{"action":"pull","id":"identificador-del-equipo"}
```
La respuesta contiene `task` con una de estas tareas: `status`, `hostname`, `uptime`, `disk_usage`; si no hay tarea pendiente, `task` será `null`. La tarea se consume al consultarla.

Enviar el resultado:
```json
{"action":"report","id":"identificador-del-equipo","output":"Texto devuelto por el cliente"}
```

Todas las respuestas son JSON. Los errores incluyen `ok: false` y un código en `error`. El nombre descriptivo del cliente sigue siendo exclusivo del administrador y se configura desde el panel web. La API no acepta comandos arbitrarios del sistema.

