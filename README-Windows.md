# USIM en Windows

Guía para configurar y ejecutar proyectos basados en USIM utilizando Windows, PHP, Laravel Octane y RoadRunner.

## 1. Introducción

USIM permite desarrollar aplicaciones Laravel utilizando Laravel Octane y RoadRunner como servidor de aplicaciones.

En Windows es posible utilizar esta arquitectura sin necesidad de instalar Linux ni utilizar WSL.

El proyecto incluye el script `usim.ps1`, que automatiza las tareas necesarias para preparar e iniciar el entorno de desarrollo.

Sus funcionalidades son equivalentes a las del lanzador `usim.sh` utilizado en Linux y macOS.

## 2. Requisitos

Antes de comenzar, verificar que estén instalados los siguientes componentes:

| Componente | Requisito |
|---|---|
| Windows | Windows 10 o Windows 11 |
| PowerShell | 5.1 o superior |
| PHP | 8.4 o superior |
| Composer | Versión compatible con el proyecto |
| Laravel | 13.x |
| Laravel Octane | 2.x |
| RoadRunner | Versión compatible con Octane |
| Git | Recomendado |
| MySQL | Opcional |
| SQLite | Alternativa para desarrollo |

### Verificar las instalaciones

Desde PowerShell:

```powershell
php --version
composer --version
git --version
```

Verificar también que PHP tenga habilitadas las extensiones requeridas por Laravel y por el motor de base de datos utilizado.

Para MySQL:

```powershell
php -m | Select-String PDO
php -m | Select-String pdo_mysql
```

Para SQLite:

```powershell
php -m | Select-String pdo_sqlite
```

## 3. Instalación del proyecto

Clonar el repositorio:

```powershell
git clone https://github.com/idei/usim-project.git
```

Ingresar al directorio:

```powershell
cd usim-project
```

Instalar dependencias:

```powershell
composer install
```

Crear el archivo de configuración:

```powershell
Copy-Item .env.example .env
```

Generar la clave de aplicación:

```powershell
php artisan key:generate
```

Configurar las variables necesarias en `.env`.

Por ejemplo, para utilizar SQLite:

```dotenv
APP_NAME=USIM
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite
```

Crear el archivo de base de datos si no existe:

```powershell
New-Item -ItemType File -Force database/database.sqlite
```

La configuración de MySQL puede utilizarse alternativamente:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=usim
DB_USERNAME=root
DB_PASSWORD=
```

## 4. Instalación de RoadRunner

RoadRunner es el servidor HTTP que utiliza Laravel Octane para ejecutar la aplicación mediante workers persistentes.

Es importante distinguir entre:

- Los paquetes PHP instalados mediante Composer.
- El ejecutable de RoadRunner, que es el servidor propiamente dicho.

Instalar las dependencias PHP correspondientes al proyecto:

```powershell
composer install
```

Si el proyecto utiliza el instalador de RoadRunner:

```powershell
.\vendor\bin\rr.bat get-binary
```

La disponibilidad y sintaxis de este comando dependen de la versión del paquete CLI instalado.

También es posible instalar RoadRunner mediante un gestor de paquetes de Windows, como Chocolatey, si la versión correspondiente está disponible:

```powershell
choco install roadrunner
```

Verificar la instalación:

```powershell
rr --version
```

Si el ejecutable no está en el PATH, verificar su ubicación y configurar Octane para que pueda encontrarlo.

**Importante:** la instalación del comando `rr` no garantiza por sí sola que Octane pueda localizar el binario del servidor. Es necesario comprobar que el ejecutable sea accesible desde el proyecto y que corresponda a la arquitectura de Windows.

## 5. Configuración de Laravel Octane

Instalar Octane si todavía no forma parte de las dependencias:

```powershell
composer require laravel/octane
```

Configurar RoadRunner como servidor de Octane:

```powershell
php artisan octane:install --server=roadrunner
```

Revisar el archivo `config/octane.php` y comprobar que la configuración corresponda a la versión instalada.

El servidor debe poder iniciarse mediante:

```powershell
php artisan octane:start --server=roadrunner
```

La configuración de Octane y RoadRunner debe mantenerse compatible con la versión de Laravel utilizada por el proyecto.

## 6. Política de ejecución de PowerShell

Windows puede impedir la ejecución de scripts `.ps1` por motivos de seguridad.

Para habilitar la ejecución de scripts locales para el usuario actual:

```powershell
Set-ExecutionPolicy -Scope CurrentUser RemoteSigned
```

Confirmar la operación cuando PowerShell lo solicite.

No es necesario modificar la política de ejecución para toda la máquina.

## 7. Ejecución del entorno de desarrollo

El proyecto incluye el script:

```text
usim.ps1
```

Este archivo debe encontrarse en la raíz del proyecto, junto a `artisan`.

Para iniciar el entorno:

```powershell
.\usim.ps1
```

El script realiza las siguientes operaciones:

1. Verifica los archivos y dependencias necesarios.
2. Comprueba que Laravel pueda inicializarse.
3. Busca un puerto disponible a partir del 8000.
4. Actualiza `APP_URL` en `.env`.
5. Limpia las cachés de Laravel.
6. Ejecuta el descubrimiento de pantallas y componentes de USIM.
7. Inicia el worker de Laravel Queue.
8. Inicia Laravel Octane utilizando RoadRunner.
9. Abre el navegador con la dirección correspondiente.

La aplicación estará disponible, por ejemplo, en:

```text
http://127.0.0.1:8000
```

Si el puerto 8000 está ocupado, el script buscará otro puerto disponible entre 8001 y 8999.

## 8. Reinicialización de la base de datos

Para borrar y reconstruir la base de datos:

```powershell
.\usim.ps1 -Reset
```

El script solicitará escribir:

```text
YES
```

antes de continuar.

El proceso contempla:

1. Eliminar la base de datos configurada.
2. Ejecutar las migraciones.
3. Ejecutar `usim:install`.
4. Ejecutar los seeders.

### Advertencia

Esta operación es destructiva.

Todos los datos de la base configurada serán eliminados.

Para MySQL, el usuario configurado debe tener permisos para eliminar y crear bases de datos.

Para SQLite, el archivo configurado en `DB_DATABASE` será eliminado.

Antes de distribuir el script, verificar que el orden de ejecución de `migrate` y `usim:install` sea correcto para la versión del instalador USIM utilizada.

## 9. Laravel Queue

El lanzador inicia un worker de Laravel Queue en segundo plano:

```powershell
php artisan queue:work `
    --queue=default,emails `
    --tries=3 `
    --timeout=90 `
    --sleep=3
```

La salida del worker se almacena en:

```text
storage/logs/queue-worker.log
```

Los errores se almacenan en:

```text
storage/logs/queue-worker-error.log
```

### Consideraciones sobre los trabajos

El valor de `--timeout` debe ser menor que `retry_after` en `config/queue.php`.

Por ejemplo:

```php
'retry_after' => 120,
```

Con esta configuración, un trabajo que supere los 90 segundos de ejecución tendrá un margen antes de poder volver a ser procesado.

## 10. Detención del entorno

Octane se ejecuta en primer plano.

Para detener el servidor:

```text
Ctrl + C
```

El script intenta detener también el worker de Laravel Queue.

En Windows, la terminación de procesos no utiliza exactamente el mismo mecanismo de señales que Linux. Por ese motivo, el script espera un breve período y puede finalizar forzosamente el proceso si no se detiene.

No se recomienda cerrar PowerShell mediante el botón de cierre de la ventana mientras se ejecutan trabajos importantes.

## 11. Diferencias entre Windows y Linux

Los scripts `usim.sh` y `usim.ps1` comparten la misma finalidad, pero utilizan mecanismos específicos de cada sistema operativo.

| Característica | Linux / macOS | Windows |
|---|---|---|
| Lanzador | Bash | PowerShell |
| Archivo | `usim.sh` | `usim.ps1` |
| Detección de puertos | `ss` | TcpListener |
| Gestión de procesos | kill / wait | Start-Process / Stop-Process |
| Variables de entorno | Variables de shell | Variables de entorno PowerShell |
| Ejecución de PHP | php | php.exe |
| Servidor HTTP | RoadRunner | RoadRunner |

La aplicación Laravel, sus controladores, servicios, componentes y lógica de negocio no deberían necesitar modificaciones por utilizar uno u otro sistema operativo.

## 12. Solución de problemas

### RoadRunner no encontrado

Verificar:

```powershell
rr --version
```

Si el comando no existe, revisar la instalación del binario y el PATH.

### PHP no encontrado

Verificar:

```powershell
Get-Command php
```

Si no aparece el ejecutable, agregar el directorio de PHP a la variable PATH de Windows.

### No se puede ejecutar usim.ps1

Ejecutar:

```powershell
Set-ExecutionPolicy -Scope CurrentUser RemoteSigned
```

### El worker no inicia

Revisar:

```text
storage/logs/queue-worker.log
storage/logs/queue-worker-error.log
```

También verificar la configuración de conexión de colas en `.env`.

### Error de conexión con MySQL

Comprobar:

- Que el servicio MySQL esté iniciado.
- Que `DB_HOST` y `DB_PORT` sean correctos.
- Que el usuario tenga permisos suficientes.
- Que PHP tenga habilitada la extensión `pdo_mysql`.

### Error al iniciar Octane

Ejecutar manualmente:

```powershell
php artisan octane:start --server=roadrunner --host=127.0.0.1 --port=8000
```

Esto permite observar directamente los mensajes de error de Octane y RoadRunner.

Verificar también la configuración de `config/octane.php` y la disponibilidad del binario de RoadRunner.

## 13. Recomendaciones para el desarrollo

Se recomienda:

- Utilizar PowerShell 7 cuando esté disponible, aunque el lanzador contempla PowerShell 5.1.
- Mantener PHP y Composer actualizados dentro de las versiones compatibles con el proyecto.
- No modificar manualmente los archivos generados por USIM sin conocer su función.
- Mantener los archivos `.env` fuera del repositorio.
- Utilizar Git para controlar las modificaciones del proyecto.
- No ejecutar el lanzador de desarrollo como mecanismo de despliegue de producción.

## 14. Producción

Este procedimiento está destinado exclusivamente al desarrollo local.

Para producción se recomienda una arquitectura diferente:

```text
Internet
   |
   v
Nginx
   |
   | HTTPS / Reverse Proxy
   v
RoadRunner + Laravel Octane
   |
   v
Aplicación Laravel

Laravel Queue
   |
   v
Worker independiente

systemd
   |
   +-- RoadRunner / Octane
   +-- Laravel Queue
```

En producción:

- Nginx debe gestionar las conexiones públicas y HTTPS.
- RoadRunner debe escuchar en una interfaz local.
- Octane debe ejecutarse como servicio administrado.
- Laravel Queue debe ejecutarse como proceso independiente.
- Los procesos deben reiniciarse automáticamente ante fallos.
- Las credenciales y configuraciones deben gestionarse de forma segura.

---

**USIM – Instituto de Informática (IdeI)**

Universidad Nacional de San Juan

Documentación de desarrollo para Windows.
