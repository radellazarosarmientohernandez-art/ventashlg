# MyShell para VentasHLG

Módulo de administración de clientes. El panel PHP administra los clientes y sus tareas permitidas. La comunicación del cliente Python con el alojamiento se realiza mediante la API HTTP de texto plano descrita abajo; no requiere conexiones remotas a MySQL ni FTP para las operaciones de la API.

## Estructura de los clientes

En myshell/clientes/IDENTIFICADOR/ se mantienen:

- cmd.txt: tarea pendiente que escribe el administrador y consume el cliente.
- output.txt: resultados acumulados del cliente.
- name.txt: nombre descriptivo asignado exclusivamente por el administrador.
- .htaccess: impide descargar estos archivos directamente por HTTP.

El nombre descriptivo se configura desde el panel web. Accede a /myshell/ con una cuenta cuyo rol sea admin.

## Configuración de la API

En el alojamiento, copia private/myshell_config.example.php como private/myshell_config.php y configura allí una clave aleatoria larga. No publiques el archivo real ni incluyas la clave en GitHub.

URL: https://TU-DOMINIO/myshell/api.php

La API usa solicitudes HTTP POST con cuerpo de texto plano URL-encoded y devuelve respuestas text/plain; charset=utf-8. La clave se envía exclusivamente en la cabecera X-API-Key.

Formato de petición: action=register&id=identificador-del-equipo

Los campos y sus valores deben codificarse como URL-encoded (por ejemplo, usando urllib.parse.urlencode en Python). Para report, el campo output también debe codificarse de esa manera, de modo que pueda contener espacios, saltos de línea y caracteres especiales.

### Registrar un cliente

Cabeceras:
- Content-Type: text/plain; charset=utf-8
- X-API-Key: TU_CLAVE

Cuerpo:
action=register&id=equipo-prueba

Respuesta:
OK
action=register
id=equipo-prueba
message=client_registered

### Consultar y consumir una tarea

Cuerpo:
action=pull&id=equipo-prueba

Respuesta si no hay tarea:
OK
action=pull
task=none

Si hay una tarea, task será uno de estos valores: status, hostname, uptime, disk_usage. La tarea se consume al consultarla.

### Enviar resultados

Cuerpo URL-encoded:
action=report&id=equipo-prueba&output=Texto%20devuelto%20por%20el%20cliente

Respuesta:
OK
action=report
bytes_received=...

### Errores

Las respuestas de error también son texto plano:
ERROR
code=unauthorized

La API puede aceptar temporalmente cuerpos JSON de clientes antiguos, pero todas las respuestas se devuelven como texto plano. El protocolo recomendado para Python es texto plano URL-encoded.

## Tareas permitidas

- status
- hostname
- uptime
- disk_usage

No se admiten comandos arbitrarios del sistema.
