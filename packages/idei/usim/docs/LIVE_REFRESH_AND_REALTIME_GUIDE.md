# 🔄 Live Refresh & Real-Time Updates (`v3.8.0+`)

USIM implementa un modelo progresivo de **5 niveles** para mantener actualizada la información renderizada sin romper la arquitectura **Server-Driven UI** ni obligar a instalar brokers WebSocket cuando no hacen falta.

---

## 1. Los 5 Niveles de Reactividad en USIM

| Nivel | Mecanismo | Infraestructura extra | Cuándo usarlo |
|---|---|---|---|
| **1. Ciclo de vida y navegación** | Re-sincronización al cargar caché (`postLoadUI`), volver del detalle (`onBackToList`) y cambiar de unidad (`onUnitChanged`). | Ninguna | Pantallas CRUD y vistas navegables (evita datos obsoletos de sesión). |
| **2. Refresco manual** | Botón `btn_refresh` (ícono `refresh`) ➔ `action: refresh` (`onRefresh`). | Ninguna | Usuario solicita recarga explícita bajo demanda. |
| **3. Misma pestaña (Cross-Screen)** | `UsimEvent('topic_changed')` filtrado en `UsimEventDispatcher` + `Screen::onTopicChanged()`. | Ninguna | Dos pantallas/slots abiertos simultáneamente donde una muta un dato que la otra muestra. |
| **4. Pestañas hermanas, foco y polling** | `on_focus` + `BroadcastChannel('usim:topics')` (`broadcast_topics`) + `Timer` adaptativo/pasivo. | Ninguna | Múltiples pestañas del mismo navegador, regreso al foco o tableros/kioskos con `--poll=N`. |
| **5. Tiempo real multiusuario** | Patrón **Signal-then-Sync** con `UsimTopicChanged` (`ShouldBroadcastNow`) + Laravel Reverb + Echo. | Laravel Reverb (o Pusher) | Salas de chat, tableros colaborativos y notificaciones instantáneas entre distintos usuarios/dispositivos. |

---

## 2. Pantallas CRUD (`php artisan usim:crud`)

A partir de **USIM v3.8.0**, **todo CRUD generado con `usim:crud` ya incluye sincronización en vivo por defecto**, sin flags adicionales:

- **Eliminación de caché obsoleta:** `InteractsWithMasterDetail` refresca la colección maestra al restaurar una pantalla cacheada (`postLoadUI`), al volver a la lista (`onBackToList`) y al cambiar de unidad operativa (`onUnitChanged`).
- **Botón manual + `refresh:` declarativo:** el `.layout.yaml` incluye `btn_refresh` y un bloque raíz `refresh:` con `interval: 0` (modo pasivo sin polling HTTP), `on_focus: true`, el tópico propio de la entidad (`crud.<entidad>`) y los tópicos de sus relaciones `#[BelongsTo]` (`relatedCrudTopics()`).
- **Sincronización automática entre pantallas CRUD:** al crear, actualizar o borrar un registro (`persistDetailDto` / `onConfirmDelete`), `notifyCrudMutation()` emite el tópico correspondiente. Si el usuario tiene abierta otra vista/slot con ese recurso o con una pestaña hermana del mismo navegador, la vista se actualiza sola.
- **Protección de formularios sucios (*Dirty-Form Protection*):** si llega un refresco automático (`source` distinto de `'manual'`) mientras el usuario está en modo `editing`, USIM **no sobreescribe** los campos editados y muestra un toast de advertencia (`warning`). En modo `viewing` o `empty` (y siempre en refresco manual), rehidrata los datos normalmente.

### Flags opcionales en `usim:crud`

```bash
# CRUD estándar (ya trae botón refresh, on_focus y sincronización automática por tópico)
php artisan usim:crud --model=Product --discover

# Añadir polling cada 15 segundos (útil si procesos externos u otros usuarios modifican la BD)
php artisan usim:crud --model=Product --poll=15 --discover

# Suscribirse también a tópicos de dominio adicionales
php artisan usim:crud --model=Order --topics=inventory,pricing --discover

# Omitir el botón manual de Refresh en la cabecera
php artisan usim:crud --model=Product --no-refresh-button --discover
```

### Hooks post-mutación disponibles en `InteractsWithMasterDetail`

Puedes sobrescribir estos hooks protegidos en tu Screen CRUD cuando necesites disparar efectos o tópicos propios adicionales tras guardar o borrar:

```php
protected function afterDetailCreated(object $dto): void
{
    $this->notifyTopicChanged('inventory.stock');
}

protected function afterDetailUpdated(object $dto): void {}

protected function afterDetailDeleted(int|string $id): void {}
```

---

## 3. Pantallas Personalizadas (`php artisan usim:screen`)

`usim:screen` incorpora cuatro flags composables para dotar de refresco a cualquier pantalla declarativa:

```bash
# Botón de Refresh + métodos updateUI(), onRefresh() y syncViewData()
php artisan usim:screen Sales/Dashboard --refresh --i18n

# Polling adaptativo cada 10 segundos (en el .layout.yaml genera interval: 10000 ms; implica --refresh)
php artisan usim:screen Sales/LiveBoard --poll=10 --i18n

# Revalidar datos al volver el foco a la pestaña (implica --refresh)
php artisan usim:screen Sales/Summary --on-focus

# Reaccionar automáticamente a cambios en tópicos (implica --refresh)
php artisan usim:screen Sales/Overview --topics=crud.product,crud.order

# Combinación completa
php artisan usim:screen Sales/Monitor --poll=30 --on-focus --topics=crud.order

# Preset kiosk: habilita automáticamente polling cada 15s (interval: 15000) y onRefresh()
php artisan usim:screen Reception/TurnDisplay --type=kiosk
```

### Version Gating con `Screen::hasDataChanged()`

Para evitar reconstruir componentes o enviar deltas repetidos durante polling frecuente o `on_focus`, calcula un fingerprint liviano en `syncViewData(bool $force = false)`:

```php
protected function syncViewData(bool $force = false): void
{
    $fingerprint = md5((string) Order::max('updated_at') . ':' . Order::count());
    $changed = $this->hasDataChanged($fingerprint);

    if (! $force && ! $changed) {
        return; // Sin cambios reales: respuesta mínima (0 deltas)
    }

    $this->lbl_total->text((string) Order::count());
}
```

- Evalúa siempre `$this->hasDataChanged($fingerprint)` **antes** de comprobar `! $force` para que los renders forzados (`init`, `manual`, post-mutación) también guarden el último fingerprint y eviten un re-render redundante en el siguiente refresco automático.
- `$state_data_fingerprint` se persiste automáticamente en la sesión de la Screen aunque esté declarado en la clase base `Screen`.
- Usa `$this->resetDataFingerprint()` si deseas forzar una rehidratación completa en el próximo ciclo.

---

## 4. Bloque Declarativo `refresh:` en `.layout.yaml`

Cualquier pantalla declarativa puede definir el bloque raíz `refresh:` (procesado por `LayoutDefinitionParser::extractRefreshConfig()` y `RefreshConfigApplier`):

```yaml
refresh:
  name: tmr_auto_refresh   # Nombre de propiedad Timer (opcional; default: tmr_auto_refresh)
  action: refresh          # Acción backend al dispararse (default: refresh -> onRefresh)
  interval: 15000          # Milisegundos entre ticks; 0 = modo pasivo (sin polling periódico)
  repeat: true             # Por defecto true si interval > 0, false si interval = 0
  pause_when_hidden: true  # Pausa el polling mientras document.hidden === true (default: true)
  on_focus: true           # true (cooldown por defecto 5000ms) o int en ms >= 100
  topics:                  # Lista o string CSV de tópicos suscritos
    - crud.product
    - crud.order
  enabled: true            # Habilitado al iniciar (default: true)
  immediate: false         # Si ejecuta un tick inicial inmediato (default: false)
  parameters:              # Parámetros extra enviados en cada disparo del Timer
    scope: active
```

*(Nota: si usas `protected Timer $tmr_auto_refresh;` en tu Screen PHP, asegúrate de declarar la propiedad con ese mismo nombre para que `ContainerLayoutLoader` la inyecte automáticamente).*

### Comportamiento blindado de `Timer` (PHP + JS)

- **Sin solapamiento ni pérdida de ráfagas:** el runtime JS (`components/timer/index.js`) usa `setTimeout` encadenado con lock `inFlight`; si llegan señales `push` o `focus` mientras hay una petición en curso, se consolidan (*coalescing*) y se dispara un único refresco final al completarse la petición.
- **Pausa inteligente:** con `pause_when_hidden: true` (default) detiene el polling al ocultar la pestaña y revalida con un jitter breve al volver a estar visible.
- **Resiliencia ante red caída:** aplica backoff exponencial ante errores consecutivos (hasta 60s) y se recupera automáticamente al evento `window.online`.
- **Modo pasivo (`interval: 0` o `null`):** no programa ticks periódicos; actúa exclusivamente ante `on_focus` o mensajes push de `topics`.

---

## 5. API PHP de Tópicos en `Screen`

Desde cualquier subclase de `Screen`:

- **Emitir una mutación:**
  ```php
  $this->notifyTopicChanged('chat.room.1', ['version' => (string) now()->timestamp]);
  ```
  Esto ejecuta en el mismo paso:
  1. Un `UsimEvent('topic_changed')` filtrado en backend para actualizar otras pantallas abiertas en la **misma pestaña** (saltándose la pantalla emisora).
  2. El agregado del tópico en `broadcast_topics` para notificar a **pestañas hermanas** vía `BroadcastChannel('usim:topics')`.
  3. El disparo de `broadcast(new UsimTopicChanged(...))->toOthers()` si `config('usim.broadcasting.enabled') === true` (envuelto en `try/catch` con `Log::warning()` para degradar suavemente a foco/polling si Reverb no está disponible, sin fallar la mutación HTTP).

- **Suscribirse desde PHP** (alternativa o complemento al YAML `refresh.topics`):
  ```php
  /** @return list<string> */
  protected function subscribedTopics(): array
  {
      return ['chat.room.1', 'crud.product'];
  }

  public function onRefresh(array $params = []): void
  {
      $this->syncViewData(force: ($params['source'] ?? null) === 'manual');
  }
  ```

---

## 6. Broadcasting en Tiempo Real Multiusuario (Vendor-First con Laravel Reverb + Echo)

Para propagar actualizaciones instantáneas entre **usuarios y navegadores distintos** usando el patrón **Signal-then-Sync**:

1. **¿Cómo funciona Signal-then-Sync?**
   El evento WebSocket `UsimTopicChanged` (`ShouldBroadcastNow`) viaja por canal privado (`usim.topics.{topic}`, evento `.usim.topic.changed`) enviando **únicamente** `{ topic, version }` (sin payloads sensibles ni árboles UI). El cliente envía el header `X-Socket-ID` en cada `POST /api/ui-event` para que `toOthers()` excluya a la pestaña emisora, y `window.USIM_PUSH` deduplica señales repetidas entre `BroadcastChannel` y el transporte remoto. Al recibir la señal, el transporte remoto (`usim-echo.js` por defecto, o un transporte personalizado registrado con `window.USIM_PUSH.setRemoteTransport()`) la entrega a `window.USIM_PUSH`, y cada pantalla suscrita solicita su propio refresco autenticado al backend vía `POST /api/ui-event`.
2. **Arquitectura 100% Vendor-First:**
   - `UsimServiceProvider` registra automáticamente `/broadcasting/auth` (si tu app no lo definió aún y `usim.broadcasting.register_routes` es `true`) y autoriza el canal por defecto para los guards `web` y `device` vía `UsimTopicChanged::registerDefaultChannel()`.
   - **No necesitas crear** `routes/channels.php`, `config/broadcasting.php` ni `config/reverb.php` salvo que desees reglas de autorización personalizadas (si defines el canal en `routes/channels.php`, tu definición tiene prioridad automática).
   - `app.blade.php` expone `window.USIM_BROADCAST_CONFIG` (resuelto por `UsimBroadcastClientConfig::resolve()`, sin incluir secretos) y carga `vendor/pusher.min.js`, `vendor/echo.iife.js` y `usim-echo.js` **solo cuando `USIM_BROADCASTING_ENABLED=true` y existe clave pública**.

### Activar Reverb en tu proyecto

1. Instala `laravel/reverb` si tu proyecto base aún no lo incluye (`composer require laravel/reverb`).
2. Configura tu `.env`:
   ```env
   BROADCAST_CONNECTION=reverb
   USIM_BROADCASTING_ENABLED=true
   USIM_BROADCASTING_CHANNEL_PREFIX=usim.topics
   USIM_BROADCASTING_CHANNEL_TYPE=private

   REVERB_APP_ID=mi-app
   REVERB_APP_KEY=mi-clave-publica
   REVERB_APP_SECRET=mi-secreto-privado
   REVERB_HOST=127.0.0.1        # En Docker Compose: reverb
   REVERB_PORT=8080
   REVERB_SCHEME=http
   ```
3. Inicia Reverb junto a tu aplicación:
   - **Desarrollo local:** `./usim.sh` (Linux/macOS/WSL) o `.\usim.ps1` (Windows) inician y detienen `php artisan reverb:start` automáticamente cuando `USIM_BROADCASTING_ENABLED=true` y `BROADCAST_CONNECTION=reverb`; también puedes ejecutarlo manualmente con `php artisan reverb:start`.
   - **VPS Docker (`compose.prod.yaml`):** con `USIM_BROADCASTING_ENABLED=true`, el script de deploy levanta automáticamente el perfil `broadcasting` (`reverb` en `127.0.0.1:${REVERB_HOST_PORT:-8080}`) y Nginx reenvía `location /app/` por WebSocket.
   - **Google Cloud Run:** despliega la misma imagen en un segundo servicio con `--args=reverb --min-instances=1` y apunta `USIM_BROADCASTING_CLIENT_HOST`, `USIM_BROADCASTING_CLIENT_PORT=443` y `USIM_BROADCASTING_CLIENT_SCHEME=https` en el servicio web.

### Ejemplo mínimo de Chat en Tiempo Real

```php
final class RoomChat extends Screen
{
    protected Timer $tmr_auto_refresh;
    protected Container $cnt_messages;
    protected Textarea $txt_message;

    /** @return list<string> */
    protected function subscribedTopics(): array
    {
        return ['chat.lobby'];
    }

    public function onSendMessage(): void
    {
        // Guardar mensaje en BD / repositorio...
        $this->txt_message->value('');
        $this->notifyTopicChanged('chat.lobby');
        $this->syncViewData(force: true);
    }

    public function onRefresh(array $params = []): void
    {
        $this->syncViewData(force: ($params['source'] ?? null) === 'manual');
    }
}
```

---

## 6. Monitoreo de Jobs Asíncronos (`v3.9.0+`)

Cuando además de refrescar vistas necesites **despachar y monitorear trabajos en segundo plano** (`ShouldQueue`, tareas de IA de Laravel 13, renderizado de video o cálculos intensivos) con progreso inline por fila/tarjeta/turno (`job_subject`, `InteractsWithTrackedJobs`), polling adaptativo (`2000ms` activo / `0` en reposo) y notificación por email opt-in, usa `php artisan usim:jobs` o la flag `--jobs`.

Consulta la guía completa en **[ASYNC_JOBS_MONITORING_GUIDE.md](ASYNC_JOBS_MONITORING_GUIDE.md)** y la referencia para IA en **[ASYNC_JOBS_MONITORING_AI_REFERENCE.md](ASYNC_JOBS_MONITORING_AI_REFERENCE.md)**.
