/**
 * Uploader Component
 *
 * Componente para upload de archivos con:
 * - Drag & drop
 * - Preview según tipo (imagen, audio, video, documento)
 * - Upload inmediato a storage temporal
 * - Validación de tipo y tamaño
 * - Emojis para iconos
 */
class UploaderComponent extends UIComponent {
    constructor(id, config) {
        super(id, config);
        this.uploadedFiles = []; // Array de archivos subidos {temp_id, filename, size, type, ...}
        this.dropzone = null;
        this.fileList = null;
        this.minimizedTrigger = null;
        this.overlay = null;
        this.overlayTitleEl = null;
        this.overlayBody = null;
        this.overlayConfirmBtn = null;
        this.overlayCancelBtn = null;
        this.isOverlayOpen = false;
        this._currentPreviewObjectUrl = null;
        this._overlaySnapshot = null;
        this._activeUploads = 0;
        this._boundEscHandler = null;

        // Calcular dimensiones del dropzone según aspect_ratio y size_level
        this.dropzoneDimensions = this.calculateDropzoneDimensions();
    }

    get csrfToken() {
        const headers = this.getCsrfHeaders();
        return headers['X-CSRF-TOKEN'] || headers['X-XSRF-TOKEN'] || document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    getCsrfHeaders() {
        if (typeof window.getCsrfHeaders === 'function') {
            return window.getCsrfHeaders();
        }

        const match = document.cookie.match(new RegExp('(^|;\\s*)(XSRF-TOKEN)=([^;]*)'));
        if (match && match[3]) {
            return {
                'X-XSRF-TOKEN': decodeURIComponent(match[3]),
            };
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrfToken) {
            return {
                'X-CSRF-TOKEN': csrfToken,
            };
        }

        return {};
    }

    render() {
        const container = document.createElement('div');
        container.className = 'ui-uploader-group';
        this.applyCommonAttributes(container);

        // Store reference to this component instance in the DOM element
        container.uploaderInstance = this;

        // Also store the element reference in this instance
        this.element = container;

        // Detectar si es modo imagen única
        this.isSingleImageMode = this.config.max_files === 1 &&
                                 this.config.allowed_types &&
                                 this.config.allowed_types.length === 1 &&
                                 this.config.allowed_types[0] === 'image/*';

        // Label
        if (this.config.label) {
            const label = document.createElement('label');
            label.className = 'ui-uploader-label';
            label.textContent = this.config.label;
            container.appendChild(label);
        }

        // Dropzone (contendrá la lista de archivos dentro)
        const dropzone = this.createDropZone();
        if (this.isSingleImageMode) {
            dropzone.classList.add('ui-uploader-single-image-mode');
            dropzone.classList.add(this.config.aspect_ratio ? 'ui-uploader-fixed-aspect' : 'ui-uploader-free-aspect');
        }
        this.dropzone = dropzone;

        // Modo minimizado: mostrar botón compacto con miniatura que abre overlay JS con el uploader completo
        if (this.config.minimized === true) {
            container.classList.add('ui-uploader-minimized');
            this.minimizedTrigger = this.createMinimizedTrigger();
            container.appendChild(this.minimizedTrigger);
            this.syncMinimizedTrigger();
        } else {
            container.appendChild(dropzone);
        }

        // Input hidden para almacenar temp_ids (siempre dentro del formulario para collectContextValues)
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = this.config.name ? `${this.config.name}_temp_ids` : `uploader_${this.id}_temp_ids`;
        hiddenInput.setAttribute('data-uploader-input', this.id);
        hiddenInput.value = '[]';
        container.appendChild(hiddenInput);

        return container;
    }

    createMinimizedTrigger() {
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'ui-uploader-minimized-trigger';
        if (this.config.aspect_ratio) {
            trigger.classList.add('ui-uploader-minimized-fixed-aspect');
        }

        const dims = this.calculateMinimizedDimensions();
        trigger.style.width = `${dims.width}px`;
        trigger.style.height = `${dims.height}px`;

        const labelText = this.config.label || 'Upload';
        trigger.title = labelText;
        trigger.setAttribute('aria-label', labelText);
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-expanded', 'false');

        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            this.openOverlay();
        });

        return trigger;
    }

    calculateMinimizedDimensions() {
        const baseHeight = 42;
        const aspectRatio = this.config.aspect_ratio;

        if (!aspectRatio) {
            return { width: baseHeight, height: baseHeight };
        }

        const [wRatio, hRatio] = aspectRatio.split(':').map(Number);
        if (!wRatio || !hRatio) {
            return { width: baseHeight, height: baseHeight };
        }

        const computedWidth = Math.round(baseHeight * (wRatio / hRatio));
        const clampedWidth = Math.max(36, Math.min(96, computedWidth));

        return { width: clampedWidth, height: baseHeight };
    }

    ensureOverlay() {
        if (this.overlay) {
            return this.overlay;
        }

        const overlay = document.createElement('div');
        overlay.className = 'ui-uploader-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('data-uploader-overlay-for', String(this.id));

        const dialog = document.createElement('div');
        dialog.className = 'ui-uploader-overlay-dialog';

        const header = document.createElement('div');
        header.className = 'ui-uploader-overlay-header';

        const title = document.createElement('span');
        title.className = 'ui-uploader-overlay-title';
        title.textContent = this.config.label || '';
        this.overlayTitleEl = title;

        const cancelLabel = this.config.cancel_label || 'Cancel';
        const confirmLabel = this.config.confirm_label || 'Confirm';

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'ui-uploader-overlay-close';
        closeBtn.setAttribute('aria-label', cancelLabel);
        closeBtn.title = cancelLabel;
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this.cancelOverlay();
        });

        header.appendChild(title);
        header.appendChild(closeBtn);

        const body = document.createElement('div');
        body.className = 'ui-uploader-overlay-body';
        if (this.dropzone) {
            body.appendChild(this.dropzone);
        }
        this.overlayBody = body;

        const footer = document.createElement('div');
        footer.className = 'ui-uploader-overlay-footer';

        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'ui-uploader-overlay-cancel';
        cancelBtn.textContent = cancelLabel;
        cancelBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this.cancelOverlay();
        });
        this.overlayCancelBtn = cancelBtn;

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className = 'ui-uploader-overlay-confirm';
        confirmBtn.textContent = confirmLabel;
        confirmBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this.confirmOverlay();
        });
        this.overlayConfirmBtn = confirmBtn;

        footer.appendChild(cancelBtn);
        footer.appendChild(confirmBtn);

        dialog.appendChild(header);
        dialog.appendChild(body);
        dialog.appendChild(footer);
        overlay.appendChild(dialog);

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) {
                this.cancelOverlay();
            }
        });

        this.overlay = overlay;
        return overlay;
    }

    openOverlay() {
        if (this.isOverlayOpen) {
            return;
        }

        const overlay = this.ensureOverlay();
        const cancelLabel = this.config.cancel_label || 'Cancel';
        const confirmLabel = this.config.confirm_label || 'Confirm';
        if (this.overlayTitleEl) {
            this.overlayTitleEl.textContent = this.config.label || '';
        }
        if (this.overlayCancelBtn) {
            this.overlayCancelBtn.textContent = cancelLabel;
        }
        if (this.overlayConfirmBtn) {
            this.overlayConfirmBtn.textContent = confirmLabel;
        }
        if (this.dropzone && this.overlayBody && !this.overlayBody.contains(this.dropzone)) {
            this.overlayBody.appendChild(this.dropzone);
        }

        this._overlaySnapshot = {
            uploadedFiles: this.uploadedFiles.map((f) => ({ ...f })),
            existingFile: this.config.existing_file ?? null,
            previewUrl: this._currentPreviewObjectUrl,
            addedTempIds: [],
            deferredDeletes: [],
            preExistingTempIds: new Set(this.uploadedFiles.map((f) => f.temp_id).filter(Boolean)),
        };

        if (!overlay.isConnected) {
            document.body.appendChild(overlay);
        }
        overlay.classList.add('is-open');
        this.isOverlayOpen = true;
        this._syncOverlayButtons();

        if (this.minimizedTrigger) {
            this.minimizedTrigger.setAttribute('aria-expanded', 'true');
        }

        this._boundEscHandler = (e) => {
            if (e.key === 'Escape') {
                // No cerrar si ImageCropEditor está abierto encima
                if (document.querySelector('.crop-editor-overlay, .crop-modal-overlay, .image-crop-overlay')) {
                    return;
                }
                this.cancelOverlay();
            }
        };
        document.addEventListener('keydown', this._boundEscHandler);
    }

    _syncOverlayButtons() {
        if (this.overlayConfirmBtn) {
            this.overlayConfirmBtn.disabled = this._activeUploads > 0;
        }
    }

    confirmOverlay() {
        if (this._activeUploads > 0) {
            return;
        }

        const snapshot = this._overlaySnapshot;
        this._overlaySnapshot = null;

        if (snapshot) {
            const uniqueDeletes = Array.from(new Set(snapshot.deferredDeletes));
            uniqueDeletes.forEach((oldId) => {
                this.deleteTemporaryBestEffort(oldId);
            });

            if (snapshot.previewUrl && snapshot.previewUrl !== this._currentPreviewObjectUrl) {
                if (typeof URL?.revokeObjectURL === 'function') {
                    URL.revokeObjectURL(snapshot.previewUrl);
                }
            }
        }

        this.updateHiddenInput();
        this.syncMinimizedTrigger();
        this.closeOverlay();
    }

    cancelOverlay() {
        const snapshot = this._overlaySnapshot;
        this._overlaySnapshot = null;

        if (snapshot) {
            const idsToDelete = Array.from(new Set(snapshot.addedTempIds.filter(Boolean)));
            idsToDelete.forEach((newId) => {
                if (this.uploadedFiles.some((f) => f.temp_id === newId)) {
                    this.deleteTemporaryBestEffort(newId);
                }
            });

            if (this._currentPreviewObjectUrl && this._currentPreviewObjectUrl !== snapshot.previewUrl) {
                if (typeof URL?.revokeObjectURL === 'function') {
                    URL.revokeObjectURL(this._currentPreviewObjectUrl);
                }
            }

            this.uploadedFiles = snapshot.uploadedFiles.map((f) => ({ ...f }));
            this.config.existing_file = snapshot.existingFile;
            this._currentPreviewObjectUrl = snapshot.previewUrl;

            this._restoreDropzoneVisualsFromState();
            this.updateHiddenInput();
            this.syncMinimizedTrigger();
        }

        this.closeOverlay();
    }

    _restoreDropzoneVisualsFromState() {
        const fileList = this._getFileListElement();
        if (!fileList) {
            return;
        }

        fileList.innerHTML = '';
        const dropzoneContent = this._getDropzoneContentElement();

        if (this.uploadedFiles.length > 0) {
            this.uploadedFiles.forEach((fileData) => {
                const item = this._createRestoredFileItem(fileData);
                fileList.appendChild(item);
            });
            if (this.isSingleImageMode && dropzoneContent) {
                dropzoneContent.style.display = 'none';
            }
        } else if (this.config.existing_file) {
            this.showExistingFile(this.config.existing_file, fileList);
        } else if (dropzoneContent) {
            dropzoneContent.style.display = '';
        }
    }

    _createRestoredFileItem(fileData) {
        const item = document.createElement('div');
        item.className = 'ui-uploader-file-item ui-uploader-file-success';
        item.setAttribute('data-temp-id', fileData.temp_id || '');
        if (this.isSingleImageMode) {
            item.classList.add('ui-uploader-single-image');
        }

        const preview = document.createElement('div');
        preview.className = 'ui-uploader-preview';
        const previewSrc = fileData._localPreviewUrl || fileData.preview_url || fileData.url || (this.isSingleImageMode ? this._currentPreviewObjectUrl : null);

        if (previewSrc) {
            const img = document.createElement('img');
            img.src = previewSrc;
            img.alt = fileData.original_filename || fileData.filename || 'Uploaded file';
            preview.appendChild(img);
        } else {
            const emoji = this.getDocumentEmoji(fileData.original_filename || fileData.filename || '');
            preview.innerHTML = `<span class="preview-emoji">${emoji}</span>`;
        }
        item.appendChild(preview);

        if (!this.isSingleImageMode) {
            const info = document.createElement('div');
            info.className = 'ui-uploader-file-info';
            info.innerHTML = `
                <span class="ui-uploader-filename">${fileData.original_filename || fileData.filename || ''}</span>
                <span class="ui-uploader-filesize">${this.formatFileSize(fileData.size || 0)}</span>
            `;
            item.appendChild(info);
        }

        if (fileData.temp_id) {
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'ui-uploader-remove';
            removeBtn.innerHTML = '×';
            removeBtn.title = 'Eliminar archivo';
            removeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.removeFile(fileData.temp_id, item);
            });
            item.appendChild(removeBtn);
        }

        return item;
    }

    closeOverlay() {
        if (!this.isOverlayOpen) {
            return;
        }

        this.isOverlayOpen = false;
        this._overlaySnapshot = null;
        if (this.overlay) {
            this.overlay.classList.remove('is-open');
            if (this.overlay.isConnected) {
                this.overlay.remove();
            }
        }

        if (this._boundEscHandler) {
            document.removeEventListener('keydown', this._boundEscHandler);
            this._boundEscHandler = null;
        }

        if (this.minimizedTrigger) {
            this.minimizedTrigger.setAttribute('aria-expanded', 'false');
        }
    }

    _setUploadedPreviewFromFile(file, preserveSnapshotUrl = false) {
        if (!preserveSnapshotUrl) {
            this._revokeUploadedPreviewUrl();
        } else if (this._currentPreviewObjectUrl && (!this._overlaySnapshot || this._currentPreviewObjectUrl !== this._overlaySnapshot.previewUrl)) {
            if (typeof URL?.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this._currentPreviewObjectUrl);
            }
            this._currentPreviewObjectUrl = null;
        } else {
            this._currentPreviewObjectUrl = null;
        }

        if (file && typeof file.type === 'string' && file.type.startsWith('image/') && typeof URL?.createObjectURL === 'function') {
            this._currentPreviewObjectUrl = URL.createObjectURL(file);
        }
    }

    _revokeUploadedPreviewUrl() {
        if (this._currentPreviewObjectUrl) {
            if (typeof URL?.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this._currentPreviewObjectUrl);
            }
            this._currentPreviewObjectUrl = null;
        }
    }

    _getActiveThumbnailUrl() {
        if (this.uploadedFiles.length > 0) {
            if (this._currentPreviewObjectUrl) {
                return this._currentPreviewObjectUrl;
            }
            const last = this.uploadedFiles[this.uploadedFiles.length - 1];
            if (last?.url || last?.preview_url) {
                return last.url || last.preview_url;
            }
        }

        if (typeof this.config.existing_file === 'string' && this.config.existing_file.trim() !== '') {
            return this.config.existing_file;
        }

        return null;
    }

    syncMinimizedTrigger() {
        if (!this.minimizedTrigger) {
            return;
        }

        const labelText = this.config.label || 'Upload';
        this.minimizedTrigger.title = labelText;
        this.minimizedTrigger.setAttribute('aria-label', labelText);
        this.minimizedTrigger.innerHTML = '';

        const thumbUrl = this._getActiveThumbnailUrl();
        if (thumbUrl) {
            const img = document.createElement('img');
            img.className = 'ui-uploader-minimized-thumb';
            img.src = thumbUrl;
            img.alt = labelText;
            this.minimizedTrigger.appendChild(img);
            this.minimizedTrigger.classList.add('has-preview');
        } else {
            const placeholder = document.createElement('span');
            placeholder.className = 'ui-uploader-minimized-placeholder';
            placeholder.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>';
            this.minimizedTrigger.appendChild(placeholder);
            this.minimizedTrigger.classList.remove('has-preview');
        }

        if (!this.isSingleImageMode && this.uploadedFiles.length > 0) {
            const badge = document.createElement('span');
            badge.className = 'ui-uploader-minimized-badge';
            badge.textContent = String(this.uploadedFiles.length);
            this.minimizedTrigger.appendChild(badge);
        }
    }

    _getFileListElement() {
        return this.fileList || document.querySelector(`[data-uploader-list="${this.id}"]`);
    }

    _getDropzoneContentElement() {
        return this.dropzone?.querySelector('.ui-uploader-dropzone-content')
            || document.querySelector(`[data-component-id="${this.id}"] .ui-uploader-dropzone-content`);
    }

    destroy() {
        this.closeOverlay();
        this._revokeUploadedPreviewUrl();
        this.overlay = null;
        this.overlayBody = null;
        this.overlayTitleEl = null;
        this.overlayConfirmBtn = null;
        this.overlayCancelBtn = null;
    }

    createDropZone() {
        const dropzone = document.createElement('div');
        dropzone.className = 'ui-uploader-dropzone';

        // Aplicar dimensiones personalizadas si están definidas
        if (this.dropzoneDimensions.width) {
            dropzone.style.width = `${this.dropzoneDimensions.width}px`;
        }
        if (this.dropzoneDimensions.height) {
            dropzone.style.minHeight = `${this.dropzoneDimensions.height}px`;
            dropzone.style.height = `${this.dropzoneDimensions.height}px`;
        }

        // Contenido del dropzone (mensaje inicial)
        const dropzoneContent = document.createElement('div');
        dropzoneContent.className = 'ui-uploader-dropzone-content';

        // Si tiene aspect ratio o modo imagen única compacto, mostrar solo icono animado + hint hover
        if (this.config.aspect_ratio || this.isSingleImageMode) {
            dropzoneContent.innerHTML = `
                <span class="ui-uploader-icon">📁</span>
                <p class="ui-uploader-hint-hover">
                    Máximo ${this.config.max_files} archivo(s) · ${this.config.max_size}MB
                </p>
            `;
        } else {
            // Modo normal con texto completo
            dropzoneContent.innerHTML = `
                <span class="ui-uploader-icon">📁</span>
                <p class="ui-uploader-text">Arrastra archivos aquí o haz clic para seleccionar</p>
                <p class="ui-uploader-hint">
                    Máximo ${this.config.max_files} archivo(s) · Tamaño máximo: ${this.config.max_size}MB
                </p>
            `;
        }
        dropzone.appendChild(dropzoneContent);

        // File list (dentro del dropzone)
        const fileList = document.createElement('div');
        fileList.className = 'ui-uploader-file-list';
        fileList.setAttribute('data-uploader-list', this.id);
        dropzone.appendChild(fileList);
        this.fileList = fileList;
        this.dropzone = dropzone;

        // Si hay archivo existente, mostrarlo
        if (this.config.existing_file) {
            this.showExistingFile(this.config.existing_file, fileList);
        }

        // Input file oculto
        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.className = 'ui-uploader-input';
        fileInput.accept = this.config.accept || '*/*';
        fileInput.multiple = this.config.multiple !== false;
        fileInput.style.display = 'none';
        dropzone.appendChild(fileInput);

        // Click en dropzone abre selector
        dropzone.addEventListener('click', (e) => {
            if (e.target !== fileInput) {
                fileInput.click();
            }
        });

        // Eventos de drag & drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropzone.addEventListener(eventName, this.preventDefaults, false);
        });

        ['dragenter', 'dragover'].forEach(eventName => {
            dropzone.addEventListener(eventName, () => {
                dropzone.classList.add('ui-uploader-dragover');
            });
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropzone.addEventListener(eventName, () => {
                dropzone.classList.remove('ui-uploader-dragover');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer.files;
            this.handleFiles(files);
        });

        fileInput.addEventListener('change', (e) => {
            this.handleFiles(e.target.files);
            // Reset input para permitir seleccionar el mismo archivo de nuevo
            e.target.value = '';
        });

        return dropzone;
    }

    preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }

    handleFiles(files) {
        const filesArray = Array.from(files);
        if (filesArray.length === 0) {
            return;
        }

        // En modo archivo único (max_files === 1), seleccionar un nuevo archivo reemplaza el pendiente anterior
        if (this.config.max_files === 1 && filesArray.length === 1 && this.uploadedFiles.length > 0) {
            const previousTempIds = this.uploadedFiles.map(f => f.temp_id).filter(Boolean);
            const preserveSnapshotUrl = Boolean(this.isOverlayOpen && this._overlaySnapshot);
            this.clearFiles({ preserveSnapshotUrl });
            previousTempIds.forEach((oldId) => {
                if (this.isOverlayOpen && this._overlaySnapshot && this._overlaySnapshot.preExistingTempIds.has(oldId)) {
                    this._overlaySnapshot.deferredDeletes.push(oldId);
                } else {
                    this.deleteTemporaryBestEffort(oldId);
                }
            });
        }

        // Validar cantidad máxima
        const remaining = this.config.max_files - this.uploadedFiles.length;
        if (filesArray.length > remaining) {
            this.showError(`Solo puedes subir ${remaining} archivo(s) más`);
            return;
        }

        // Procesar cada archivo
        filesArray.forEach(file => {
            const error = this.validateFile(file);
            if (error) {
                this.showError(`${file.name}: ${error}`);
            } else {
                // Si es modo single image con aspect ratio, verificar y abrir crop editor si es necesario
                if (this.isSingleImageMode && this.config.aspect_ratio && file.type.startsWith('image/')) {
                    this.checkAndCropImage(file);
                } else {
                    this.uploadFile(file);
                }
            }
        });
    }

    async deleteTemporaryBestEffort(tempId) {
        try {
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...this.getCsrfHeaders(),
            };
            await fetch(`/api/upload/temporary/${tempId}`, {
                method: 'DELETE',
                headers,
                credentials: 'same-origin',
            });
        } catch (_err) {
            // Best-effort cleanup of replaced uncommitted temp file
        }
    }

    async checkAndCropImage(file) {
        // Cargar imagen para verificar aspect ratio
        const img = await this.loadImageFromFile(file);

        const imageAspect = img.width / img.height;
        const [targetW, targetH] = this.config.aspect_ratio.split(':').map(Number);
        const targetAspect = targetW / targetH;

        // Tolerancia del 1% para evitar crop innecesario por diferencias mínimas
        const tolerance = 0.01;
        const aspectDiff = Math.abs(imageAspect - targetAspect);

        if (aspectDiff > tolerance) {
            // Aspect ratio incorrecto, abrir crop editor
            console.log(`📐 Aspect ratio incorrecto: ${imageAspect.toFixed(2)} vs ${targetAspect.toFixed(2)}`);

            if (typeof ImageCropEditor === 'undefined') {
                console.error('ImageCropEditor no está disponible');
                this.showError('Editor de recorte no disponible');
                return;
            }

            new ImageCropEditor(file, this.config.aspect_ratio, (croppedFile) => {
                // Callback con archivo recortado
                this.uploadFile(croppedFile);
            });
        } else {
            // Aspect ratio correcto, subir directamente
            console.log(`✅ Aspect ratio correcto: ${imageAspect.toFixed(2)}`);
            this.uploadFile(file);
        }
    }

    loadImageFromFile(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = reject;
                img.src = e.target.result;
            };
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
    }

    validateFile(file) {
        // Validar tamaño
        const sizeMB = file.size / 1024 / 1024;
        if (sizeMB > this.config.max_size) {
            return `Archivo muy grande (máx. ${this.config.max_size}MB)`;
        }

        // Validar tipo
        const allowedTypes = this.config.allowed_types || ['*'];
        if (!allowedTypes.includes('*') && !this.matchesMimePattern(file.type, allowedTypes)) {
            return 'Tipo de archivo no permitido';
        }

        return null;
    }

    matchesMimePattern(mimeType, patterns) {
        return patterns.some(pattern => {
            if (pattern === mimeType) return true;
            if (pattern.endsWith('/*')) {
                const prefix = pattern.replace('/*', '');
                return mimeType.startsWith(prefix + '/');
            }
            return false;
        });
    }

    async uploadFile(file) {
        const csrfHeaders = this.getCsrfHeaders();
        const usimStorage = typeof window.getUsimStorageHeaderValue === 'function'
            ? window.getUsimStorageHeaderValue()
            : (typeof getUsimStorageHeaderValue === 'function' ? getUsimStorageHeaderValue() : '');

        const formData = new FormData();
        formData.append('file', file);
        formData.append('component_id', this.id);
        // Only append _token if XSRF cookie is not available and we fallback to meta tag
        if (!csrfHeaders['X-XSRF-TOKEN'] && csrfHeaders['X-CSRF-TOKEN']) {
            formData.append('_token', csrfHeaders['X-CSRF-TOKEN']);
        }

        // Crear item en la lista (con estado "uploading")
        const fileItem = this.createFileItem(file, 'uploading');
        const fileList = this._getFileListElement();
        if (this.isSingleImageMode && fileList) {
            fileList.innerHTML = '';
        }
        if (fileList) {
            fileList.appendChild(fileItem);
        }

        // Ocultar contenido del dropzone si es modo imagen única
        if (this.isSingleImageMode) {
            const dropzoneContent = this._getDropzoneContentElement();
            if (dropzoneContent) {
                dropzoneContent.style.display = 'none';
            }
        }

        this._activeUploads++;
        this._syncOverlayButtons();

        try {
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...csrfHeaders,
            };
            if (usimStorage) {
                headers['X-USIM-Storage'] = usimStorage;
            }
            const usimClientId = typeof window.getUsimClientId === 'function'
                ? window.getUsimClientId()
                : (typeof getUsimClientId === 'function' ? getUsimClientId() : '');
            if (usimClientId) {
                headers['X-UI-Client-Id'] = usimClientId;
            }

            const response = await fetch('/api/upload/temporary', {
                method: 'POST',
                headers: headers,
                credentials: 'same-origin',
                body: formData,
            });

            if (response.status === 419) {
                this.updateFileItem(fileItem, { original_filename: file.name }, 'error');
                this.showError('Sesión expirada o token inválido (419). Por favor recargue la página.');
                return;
            }

            const result = await response.json();

            if (result.success) {
                // Actualizar item con datos del servidor
                this.updateFileItem(fileItem, result.data, 'success');

                // Agregar a lista de archivos subidos
                const preserveSnapshotUrl = Boolean(this.isOverlayOpen && this._overlaySnapshot);
                this._setUploadedPreviewFromFile(file, preserveSnapshotUrl);
                const uploadedEntry = {
                    ...result.data,
                    _localPreviewUrl: this._currentPreviewObjectUrl || result.data?.preview_url || result.data?.url || null,
                };
                this.uploadedFiles.push(uploadedEntry);
                if (this.isOverlayOpen && this._overlaySnapshot && result.data?.temp_id) {
                    this._overlaySnapshot.addedTempIds.push(result.data.temp_id);
                }
                this.updateHiddenInput();
                this.syncMinimizedTrigger();
            } else {
                this.updateFileItem(fileItem, { original_filename: file.name }, 'error');
                this.showError(result.message || 'Error al subir archivo');
            }
        } catch (error) {
            console.error('Upload error:', error);
            this.updateFileItem(fileItem, { original_filename: file.name }, 'error');
            this.showError('Error de conexión');
        } finally {
            this._activeUploads = Math.max(0, this._activeUploads - 1);
            this._syncOverlayButtons();
        }
    }

    createFileItem(file, status = 'uploading') {
        const item = document.createElement('div');
        item.className = `ui-uploader-file-item ui-uploader-file-${status}`;

        // En modo imagen única, usar clase especial
        if (this.isSingleImageMode) {
            item.classList.add('ui-uploader-single-image');
        }

        const preview = this.createPreview(file);
        item.appendChild(preview);

        // En modo normal, mostrar info del archivo
        if (!this.isSingleImageMode) {
            const info = document.createElement('div');
            info.className = 'ui-uploader-file-info';
            info.innerHTML = `
                <span class="ui-uploader-filename">${file.name}</span>
                <span class="ui-uploader-filesize">${this.formatFileSize(file.size)}</span>
            `;
            item.appendChild(info);
        }

        if (status === 'uploading') {
            const spinner = document.createElement('div');
            spinner.className = 'ui-uploader-spinner';
            spinner.textContent = '⏳';
            item.appendChild(spinner);
        }

        return item;
    }

    updateFileItem(item, fileData, status) {
        item.className = `ui-uploader-file-item ui-uploader-file-${status}`;

        // Mantener la clase single image si aplica
        if (this.isSingleImageMode) {
            item.classList.add('ui-uploader-single-image');
        }

        // Remover spinner
        const spinner = item.querySelector('.ui-uploader-spinner');
        if (spinner) spinner.remove();

        // Agregar botón eliminar si es exitoso
        if (status === 'success') {
            item.setAttribute('data-temp-id', fileData.temp_id);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'ui-uploader-remove';
            removeBtn.innerHTML = '×';
            removeBtn.title = 'Eliminar archivo';
            removeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.removeFile(fileData.temp_id, item);
            });
            item.appendChild(removeBtn);
        }
    }

    createPreview(file) {
        const preview = document.createElement('div');
        preview.className = 'ui-uploader-preview';

        const type = this.detectType(file.type);

        switch (type) {
            case 'image':
                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.onload = () => URL.revokeObjectURL(img.src);
                preview.appendChild(img);
                break;

            case 'audio':
                preview.innerHTML = `
                    <span class="preview-emoji">🎵</span>
                    <span class="duration">...</span>
                `;
                this.extractAudioDuration(file, preview);
                break;

            case 'video':
                preview.innerHTML = `
                    <span class="preview-emoji">🎬</span>
                    <span class="duration">...</span>
                `;
                this.extractVideoDuration(file, preview);
                break;

            case 'pdf':
                preview.innerHTML = '<span class="preview-emoji">📄</span>';
                break;

            default:
                const emoji = this.getDocumentEmoji(file.name);
                preview.innerHTML = `<span class="preview-emoji">${emoji}</span>`;
        }

        return preview;
    }

    detectType(mimeType) {
        if (mimeType.startsWith('image/')) return 'image';
        if (mimeType.startsWith('audio/')) return 'audio';
        if (mimeType.startsWith('video/')) return 'video';
        if (mimeType === 'application/pdf') return 'pdf';
        return 'document';
    }

    getDocumentEmoji(filename) {
        const ext = filename.split('.').pop().toLowerCase();
        const emojiMap = {
            'doc': '📝', 'docx': '📝',
            'xls': '📊', 'xlsx': '📊',
            'ppt': '📽️', 'pptx': '📽️',
            'txt': '📃',
            'zip': '🗜️', 'rar': '🗜️'
        };
        return emojiMap[ext] || '📎';
    }

    extractAudioDuration(file, previewElement) {
        const audio = new Audio(URL.createObjectURL(file));
        audio.onloadedmetadata = () => {
            const duration = this.formatDuration(audio.duration);
            const durationSpan = previewElement.querySelector('.duration');
            if (durationSpan) durationSpan.textContent = duration;
            URL.revokeObjectURL(audio.src);
        };
    }

    extractVideoDuration(file, previewElement) {
        const video = document.createElement('video');
        video.src = URL.createObjectURL(file);
        video.onloadedmetadata = () => {
            const duration = this.formatDuration(video.duration);
            const durationSpan = previewElement.querySelector('.duration');
            if (durationSpan) durationSpan.textContent = duration;
            URL.revokeObjectURL(video.src);
        };
    }

    formatDuration(seconds) {
        const mins = Math.floor(seconds / 60);
        const secs = Math.floor(seconds % 60);
        return `${mins}:${secs.toString().padStart(2, '0')}`;
    }

    formatFileSize(bytes) {
        const units = ['B', 'KB', 'MB', 'GB'];
        const power = bytes > 0 ? Math.floor(Math.log(bytes) / Math.log(1024)) : 0;
        return Math.round(bytes / Math.pow(1024, power) * 100) / 100 + ' ' + units[power];
    }

    async removeFile(tempId, itemElement) {
        if (this.isOverlayOpen && this._overlaySnapshot && this._overlaySnapshot.preExistingTempIds.has(tempId)) {
            this._overlaySnapshot.deferredDeletes.push(tempId);
            itemElement.remove();
            this.uploadedFiles = this.uploadedFiles.filter(f => f.temp_id !== tempId);
            if (this.uploadedFiles.length === 0) {
                if (this._currentPreviewObjectUrl && this._currentPreviewObjectUrl !== this._overlaySnapshot.previewUrl) {
                    if (typeof URL?.revokeObjectURL === 'function') {
                        URL.revokeObjectURL(this._currentPreviewObjectUrl);
                    }
                }
                this._currentPreviewObjectUrl = null;
            }
            this.updateHiddenInput();
            this.syncMinimizedTrigger();

            if (this.isSingleImageMode && this.uploadedFiles.length === 0) {
                const dropzoneContent = this._getDropzoneContentElement();
                if (dropzoneContent) {
                    dropzoneContent.style.display = '';
                }
            }

            return;
        }

        try {
            const csrfHeaders = this.getCsrfHeaders();
            const usimStorage = typeof window.getUsimStorageHeaderValue === 'function'
                ? window.getUsimStorageHeaderValue()
                : (typeof getUsimStorageHeaderValue === 'function' ? getUsimStorageHeaderValue() : '');

            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...csrfHeaders,
            };
            if (usimStorage) {
                headers['X-USIM-Storage'] = usimStorage;
            }
            const usimClientId = typeof window.getUsimClientId === 'function'
                ? window.getUsimClientId()
                : (typeof getUsimClientId === 'function' ? getUsimClientId() : '');
            if (usimClientId) {
                headers['X-UI-Client-Id'] = usimClientId;
            }

            const response = await fetch(`/api/upload/temporary/${tempId}`, {
                method: 'DELETE',
                headers: headers,
                credentials: 'same-origin',
            });

            if (response.status === 419) {
                this.showError('Sesión expirada o token inválido (419). Por favor recargue la página.');
                return;
            }

            let result = null;
            try {
                result = await response.json();
            } catch (_err) {
                result = null;
            }

            if (response.status === 404 || result?.success) {
                // Remover de la lista visual (404 significa que ya fue confirmado o expirado en servidor)
                itemElement.remove();

                // Remover de array
                this.uploadedFiles = this.uploadedFiles.filter(f => f.temp_id !== tempId);
                if (this.uploadedFiles.length === 0) {
                    this._revokeUploadedPreviewUrl();
                }
                this.updateHiddenInput();
                this.syncMinimizedTrigger();

                // Mostrar contenido del dropzone si es modo imagen única y no quedan archivos
                if (this.isSingleImageMode && this.uploadedFiles.length === 0) {
                    const dropzoneContent = this._getDropzoneContentElement();
                    if (dropzoneContent) {
                        dropzoneContent.style.display = '';
                    }
                }
            } else {
                this.showError(result?.message || 'Error al eliminar archivo');
            }
        } catch (error) {
            console.error('Delete error:', error);
            this.showError('Error de conexión');
        }
    }

    updateHiddenInput() {
        const input = document.querySelector(`[data-uploader-input="${this.id}"]`);
        if (input) {
            const tempIds = this.uploadedFiles.map(f => f.temp_id);
            input.value = JSON.stringify(tempIds);
        }
    }

    triggerAction() {
        if (!this.config.action) return;

        // Preparar datos para enviar al Service
        const data = {
            uploaded_files: this.uploadedFiles,
            temp_ids: this.uploadedFiles.map(f => f.temp_id),
        };

        // Usar el sistema de eventos existente de UIRenderer
        if (window.UIRenderer) {
            window.UIRenderer.handleAction(this.config.action, data);
        }
    }

    showError(message) {
        // Crear notificación de error temporal
        const error = document.createElement('div');
        error.className = 'ui-uploader-error';
        error.textContent = message;

        const container = (this.isOverlayOpen && this.overlayBody)
            ? this.overlayBody
            : (this.element || document.querySelector(`[data-component-id="${this.id}"]`));
        if (container) {
            container.appendChild(error);
            setTimeout(() => error.remove(), 5000);
        } else {
            console.error('Uploader error:', message);
        }
    }

    update(changes) {
        this.config = {
            ...this.config,
            ...changes,
        };

        const container = this.element || document.querySelector(`[data-component-id="${this.id}"]`);
        if (container) {
            this.element = container;
        }

        if (changes.label !== undefined && container) {
            const labelEl = container.querySelector('.ui-uploader-label');
            if (labelEl) {
                labelEl.textContent = changes.label || '';
            }
            if (this.overlayTitleEl) {
                this.overlayTitleEl.textContent = changes.label || '';
            }
            this.syncMinimizedTrigger();
        }

        if (changes.cancel_label !== undefined && this.overlayCancelBtn) {
            this.overlayCancelBtn.textContent = changes.cancel_label || 'Cancel';
        }
        if (changes.confirm_label !== undefined && this.overlayConfirmBtn) {
            this.overlayConfirmBtn.textContent = changes.confirm_label || 'Confirm';
        }

        if (changes.existing_file !== undefined) {
            this.setExistingFile(changes.existing_file);
        } else if (changes.reset_version !== undefined) {
            this.clearFiles();
        }

        if (changes.visible !== undefined && container) {
            container.style.display = changes.visible ? '' : 'none';
            if (!changes.visible) {
                this.closeOverlay();
            }
        }
    }

    clearFiles(options = {}) {
        const preserveSnapshotUrl = Boolean(options?.preserveSnapshotUrl);
        // Limpiar array de archivos
        this.uploadedFiles = [];
        if (preserveSnapshotUrl && this._overlaySnapshot && this._currentPreviewObjectUrl === this._overlaySnapshot.previewUrl) {
            this._currentPreviewObjectUrl = null;
        } else {
            this._revokeUploadedPreviewUrl();
        }

        // Actualizar input hidden
        this.updateHiddenInput();

        // Limpiar lista visual
        const fileList = this._getFileListElement();
        if (fileList) {
            fileList.innerHTML = '';
        }

        // Restaurar archivo existente si lo hay, o mostrar el dropzone vacío
        if (this.config.existing_file && fileList) {
            this.showExistingFile(this.config.existing_file, fileList);
        } else {
            const dropzoneContent = this._getDropzoneContentElement();
            if (dropzoneContent) {
                dropzoneContent.style.display = '';
            }
        }

        this.syncMinimizedTrigger();

        console.log(`🗑️ Uploader ${this.id} cleared`);
    }

    /**
     * Mostrar archivo existente en el preview
     */
    showExistingFile(url, fileList) {
        const item = document.createElement('div');
        item.className = 'ui-uploader-file-item ui-uploader-file-existing';

        if (this.isSingleImageMode) {
            item.classList.add('ui-uploader-single-image');
        }

        const preview = document.createElement('div');
        preview.className = 'ui-uploader-preview';

        const img = document.createElement('img');
        img.src = url;
        img.alt = 'Imagen actual';
        preview.appendChild(img);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'ui-uploader-remove';
        removeBtn.title = 'Eliminar archivo';
        removeBtn.textContent = '×';
        removeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.removeExistingFile();
        });

        item.appendChild(preview);
        item.appendChild(removeBtn);
        fileList.appendChild(item);

        // Ocultar contenido del dropzone si es modo imagen única
        if (this.isSingleImageMode) {
            const dropzoneContent = this._getDropzoneContentElement();
            if (dropzoneContent) {
                dropzoneContent.style.display = 'none';
            }
        }
    }

    /**
     * Quitar el archivo existente mediante el protocolo USIM (si remove_action está definido)
     * o limpiando localmente el preview en modo standalone.
     */
    removeExistingFile() {
        if (this.config.remove_action) {
            this.sendEventToBackend('click', this.config.remove_action, {
                component: this.config.name || '',
            });
            return;
        }

        this.setExistingFile(null);
    }

    /**
     * Actualizar archivo existente (usado por differ cuando cambia existing_file)
     */
    setExistingFile(url) {
        // Actualizar config
        this.config.existing_file = url;
        // Limpiar archivos subidos
        this.uploadedFiles = [];
        this._revokeUploadedPreviewUrl();
        this.updateHiddenInput();

        // Obtener fileList
        const fileList = this._getFileListElement();
        if (!fileList) {
            this.syncMinimizedTrigger();
            console.warn('⚠️ File list not found for uploader:', this.id);
            return;
        }

        // Limpiar contenido visual
        fileList.innerHTML = '';

        // Mostrar nuevo archivo existente o restaurar el mensaje del dropzone si se limpió
        if (url) {
            this.showExistingFile(url, fileList);
        } else {
            const dropzoneContent = this._getDropzoneContentElement();
            if (dropzoneContent) {
                dropzoneContent.style.display = '';
            }
        }

        this.syncMinimizedTrigger();
    }    /**
     * Calcular dimensiones del dropzone según aspect_ratio y size_level
     */
    calculateDropzoneDimensions() {
        const sizeLevel = this.config.size_level || 2;
        const aspectRatio = this.config.aspect_ratio;

        // Dimensiones base según size_level
        const baseSizes = {
            1: 128,
            2: 192,
            3: 256,
            4: 320
        };

        const baseSize = baseSizes[sizeLevel] || baseSizes[2];

        // Si no hay aspect ratio definido, usar dimensiones por defecto
        if (!aspectRatio) {
            return { width: null, height: null };
        }

        // Parsear aspect ratio (ej: "16:9", "1:1", "9:16")
        const [widthRatio, heightRatio] = aspectRatio.split(':').map(Number);

        if (!widthRatio || !heightRatio) {
            return { width: null, height: null };
        }

        // Calcular dimensiones manteniendo el aspect ratio
        let width, height;

        if (widthRatio >= heightRatio) {
            // Landscape o cuadrado
            width = baseSize;
            height = Math.round(baseSize * (heightRatio / widthRatio));
        } else {
            // Portrait
            height = baseSize;
            width = Math.round(baseSize * (widthRatio / heightRatio));
        }

        return { width, height };
    }
}

// Hacer la clase disponible globalmente para ComponentFactory
window.UploaderComponent = UploaderComponent;

if (window.USIM_COMPONENTS?.register) {
    window.USIM_COMPONENTS.register('uploader', (id, config) => new UploaderComponent(id, config), {
        source: 'external',
    });
}
