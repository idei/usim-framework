# Despliegue en Producción con Docker + MariaDB 11.8 + Nginx (Debian 13)

Guía para desplegar **USIM Framework** en `https://usim.idei.unsj.edu.ar/` usando un stack Docker optimizado para producción (PHP 8.5 + Laravel Octane/RoadRunner + MariaDB 11.8 + Redis 7) detrás del Nginx del VPS.

## Arquitectura

- **Host VPS (Debian 13):**
  - **Nginx + Certbot (HTTPS)** escuchando en puertos `80`/`443` y haciendo reverse proxy hacia `http://127.0.0.1:8000`.
  - **Docker Engine + Docker Compose plugin**.
- **Stack Docker (`compose.prod.yaml`):**
  - `app`: PHP 8.5 + OPcache (CLI + JIT) + Laravel Octane (RoadRunner) expuesto solo en `127.0.0.1:8000`.
  - `worker`: Cola de trabajos (`php artisan queue:work`).
  - `scheduler`: Tareas programadas (`php artisan schedule:work`, incluye limpieza horaria `CleanTemporaryUploadsJob`).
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
- `APP_KEY` (puedes generarlo tras el primer build o con `echo "base64:$(openssl rand -base64 32)"`)
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`
- `ROOT_EMAIL`, `ROOT_PASSWORD`, `FRONT_STORE_KEY`
- Configuración SMTP (`MAIL_*`)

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

Opciones útiles:
- `-d`: Ejecuta `DatabaseSeeder`.
- `-c NombreSeeder`: Ejecuta un seeder específico.
- `--no-cache`: Reconstruye la imagen Docker sin caché de capas.
- `--no-push`: Despliega sin hacer `git push` previo.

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
# Ver estado de contenedores
docker compose -f compose.prod.yaml ps

# Ver logs en tiempo real
docker compose -f compose.prod.yaml logs -f app worker

# Backup de MariaDB (comprimido)
docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  | gzip > "backup-usim-$(date +%F-%H%M).sql.gz"

# Restaurar un backup
gunzip -c backup-usim-YYYY-MM-DD-HHMM.sql.gz | \
  docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
```
