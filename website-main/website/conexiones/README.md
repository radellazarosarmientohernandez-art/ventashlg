# Módulo de pruebas de conexiones

URL prevista: https://ventashlg.infinityfree.me/conexiones/

## Configuración inicial en InfinityFree

1. Sube/despliega los archivos del repositorio.
2. En el Administrador de archivos de InfinityFree, abre `/htdocs/private/`.
3. Copia `conexiones_db.example.php` como `conexiones_db.php`.
4. Edita `conexiones_db.php` y sustituye `COLOCA_AQUI_LA_CONTRASENA_MYSQL` por la contraseña real de la base de datos `if0_43764118_ventashlg`.
5. No subas el archivo real `conexiones_db.php` a GitHub.

El directorio `private` incluye reglas Apache para impedir el acceso HTTP directo. La página crea automáticamente la tabla `conexiones_prueba` al conectarse por primera vez.

## Privacidad y controles

- La página registra las conexiones de visitantes, pero no muestra los registros a visitantes anónimos.
- Solo una sesión con rol `admin` en VentasHLG puede ver los registros y resetearlos.
- El reseteo requiere POST y token CSRF.
- Se almacena `REMOTE_ADDR`; no se confía en cabeceras reenviadas que un visitante podría falsificar.
- El puerto corresponde a TCP/HTTP observado por el servidor, no al puerto UDP del NAT.
- La fecha se guarda en UTC.
