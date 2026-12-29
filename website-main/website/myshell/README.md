# MyShell para VentasHLG

MyShell es el panel web de administración y el punto HTTP de comunicación con los clientes Python. El repositorio del cliente Python es independiente: `radellazarosarmientohernandez-art/tmp`. Los cambios descritos aquí afectan únicamente a VentasHLG.

## Archivos de cada cliente

Cada cliente se identifica con un UUID v4 persistente y tiene una carpeta propia:

```
myshell/
└── clientes/
    └── <UUID>/
        ├── cmd.txt
        ├── output.txt
        ├── name.txt
        └── status.txt
```

- `cmd.txt`: contiene como máximo un comando pendiente.
- `output.txt`: contiene la salida textual acumulada completa del proceso hijo. stdout y stderr se mezclan en el mismo texto.
- `name.txt`: nombre descriptivo que puede asignar el administrador.
- `status.txt`: fecha y hora UTC de la última comunicación del cliente.

El directorio `clientes` está protegido para impedir el acceso directo a sus archivos por HTTP. El acceso se realiza mediante la API.

## Configuración

En el alojamiento, copia `private/myshell_config.example.php` como `private/myshell_config.php` y coloca en `api_key` la misma clave que ya está configurada en `client/conf.ini` del cliente Python. El archivo real no debe publicarse en GitHub.

API:
`https://ventashlg.infinityfree.me/myshell/api.php`

La API recibe peticiones POST con campos `application/x-www-form-urlencoded; charset=utf-8`. La clave se envía en la cabecera `X-API-Key`. Todas las respuestas son texto plano UTF-8: comienzan con `OK` o `ERROR` y después contienen líneas `clave=valor`.

## Registro del cliente

Petición:

```
action=register&id=<UUID-v4>
```

La API crea la carpeta del cliente y los archivos iniciales si todavía no existen. No borra los archivos de un cliente ya registrado.

Respuesta:

```
OK
action=register
id=<UUID-v4>
message=client_registered
```

## Recepción de comandos

El panel web solo escribe en `cmd.txt` cuando está vacío. Si todavía contiene un comando que el cliente no ha recogido, el panel informa al administrador y no sobrescribe el contenido.

El cliente consulta:

```
action=pull&id=<UUID-v4>&protocol=2
```

Si no hay comando:

```
OK
action=pull
task=none
command_b64=
```

Si hay un comando, la API lo lee, vacía `cmd.txt` y devuelve:

```
OK
action=pull
task=command
command_b64=<comando codificado en Base64>
```

El cliente nuevo debe enviar `protocol=2`, decodificar `command_b64` como Base64 UTF-8 y entregar el texto resultante al proceso hijo. Los clientes antiguos que no envían `protocol=2` reciben `task=none` y no consumen el comando, de modo que no lo pierden antes de actualizarse. El contenido puede incluir espacios, signos de puntuación y saltos de línea.

## Envío de la salida

El cliente mantiene en memoria la salida textual acumulada desde el inicio del proceso hijo, combinando stdout y stderr sin etiquetas ni separación. Cada reporte envía el acumulado completo:

```
action=report&id=<UUID-v4>&protocol=2&output=<salida acumulada URL-encoded>
```

Con `protocol=2`, la API reemplaza el contenido de `output.txt` con el texto recibido. No añade marcas de tiempo ni separa stdout de stderr. Temporalmente, si recibe el reporte del cliente antiguo sin `protocol=2`, elimina las etiquetas `[STDOUT]`/`[STDERR]` y añade la línea al archivo para mantener visible su salida mientras se actualiza TMP.

Respuesta:

```
OK
action=report
bytes_received=<cantidad>
```

## Panel web

Accede a `https://ventashlg.infinityfree.me/myshell/` con una cuenta administradora.

El panel permite:

- Seleccionar un cliente registrado.
- Asignarle un nombre descriptivo.
- Enviar un comando solo cuando `cmd.txt` está vacío.
- Consultar `output.txt` automáticamente cada tres segundos.

El navegador compara la nueva lectura con la anterior. Cuando el contenido nuevo conserva el texto previo como prefijo, añade únicamente los caracteres nuevos al final del textarea. Si el contenido fue reiniciado o cambió desde el principio, reemplaza el texto mostrado para volver a sincronizarlo.

PHP solo consulta y muestra `output.txt`; el panel no ofrece una acción para modificarlo ni vaciarlo.

## Importante sobre la sincronización del cliente

La API de este repositorio ya devuelve comandos en el campo `command_b64` y espera que `report` reciba la salida completa acumulada. El cliente Python actual del repositorio TMP todavía utiliza el protocolo anterior de tareas permitidas y reportes por líneas. Por eso, no envíes comandos desde el panel hasta que se actualice el cliente Python. El repositorio TMP no se ha modificado en este trabajo.
