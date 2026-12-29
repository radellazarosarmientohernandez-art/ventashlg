# MyShell para VentasHLG

MyShell es el panel web de administración de los clientes Python. Los datos compartidos se almacenan directamente en Google Drive mediante Drive API. El repositorio del cliente Python es independiente: `radellazarosarmientohernandez-art/tmp`. Este trabajo modifica únicamente el repositorio VentasHLG.

## Estructura de Google Drive

La cuenta Google autorizada debe contener esta estructura (el cliente Python la creará al registrarse):

```
MyShell/
├── clientes/
│   └── <UUID-v4>/
│       ├── cmd.txt
│       ├── output.txt
│       ├── name.txt
│       └── status.txt
└── servidor/
    └── clients.json
```

- Cada cliente se identifica por un UUID v4 persistente.
- `cmd.txt` contiene como máximo un comando pendiente. PHP solo lo escribe cuando está vacío. Si todavía contiene texto, el panel informa al administrador y no lo sobrescribe. El cliente lee y elimina el contenido cuando lo recoge.
- `output.txt` contiene la salida textual completa acumulada desde el inicio del proceso hijo. stdout y stderr se mezclan en el mismo texto. El cliente reemplaza el archivo con el acumulado completo.
- PHP solo consulta y muestra `output.txt`; nunca lo modifica ni lo vacía.
- El textarea consulta el archivo cada tres segundos. Si la nueva versión comienza con el texto ya mostrado, añade únicamente el fragmento nuevo. Si el contenido fue reiniciado, resincroniza el textarea con el contenido completo.
- `name.txt` permite al administrador asignar un nombre descriptivo.
- `status.txt` muestra el último estado/aviso de comunicación escrito por el cliente.\n- El panel consulta `servidor/clients.json` para recuperar nombres descriptivos de respaldo y enumera las carpetas UUID de `clientes/` para acceder a los archivos de cada equipo.

## Configurar OAuth Web en Google Cloud

1. Comprueba que Google Drive API esté habilitada en el mismo proyecto de Google Cloud que utiliza el cliente Python.
2. En Google Auth Platform, conserva la aplicación External y agrega la cuenta Google administradora como Test User si la aplicación está en Testing.
3. Usa el cliente OAuth **MyShell-Web**, de tipo **Web application**. No uses el JSON del cliente Desktop.
4. En Authorized redirect URIs debe existir exactamente:
   `https://ventashlg.infinityfree.me/myshell/oauth_callback.php`
5. El origen JavaScript autorizado, si lo solicita la configuración, es:
   `https://ventashlg.infinityfree.me`
6. El panel solicita el scope:
   `https://www.googleapis.com/auth/drive.file`
7. Copia `private/myshell_google_config.example.php` como `private/myshell_google_config.php` y completa `client_id` y `client_secret` con los valores del cliente **MyShell-Web**. Mantén el redirect URI indicado.
8. Sube el archivo real de configuración directamente a `website/private/` en el alojamiento. No lo subas a GitHub.
9. Inicia sesión en VentasHLG con la cuenta administradora, abre MyShell y pulsa **Conectar Google Drive**. Autoriza con la misma cuenta Google que utilizará el cliente Python.
10. El token se guarda en `website/private/myshell_google_token.json`, fuera del directorio público. No lo publiques ni lo compartas.

La carpeta `website/private/` está protegida por `.htaccess`. Los secretos y tokens no forman parte del repositorio.

## Uso del panel

Abre:

`https://ventashlg.infinityfree.me/myshell/`

El acceso está limitado a una sesión de VentasHLG con rol `admin`.

El panel permite:
- Consultar las carpetas de clientes UUID dentro de `MyShell/clientes/`.
- Seleccionar un cliente y consultar su última comunicación.
- Cambiar el nombre descriptivo guardado en `name.txt`.
- Enviar un comando a `cmd.txt` solo cuando esté vacío.
- Consultar `output.txt` de forma periódica y añadir al textarea solo el texto nuevo.

El panel no necesita que el navegador se conecte directamente a Google Drive: las peticiones se realizan desde PHP en el servidor.

## Compatibilidad y alcance actual

Esta actualización prepara el panel PHP para acceder directamente a Google Drive. No modifica el repositorio TMP ni el programa Python. Por tanto, el cliente Python todavía debe implementar por su cuenta la estructura y el protocolo de archivos descritos arriba antes de que el panel pueda mostrar clientes o enviar comandos mediante Drive.

El archivo `api.php` existente corresponde al protocolo HTTP anterior y no es utilizado por el nuevo panel de Google Drive. Se conserva para no alterar ni romper el cliente anterior durante esta etapa.

## Notas

- El cliente OAuth Desktop y el cliente OAuth Web deben pertenecer al mismo proyecto Google Cloud. El cliente Python debe crear los archivos con la misma aplicación/proyecto y con permisos compatibles con `drive.file` para que la cuenta web pueda acceder a ellos.
- Si Google no devuelve un refresh token, vuelve a pulsar **Conectar Google Drive** para repetir el consentimiento.
- No se implementan bloqueos ni controles de concurrencia entre lecturas y escrituras; se mantiene el comportamiento sencillo solicitado.
