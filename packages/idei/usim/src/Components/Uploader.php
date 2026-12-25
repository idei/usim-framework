<?php

namespace Idei\Usim\Components;

use Idei\Usim\Enums\AspectRatio;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Support\ImageSourceResolver;
use Idei\Usim\Upload\UploadService;

/**
 * Uploader Component Builder
 *
 * Maneja upload de archivos con:
 * - Upload inmediato a storage temporal
 * - Preview según tipo de archivo (imagen, audio, video, documentos)
 * - Los archivos temporales se procesan en el Service via actions
 */
class Uploader extends UIComponent
{
    private ?string $storagePath = null;

    /**
     * Constructor
     */
    public function __construct(?string $name = null)
    {
        parent::__construct($name);
    }

    /**
     * Configuración por defecto
     */
    protected function getDefaultConfig(): array
    {
        $confirmLabel = t('usim.component.uploader.confirm');
        $cancelLabel = t('usim.component.uploader.cancel');

        return [
            'label' => t('usim.component.uploader.label'),
            'confirm_label' => ($confirmLabel !== '' && $confirmLabel !== 'usim.component.uploader.confirm') ? $confirmLabel : 'Confirm',
            'cancel_label' => ($cancelLabel !== '' && $cancelLabel !== 'usim.component.uploader.cancel') ? $cancelLabel : 'Cancel',
            'allowed_types' => ['*'], // ['image/*', 'application/pdf', etc.]
            'max_size' => 10, // MB
            'max_files' => 5,
            'multiple' => true,
            'accept' => '*/*', // HTML accept attribute
            'action' => null, // Action name para procesar en Service
            'remove_action' => null, // Action name al quitar existing_file
            'aspect_ratio' => null, // '1:1', '16:9', '9:16', '4:3', etc.
            'size_level' => 2, // 1-4 (1=128px, 2=192px, 3=256px, 4=320px base)
            'minimized' => false, // Mostrar como botón compacto con miniatura que abre overlay JS
            'existing_file' => null, // URL o filename de archivo existente para mostrar en preview
            'reset_version' => 0, // Monotonic counter to force client-side uploader clear via diff
        ];
    }

    /**
     * Configure relative storage directory used to resolve `existingFile()` filenames.
     */
    public function storage(string $directory): self
    {
        $normalized = ImageSourceResolver::normalizeStorageDirectory($directory);
        $this->storagePath = $normalized;
        $this->config['_storage_path'] = $normalized;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function deserialize(int $id, array $data): self
    {
        /** @var self $component */
        $component = parent::deserialize($id, $data);

        $storagePath = $data['_storage_path'] ?? null;
        if (is_string($storagePath) && $storagePath !== '') {
            $component->storagePath = $storagePath;
            $component->config['_storage_path'] = $storagePath;
        }

        return $component;
    }

    /**
     * Establecer etiqueta
     */
    public function label(string $label): self
    {
        return $this->setConfig('label', $label);
    }

    /**
     * Tipos de archivo permitidos
     *
     * @param  list<string>  $types  Ej: ['image/*', 'application/pdf', 'video/mp4']
     */
    public function allowedTypes(array $types): self
    {
        $this->setConfig('allowed_types', $types);
        $this->setConfig('accept', implode(',', $types));

        return $this;
    }

    /**
     * Tamaño máximo por archivo en MB
     */
    public function maxSize(int $mb): self
    {
        return $this->setConfig('max_size', $mb);
    }

    /**
     * Cantidad máxima de archivos
     */
    public function maxFiles(int $count): self
    {
        return $this->setConfig('max_files', $count);
    }

    /**
     * Permitir upload múltiple
     */
    public function multiple(bool $multiple = true): self
    {
        return $this->setConfig('multiple', $multiple);
    }

    /**
     * Establecer action para procesar uploads
     * El Service debe implementar el método on{Action}(array $params)
     *
     * @param  string  $action  Nombre de la acción (ej: 'process_uploads')
     */
    public function action(string $action): self
    {
        return $this->setConfig('action', $action);
    }

    /**
     * Set the USIM action dispatched when the user clicks remove (`×`) on an existing file preview.
     */
    public function removeAction(?string $action): self
    {
        $normalized = ($action !== null && trim($action) !== '') ? trim($action) : null;

        return $this->setConfig('remove_action', $normalized);
    }

    /**
     * Establecer relación de aspecto esperada para el dropzone
     *
     * @param  AspectRatio|string|null  $ratio  Expected aspect ratio for the dropzone, or null for unconstrained.
     */
    public function aspect(AspectRatio|string|null $ratio): self
    {
        return $this->setConfig('aspect_ratio', ImageSourceResolver::normalizeAspectRatio($ratio));
    }

    /**
     * Establecer nivel de tamaño del dropzone (1-4)
     *
     * 1 = 128px base
     * 2 = 192px base (default)
     * 3 = 256px base
     * 4 = 320px base
     *
     * @param  int  $level  Nivel de tamaño (1-4)
     */
    public function size(int $level): self
    {
        $level = max(1, min(4, $level)); // Clamp entre 1-4

        return $this->setConfig('size_level', $level);
    }

    /**
     * Render the uploader as a compact thumbnail button that opens the full dropzone
     * inside a lightweight client-side JS overlay on click.
     */
    public function minimized(bool $minimized = true): self
    {
        return $this->setConfig('minimized', $minimized);
    }

    // ========== SHORTCUTS ==========

    /**
     * Shortcut: Solo imágenes
     */
    public function images(): self
    {
        return $this
            ->allowedTypes(['image/*'])
            ->maxSize(5)
            ->maxFiles(10);
    }

    /**
     * Shortcut: Solo documentos (PDF, Word, Excel)
     */
    public function documents(): self
    {
        return $this
            ->allowedTypes([
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->maxSize(20)
            ->maxFiles(5);
    }

    /**
     * Shortcut: Multimedia (imágenes, audio, video)
     */
    public function media(): self
    {
        return $this
            ->allowedTypes(['image/*', 'audio/*', 'video/*'])
            ->maxSize(50)
            ->maxFiles(10);
    }

    /**
     * Shortcut: Solo audio
     */
    public function audio(): self
    {
        return $this
            ->allowedTypes(['audio/*'])
            ->maxSize(30)
            ->maxFiles(5);
    }

    /**
     * Shortcut: Solo video
     */
    public function video(): self
    {
        return $this
            ->allowedTypes(['video/*'])
            ->maxSize(100)
            ->maxFiles(3);
    }

    /**
     * Establecer archivo existente para mostrar en preview
     *
     * @param  string|null  $url  URL o filename relativo al directorio `storage()` del archivo existente
     */
    public function existingFile(?string $url): self
    {
        $normalized = ($url !== null && trim($url) !== '') ? trim($url) : null;

        return $this->setConfig('existing_file', $normalized);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toJson(?int $order = null): array
    {
        $json = parent::toJson($order);
        $component = reset($json);

        if (! is_array($component)) {
            return $json;
        }

        $existing = $this->config['existing_file'] ?? null;
        if (is_string($existing) && trim($existing) !== '') {
            $component['existing_file'] = ImageSourceResolver::resolveStoredSource($existing, $this->storagePath);
        }

        $json[$this->id] = $component;

        return $json;
    }

    /**
     * Clear any pending client-side uploads and existing preview, guaranteeing a diff
     * even when `existing_file` was already `null`.
     */
    public function clear(): self
    {
        $currentVersion = isset($this->config['reset_version']) && is_int($this->config['reset_version'])
            ? $this->config['reset_version']
            : 0;

        return $this
            ->setConfig('existing_file', null)
            ->setConfig('reset_version', $currentVersion + 1);
    }

    /**
     * Extraer temp_id único de los parámetros (para uploaders con max_files = 1)
     *
     * @param  array<string, mixed>|UIRequest  $params  Parámetros del request o instancia UIRequest
     * @return string|null UUID del archivo temporal o null si no hay
     */
    public function getTempId(array|UIRequest $params): ?string
    {
        $ids = $this->getTempIds($params);

        return $ids[0] ?? null;
    }

    /**
     * Extraer todos los temp_ids de los parámetros
     *
     * @param  array<string, mixed>|UIRequest  $params  Parámetros del request o instancia UIRequest
     * @return list<string> Array de UUIDs de archivos temporales
     */
    public function getTempIds(array|UIRequest $params): array
    {
        $rawParams = $params instanceof UIRequest ? $params->all() : $params;
        $inputName = "{$this->name}_temp_ids";
        $tempIdsJson = $rawParams[$inputName] ?? '[]';

        if (! is_string($tempIdsJson) || $tempIdsJson === '') {
            return [];
        }

        $tempIds = json_decode($tempIdsJson, true);
        if (! is_array($tempIds)) {
            return [];
        }

        $result = [];
        foreach ($tempIds as $tempId) {
            if (is_string($tempId)) {
                $result[] = $tempId;
            }
        }

        return $result;
    }

    /**
     * Confirmar y persistir archivos temporales subidos
     *
     * Este método:
     * 1. Extrae los temp_ids de los parámetros
     * 2. Persiste los archivos de temporal a ubicación final
     * 3. Elimina archivos anteriores si existen
     * 4. Actualiza la vista del uploader con los nuevos archivos
     * 5. Retorna el/los filename(s) guardados
     *
     * @param  array  $params  Parámetros del request
     * @param  string  $category  Categoría de archivos (ej: 'images', 'documents', 'videos')
     * @param  string|list<string>|null  $oldFiles  Archivo(s) anterior(es) a eliminar (solo nombre, sin ruta)
     * @return string|list<string>|null String si max_files=1, array si max_files>1, null si no hay archivos
     *
     * @example
     * // Uploader de imagen única
     * if ($filename = $this->uploader_profile->confirm($params, 'images', $user->profile_image)) {
     *     $user->profile_image = $filename;
     *     $user->save();
     * }
     * @example
     * // Uploader de múltiples documentos
     * $filenames = $this->uploader_docs->confirm($params, 'documents', $oldDocuments);
     * foreach ($filenames as $filename) {
     *     Document::create(['filename' => $filename]);
     * }
     */
    /**
     * @param  array<string, mixed>|UIRequest  $params
     * @param  list<string>|string|null  $oldFiles
     * @return list<string>|string|null
     */
    public function confirm(array|UIRequest $params, string $category, string|array|null $oldFiles = null): string|array|null
    {
        $tempIds = $this->getTempIds($params);

        if (empty($tempIds)) {
            return null;
        }

        $isSingle = $this->config['max_files'] === 1;

        if ($isSingle) {
            // Archivo único
            $oldFilename = is_array($oldFiles) ? ($oldFiles[0] ?? null) : $oldFiles;
            $filename = UploadService::persistTemporaryUpload(
                $tempIds[0],
                $category,
                $oldFilename
            );

            if ($filename) {
                // Auto-actualizar vista del uploader
                $url = UploadService::fileUrl("uploads/{$category}/{$filename}").'?t='.time();
                $this->existingFile($url);
            }

            return $filename;
        } else {
            // Múltiples archivos
            $filenames = UploadService::persistMultipleTemporaryUploads($tempIds, $category);

            // TODO: implementar auto-actualización de vista para múltiples archivos
            // Requeriría un método existingFiles(array $urls) en lugar de existingFile($url)

            return $filenames;
        }
    }
}
