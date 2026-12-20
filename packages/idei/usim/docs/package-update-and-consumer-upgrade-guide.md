# Guia de modificacion y actualizacion de `idei/usim`

Esta guia explica:

1. Como subir una modificacion del paquete `idei/usim`.
2. Como actualizar la app actual (`usim-framework`).
3. Como actualizar cualquier otra app consumidora.

## 1. Flujo recomendado para modificar y publicar el paquete

### 1.1. Trabajar cambios en el monorepo

En este proyecto, el paquete vive en:

- `packages/idei/usim`

Haz tus cambios ahi y valida:

```bash
cd /workspaces/usim-framework
composer validate --strict --no-check-publish
find packages/idei/usim/src packages/idei/usim/config packages/idei/usim/routes -type f -name '*.php' -print0 | xargs -0 -n1 php -l
```

Opcional pero recomendado:

- Actualiza `packages/idei/usim/CHANGELOG.md`.
- Actualiza `packages/idei/usim/README.md` si cambias API, comandos o comportamiento.

### 1.2. Commit en monorepo

```bash
cd /workspaces/usim-framework
git add packages/idei/usim
git commit -m "feat(usim): descripcion corta del cambio"
```

### 1.3. Sincronizar al repo publico `idei/usim`

Genera rama de split con solo el paquete:

```bash
cd /workspaces/usim-framework
git subtree split --prefix=packages/idei/usim -b usim-public-release
```

Push al repo publico:

```bash
git push usim-public usim-public-release:main
```

### 1.4. Versionar con tag (SemVer)

Ejemplo de release patch:

```bash
cd /workspaces/usim-framework
git checkout usim-public-release
git tag v0.1.1
git push usim-public v0.1.1
```

Notas de version:

- `v0.1.x` para fixes compatibles.
- `v0.2.0` para nuevas features compatibles.
- `v1.0.0` para version estable.

### 1.5. Packagist y webhook

Con webhook configurado, Packagist detecta push/tag automaticamente.

Si necesitas forzar update manual:

```bash
curl -X POST \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer PACKAGIST_USERNAME:PACKAGIST_TOKEN" \
  "https://packagist.org/api/update-package" \
  -d '{"repository":"https://github.com/idei/usim.git"}'
```

## 2. Actualizar la app actual (`usim-framework`)

Esta app usa repositorio `path` en su `composer.json`:

```json
"repositories": [
  { "type": "path", "url": "packages/idei/usim" }
]
```

Eso significa que la app toma el paquete local del monorepo.

### 2.1. Refrescar dependencias localmente

Si cambiaste solo codigo del paquete y no cambiaste constraints:

```bash
cd /workspaces/usim-framework
composer update idei/usim
php artisan optimize:clear
php artisan package:discover --ansi
```

### 2.2. Si agregaste nuevas dependencias al paquete

Ejemplo: agregaste algo en `packages/idei/usim/composer.json`.

```bash
cd /workspaces/usim-framework
composer update idei/usim --with-all-dependencies
php artisan optimize:clear
php artisan package:discover --ansi
```

### 2.3. Verificar comandos registrados

```bash
php artisan list | grep "usim:"
```

Debes ver al menos:

- `usim:discover`
- `usim:install`

## 3. Actualizar cualquier otra app consumidora

## Escenario A: app externa via Packagist (recomendado)

### 3.1. Instalar por primera vez

```bash
composer require idei/usim:^0.1
```

### 3.2. Actualizar a la ultima patch/minor compatible

```bash
composer update idei/usim
```

### 3.3. Actualizar a una version especifica

```bash
composer require idei/usim:^0.2
# o
composer require idei/usim:0.1.3
```

### 3.4. Refrescar framework despues del update

```bash
php artisan optimize:clear
php artisan package:discover --ansi
```

## Escenario B: app externa apuntando directo a GitHub (sin Packagist)

Solo para pruebas o emergencia. En `composer.json` de la app:

```json
"repositories": [
  { "type": "vcs", "url": "https://github.com/idei/usim.git" }
]
```

Luego:

```bash
composer require idei/usim:^0.1
```

## 4. Checklist rapido de release

1. Cambios hechos en `packages/idei/usim`.
2. Validacion local (`composer validate`, `php -l`).
3. `CHANGELOG.md` actualizado.
4. Commit en monorepo.
5. `git subtree split` + push a `idei/usim`.
6. Tag nuevo (`vX.Y.Z`) + push tag.
7. Verificar en Packagist que aparezca la nueva version.
8. Validar `composer require idei/usim:^X.Y` en proyecto limpio.

## 4.1. Script automatizado (recomendado)

Puedes automatizar el flujo con:

```bash
scripts/release_usim_package -v v0.1.1 -p -f
```

Opciones utiles:

- `-v vX.Y.Z`: crea y sube tag.
- `-p`: dispara update en Packagist (requiere variables de entorno).
- `-f`: reemplaza la rama local de split si ya existe.

Variables para `-p`:

```bash
export PACKAGIST_USERNAME="tu_usuario"
export PACKAGIST_TOKEN="tu_token"
```

## 5. Comandos de verificacion utiles

Ver metadata en Packagist:

```bash
curl -s https://packagist.org/packages/idei/usim.json | head -c 1200
```

Ver si una version/tag ya fue indexada:

```bash
curl -s https://packagist.org/packages/idei/usim.json | grep -o '"v0.1.1"'
```

Probar instalacion real en entorno limpio:

```bash
tmpdir=$(mktemp -d)
cd "$tmpdir"
composer init -n --name=temp/check --require=php:^8.2 >/dev/null
composer require idei/usim:^0.1 -n
```

## 6. Errores frecuentes y solucion

- `Package "idei/usim" not found`:
  - El paquete aun no fue indexado o no existe el tag esperado.
  - Verifica webhook y fuerza update manual en Packagist.

- `No application encryption key has been specified` en tests:
  - Ejecuta `php artisan key:generate` en la app consumidora.

- Comandos `usim:*` no aparecen:
  - Ejecuta `php artisan package:discover --ansi`.
  - Limpia caches con `php artisan optimize:clear`.

- La app sigue usando una version vieja:
  - Revisa constraint en `composer.json`.
  - Corre `composer update idei/usim --with-all-dependencies`.

## 7. Guia de migracion de `v2.x` a `v3.0.0` (Vendor-First & Ports/Adapters)

En `v3.0.0`, todas las pantallas administrativas (`UsersManager`, `DevicesManager`, `AdminDevicePairingScreen`, `RolesManager`, `UnitsManager`, `LanguagesManager`, `TranslateManager`), sus servicios `MasterDetail`, el modelo `UsimDevice` y las migraciones SQL de USIM viven nativamente dentro de `vendor/idei/usim`:

1. **Actualizar paquete, assets e iconos**:
   ```bash
   composer require idei/usim:^3.0
   php artisan vendor:publish --tag=usim-assets --force
   php artisan vendor:publish --tag=usim-icons --force
   ```
   *(En instalaciones nuevas con `php artisan usim:install`, los 83 iconos SVG estandar y la configuracion `usim.icons` en `config/usim.php` se publican automaticamente; usa `--skip-icons` para omitirlos o `--force` para refrescarlos sin afectar tus iconos propios en `public/images/icons/`.)*
2. **Retrocompatibilidad inmediata**:
   - Las migraciones del paquete verifican `Schema::hasTable()` y `Schema::hasColumn()` de forma idempotente, por lo que una base ya migrada no sufre conflictos.
   - Si tu app tenia copias sin modificar en `app/UI/Screens/Admin/*`, `app/Models/Device.php` o las migraciones publicadas de USIM en `database/migrations/`, puedes eliminarlas de forma segura para pasar al modo *Zero-Copy* y actualizar los imports de `App\UI\Screens\Admin\*` a `Idei\Usim\Screens\Admin\*` en `config/usim.php` y menus propios. Si en cambio personalizaste alguna pantalla en `App\UI\Screens\Admin\*`, puedes conservarla: `ScreenRootRegistry` seguira dandole prioridad automaticamente.
3. **Simplificar `app/Models/User.php` (opcional pero recomendado)**:
   - Reemplaza los metodos copiados por `use Idei\Usim\Models\Concerns\InteractsWithUsim;` y ejecuta:
     ```bash
     php artisan optimize:clear
     php artisan usim:discover
     ```

## 8. Guia de migracion de `v3.9.x` a `v4.0.0` (Verificacion OTP Inline, Invitaciones y Auth Declarativo)

`v4.0.0` reemplaza la verificacion de email por enlace (`MustVerifyEmail`) por verificacion inline con codigos OTP sobre eventos USIM, incorpora altas administrativas mediante codigos de invitacion de un solo uso y migra las pantallas `Auth/*` a layouts declarativos (`.layout.yaml`).

1. **Actualizar paquete, assets y migraciones**:
   ```bash
   composer require idei/usim:^4.0
   php artisan vendor:publish --tag=usim-assets --force
   php artisan migrate
   php artisan usim:discover
   ```
   *(La nueva migracion `usim_user_invitations` se carga automaticamente desde `vendor/idei/usim/database/migrations/users/` cuando el driver de usuarios es `eloquent`; en drivers `file`/`memory` no requiere SQL.)*
2. **Limpiar referencias al flujo legacy por enlace (`MustVerifyEmail`)**:
   - Quita `implements MustVerifyEmail` de `app/Models/User.php` si no lo usas para logica propia.
   - Elimina `app/UI/Screens/Auth/EmailVerified.php`, las rutas `GET /api/email/verify/{id}/{hash}` y `POST /api/email/resend` de `routes/api.php`, y los metodos `verifyEmail()` / `resendVerificationEmail()` de `app/Http/Controllers/Api/AuthController.php`.
   - Reemplaza el parametro `sendVerificationEmail` por `emailVerified` en llamadas personalizadas a `RegisterData` / `RegisterService`.
   - Si tu app tenia copias sin modificar de `resources/views/emails/{verify-email,reset-password}.blade.php` o `lang/{es,en}/screens/admin/users_manager.php`, puedes eliminarlas: USIM sirve ahora las vistas `usim::emails.*` y traducciones de `UsersManager` directamente en modo **Vendor-First**.
3. **Configuracion opcional en `config/usim.php`**:
   - Agrega los bloques `email_verification` (`code_length`, `expires_minutes`, `resend_cooldown_seconds`, `max_attempts`, `verified_ttl_minutes`) e `invitations` (`expires_hours`) si deseas sobreescribir los valores por defecto del paquete.
4. **Pantallas Auth personalizadas**:
   - Si personalizaste `Login`, `Register`, `Profile`, `ForgotPassword` o `ResetPassword`, adopta `->verify(true)` en el `Input` de email, `->requiresVerification(true)` en el boton de envio y `$this->consumeVerifiedEmail($input, $email)` en el handler de backend (ver `packages/idei/usim/stubs/screens/Auth/`).
