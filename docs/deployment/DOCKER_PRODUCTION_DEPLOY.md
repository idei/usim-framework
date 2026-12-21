# Despliegue en Producción con Docker + MariaDB 11.8 + Nginx (Debian 13)

Guía para desplegar **USIM Framework** en `https://usim.idei.unsj.edu.ar/` usando un stack Docker optimizado para producción (PHP 8.5 + Laravel Octane/RoadRunner + MariaDB 11.8 + Redis 7) detrás del Nginx del VPS.

## Arquitectura

- **Host VPS (Debian 13):**
  - **Nginx + Certbot (HTTPS)** escuchando en puertos `80`/`443` y haciendo reverse proxy hacia `http://127.0.0.1:8000`.
  - **Docker Engine + Docker Compose plugin**.
- **Stack Docker (`compose.prod.yaml`):**
  - `app`: PHP 8.5 + OPcache (CLI + JIT) + Laravel Octane (RoadRunner) expuesto solo en `127.0.0.1:${APP_PORT:-8000}` (compatible con `$PORT` dinámico en Cloud Run).
  - `worker`: Cola de trabajos (`php artisan queue:work`).
  - `scheduler`: Tareas programadas (`php artisan schedule:work`, incluye limpieza horaria `CleanTemporaryUploadsJob`).
  - `reverb` *(opcional, perfil `broadcasting`)*: Servidor WebSocket de Laravel Reverb expuesto en `127.0.0.1:${REVERB_HOST_PORT:-8080}` cuando `USIM_BROADCASTING_ENABLED=true`.
  - `mariadb`: MariaDB `11.8` (`utf8mb4_unicode_ci`) con volumen persistente `mariadb_data`.
  - `redis`: Redis `7-alpine` para caché de estado USIM, sesiones y colas.

---

## 1. Preparación inicial del VPS (una sola vez)

### 1.1 Instalar Docker Engine y Compose en Debian 13

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl gnupg

sudo install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/debian/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
sudo chmod a+r /etc/apt/keyrings/docker.gpg

echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/debian \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# Permitir que tu usuario SSH ejecute docker sin sudo (reabrir sesión SSH luego)
sudo usermod -aG docker "$USER"
```

*(Opcional para ahorrar RAM)*: Si el MariaDB/PHP-FPM anterior del VPS no lo usan otros sitios, puedes detenerlos:

```bash
sudo systemctl disable --now mariadb php8.4-fpm
```

### 1.2 Clonar el repositorio y configurar `.env`

```bash
sudo mkdir -p /var/www/usim-app
sudo chown "$USER:$USER" /var/www/usim-app
git clone https://github.com/idei/usim-framework.git /var/www/usim-app
cd /var/www/usim-app

cp .env.production.example .env
nano .env
```

Completa en `.env`:
- `COMPOSE_PROJECT_NAME`, `USIM_IMAGE`, `APP_PORT` y `REVERB_HOST_PORT` (únicos si conviven varias apps USIM en el mismo VPS)
- `APP_KEY` (puedes generarlo tras el primer build o con `echo "base64:$(openssl rand -base64 32)"`)
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`
- `ROOT_EMAIL`, `ROOT_PASSWORD`, `FRONT_STORE_KEY`
- Configuración SMTP (`MAIL_*`)
- Opcional para tiempo real multiusuario: `USIM_BROADCASTING_ENABLED=true`, `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` (`scripts/deploy_docker_remote.sh` levantará el contenedor `reverb` automáticamente, y el bloque `location /app/` del Nginx ya viene listo).

### 1.3 Configurar Nginx del VPS como reverse proxy

```bash
sudo cp /var/www/usim-app/docker/production/nginx/usim.idei.unsj.edu.ar.conf \
    /etc/nginx/sites-available/usim.idei.unsj.edu.ar

sudo ln -sf /etc/nginx/sites-available/usim.idei.unsj.edu.ar \
    /etc/nginx/sites-enabled/usim.idei.unsj.edu.ar

# Deshabilitar el sitio anterior si apuntaba al mismo server_name
# sudo rm -f /etc/nginx/sites-enabled/laravel

sudo nginx -t && sudo systemctl reload nginx
```

### 1.4 Primer despliegue (con seeders iniciales)

```bash
cd /var/www/usim-app
bash scripts/deploy_docker_remote.sh -d
```

---

## 2. Despliegues posteriores (1 comando desde tu PC vía SSH)

Con tu alias SSH configurado en `~/.ssh/config` (por ejemplo `Host usim-vps`):

```bash
# Push a main + deploy completo en el VPS
./scripts/deploy_docker_vps.sh --host usim-vps

# O definiendo la variable de entorno
export VPS_HOST=usim-vps
export VPS_APP_DIR=/var/www/usim-app
./scripts/deploy_docker_vps.sh
```

Opciones útiles (disponibles tanto en `scripts/deploy_docker_vps.sh` como en `scripts/deploy_docker_remote.sh`):
- `-d`: Ejecuta `DatabaseSeeder`.
- `-c NombreSeeder`: Ejecuta un seeder específico.
- `--reload-env`: Recrea `app`, `worker`, `scheduler` (y `reverb` si broadcasting está activo) para aplicar cambios del `.env` sin hacer push/pull ni reconstruir la imagen.
- `--sync-nginx`: Respalda el virtualhost actual en `~/usim-backups`, copia `docker/production/nginx/usim.idei.unsj.edu.ar.conf`, ejecuta `nginx -t` (revierte si falla) y recarga Nginx.
- `--fresh`: Borra los volúmenes Docker (MariaDB, Redis y `storage_app`), despliega desde cero y ejecuta seeders (pide confirmación salvo con `-y`).
- `-y` / `--yes`: Omite la confirmación interactiva (útil junto a `--fresh`).
- `--no-backup`: Omite el backup automático de MariaDB previo a las migraciones o `--fresh`.
- `--no-cache-clear`: Omite `php artisan cache:clear` al finalizar el deploy.
- `--no-cache`: Reconstruye la imagen Docker sin caché de capas.
- `--no-push`: Despliega sin hacer `git push` previo (solo `deploy_docker_vps.sh`).

En cada despliegue normal el script realiza automáticamente: backup comprimido de MariaDB en `~/usim-backups` (conservando los 10 más recientes), migraciones, `usim:discover --force`, `usim:sync`, recreación de contenedores (incluyendo `reverb` si `USIM_BROADCASTING_ENABLED=true`), verificación de `/up`, `redis-cli ping` (`PONG`) y puerto TCP de Reverb, y limpieza de snapshots UI en Redis (`php artisan cache:clear`). También detecta si el archivo Nginx del host difiere del del repositorio.

---

## 3. Despliegue opcional con GitHub Actions

El workflow [deploy-production.yml](file:///workspaces/usim-framework/.github/workflows/deploy-production.yml) ya está listo para ejecución manual (*Actions → Deploy Production → Run workflow*).

Configura estos **Repository Secrets** en GitHub:
- `VPS_HOST`: IP o dominio del VPS (`usim.idei.unsj.edu.ar`)
- `VPS_USER`: Usuario SSH con permisos de Docker
- `VPS_SSH_KEY`: Clave privada SSH dedicada para deploy
- `VPS_PORT`: Puerto SSH (opcional, por defecto `22`)
- `VPS_APP_DIR`: Ruta del repo en el VPS (opcional, por defecto `/var/www/usim-app`)

Si deseas que se despliegue automáticamente en cada `push` a `main`, descomenta el bloque `push:` en `.github/workflows/deploy-production.yml`.

---

## 4. Operación diaria y backups de MariaDB

```bash
# Ver estado de contenedores (incluido reverb cuando broadcasting está activo)
docker compose -f compose.prod.yaml --profile broadcasting ps

# Ver logs en tiempo real
docker compose -f compose.prod.yaml --profile broadcasting logs -f app worker reverb

# Verificar Redis manualmente
docker compose -f compose.prod.yaml exec redis redis-cli ping

# Backup manual de MariaDB (además del backup automático en ~/usim-backups en cada deploy)
docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  | gzip > "backup-usim-$(date +%F-%H%M).sql.gz"

# Restaurar un backup
gunzip -c backup-usim-YYYY-MM-DD-HHMM.sql.gz | \
  docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
```

---

## 5. Compatibilidad con Google Cloud Run

El mismo `Dockerfile` funciona sin cambios en Google Cloud Run:
- `docker/production/entrypoint.sh` expande `PORT` (Cloud Run inyecta `PORT=8080`), `OCTANE_WORKERS` y `OCTANE_MAX_REQUESTS`.
- Para usar Reverb en Cloud Run, despliega la **misma imagen** como segundo servicio con `--args=reverb --min-instances=1` (más Redis para `REVERB_SCALING_ENABLED=true` si escala) y configura `USIM_BROADCASTING_CLIENT_HOST`, `USIM_BROADCASTING_CLIENT_PORT=443` y `USIM_BROADCASTING_CLIENT_SCHEME=https` en el servicio web.
