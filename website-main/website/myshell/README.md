# MyShell para VentasHLG

Módulo independiente de administración de clientes. No modifica el catálogo ni las cuentas.

## Instalación

1. Ejecuta `schema.sql` en la base de datos de VentasHLG.
2. Copia `../private/myshell_config.example.php` como `../private/myshell_config.php`.
3. Genera una clave aleatoria de al menos 32 caracteres y configúrala en `api_key`. Usa la misma clave en `conf.ini` del cliente Python.
4. Accede a `/myshell/` con una cuenta cuyo rol sea `admin`.

El archivo real `myshell_config.php` no debe subirse al repositorio. La carpeta `private` está protegida por el servidor web.

## API del cliente

Todas las peticiones usan HTTPS, POST JSON y el encabezado `X-MyShell-Key`.

- `register`: registra el identificador si aún no existe. El cliente solo envía `id_cliente`.
- `poll`: obtiene y consume una tarea pendiente.
- `output`: concatena la nueva salida al log existente.

El panel permite asignar nombres, seleccionar clientes, enviar tareas de diagnóstico permitidas, consultar el log automáticamente y limpiar el log individual o todos los logs.

## Tareas disponibles

La lista está limitada deliberadamente a `status`, `hostname`, `uptime` y `disk_usage`. No se admiten comandos arbitrarios del sistema.
