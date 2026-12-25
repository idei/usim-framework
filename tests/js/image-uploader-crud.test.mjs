import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';

function createDomEnvironment(fetchImpl) {
    const dom = new JSDOM('<!DOCTYPE html><html><head><meta name="csrf-token" content="test-csrf"></head><body><main id="main"></main></body></html>', {
        runScripts: 'dangerously',
        url: 'http://localhost/',
    });

    dom.window.fetch = fetchImpl || (async () => ({
        ok: true,
        status: 200,
        headers: { get: () => 'application/json' },
        json: async () => ({ success: true, data: {} }),
    }));

    dom.window.URL.createObjectURL = () => 'blob:http://localhost/fake-preview';
    dom.window.URL.revokeObjectURL = () => {};

    const scriptFiles = [
        'packages/idei/usim/resources/assets/js/component-registry.js',
        'packages/idei/usim/resources/assets/js/ui-renderer.js',
        'packages/idei/usim/resources/assets/js/components/shared/ui-event.js',
        'packages/idei/usim/resources/assets/js/components/shared/content-render.js',
        'packages/idei/usim/resources/assets/js/components/container/index.js',
        'packages/idei/usim/resources/assets/js/components/image/index.js',
        'packages/idei/usim/resources/assets/js/components/select/index.js',
        'packages/idei/usim/resources/assets/js/components/uploader/index.js',
    ];

    for (const file of scriptFiles) {
        const code = fs.readFileSync(path.resolve(file), 'utf8');
        const scriptEl = dom.window.document.createElement('script');
        scriptEl.textContent = code;
        dom.window.document.head.appendChild(scriptEl);
    }

    return dom;
}

test('UsimImageComponent updates DOM img.src, alt, caption, and dimensions on incremental UIRenderer diffs', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        100: {
            type: 'container',
            parent: 'main',
            name: 'cnt_media_image',
            _order: 1,
        },
        101: {
            type: 'image',
            parent: 100,
            name: 'img_image',
            src: 'data:image/svg+xml;base64,PLACEHOLDER_INIT',
            alt: 'Image',
            width: '192px',
            height: '192px',
            object_fit: 'cover',
            border_radius: '8px',
            border: true,
            _order: 1,
        },
    });

    const wrapper = document.querySelector('[data-component-id="101"]');
    const img = wrapper?.querySelector('img.ui-image');
    assert.ok(wrapper, 'Image wrapper must render');
    assert.ok(img, '<img> element must render inside wrapper');
    assert.equal(img.getAttribute('src'), 'data:image/svg+xml;base64,PLACEHOLDER_INIT');

    // Simulate selecting Product 1 with an uploaded image
    renderer.handleUIUpdate({
        101: {
            src: 'http://localhost/files/uploads/images/product-1.png',
            alt: 'Product 1',
            caption: 'Cover photo',
        },
    });

    assert.equal(img.getAttribute('src'), 'http://localhost/files/uploads/images/product-1.png');
    assert.equal(img.alt, 'Product 1');
    assert.equal(wrapper.querySelector('.ui-image-caption')?.textContent, 'Cover photo');

    // Simulate switching to Product 3 (no image -> placeholder SVG, caption cleared)
    renderer.handleUIUpdate({
        101: {
            src: 'data:image/svg+xml;base64,PLACEHOLDER_P3',
            caption: null,
        },
    });

    assert.equal(img.getAttribute('src'), 'data:image/svg+xml;base64,PLACEHOLDER_P3');
    assert.equal(wrapper.querySelector('.ui-image-caption'), null);
});

test('UploaderComponent resets pending uploads and restores dropzone on reset_version diff and handles 404 delete', async () => {
    let deleteCalls = 0;
    const dom = createDomEnvironment(async (url, opts) => {
        if (opts?.method === 'DELETE') {
            deleteCalls++;
            return {
                ok: false,
                status: 404,
                headers: { get: () => 'application/json' },
                json: async () => ({ success: false, message: 'File not found' }),
            };
        }
        return {
            ok: true,
            status: 200,
            headers: { get: () => 'application/json' },
            json: async () => ({
                success: true,
                data: {
                    temp_id: 'temp-uuid-123',
                    original_filename: 'photo.png',
                    size: 1024,
                    type: 'image',
                },
            }),
        };
    });

    const { document, UIRenderer } = dom.window;
    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        200: {
            type: 'container',
            parent: 'main',
            name: 'cnt_media_image',
            _order: 1,
        },
        201: {
            type: 'uploader',
            parent: 200,
            name: 'upl_image',
            label: 'Upload image',
            allowed_types: ['image/*'],
            max_files: 1,
            multiple: false,
            max_size: 5,
            aspect_ratio: '1:1',
            size_level: 2,
            existing_file: null,
            reset_version: 0,
            _order: 1,
        },
    });

    const uploader = renderer.components.get('201');
    assert.ok(uploader, 'UploaderComponent must be registered');

    const hiddenInput = document.querySelector('input[name="upl_image_temp_ids"]');
    const dropzoneContent = document.querySelector('[data-component-id="201"] .ui-uploader-dropzone-content');
    const fileList = document.querySelector('[data-uploader-list="201"]');
    assert.ok(hiddenInput);
    assert.ok(dropzoneContent);
    assert.ok(fileList);

    // Simulate an uploaded file in single-image mode
    const fakeFile = new dom.window.File(['pngdata'], 'photo.png', { type: 'image/png' });
    await uploader.uploadFile(fakeFile);

    assert.equal(uploader.uploadedFiles.length, 1);
    assert.equal(hiddenInput.value, '["temp-uuid-123"]');
    assert.equal(dropzoneContent.style.display, 'none');
    assert.equal(fileList.children.length, 1);

    // Backend confirms upload and emits reset_version diff (even though existing_file stays null)
    renderer.handleUIUpdate({
        201: {
            reset_version: 1,
        },
    });

    assert.equal(uploader.uploadedFiles.length, 0);
    assert.equal(hiddenInput.value, '[]');
    assert.equal(fileList.children.length, 0);
    assert.equal(dropzoneContent.style.display, '');

    // Upload again and verify clicking remove on an already-confirmed (404) file still cleans up DOM & state
    await uploader.uploadFile(fakeFile);
    assert.equal(uploader.uploadedFiles.length, 1);
    const itemEl = fileList.querySelector('[data-temp-id="temp-uuid-123"]');
    assert.ok(itemEl);

    await uploader.removeFile('temp-uuid-123', itemEl);
    assert.equal(deleteCalls, 1);
    assert.equal(uploader.uploadedFiles.length, 0);
    assert.equal(hiddenInput.value, '[]');
    assert.equal(dropzoneContent.style.display, '');
});

test('UsimSelectComponent renders and clears inline error_message and error border on UIRenderer diffs', () => {
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        300: {
            type: 'container',
            parent: 'main',
            name: 'cnt_form',
            _order: 1,
        },
        301: {
            type: 'select',
            parent: 300,
            name: 'sel_category_id',
            label: 'Category',
            placeholder: 'Select Category...',
            required: true,
            options: [{ value: '1', label: 'Audio' }],
            value: '',
            _order: 1,
        },
    });

    const group = document.querySelector('[data-component-id="301"]');
    const select = group?.querySelector('select.ui-select');
    assert.ok(group && select);
    assert.equal(select.classList.contains('ui-select-error'), false);
    assert.equal(group.querySelector('.ui-select-error-message'), null);

    // Backend validation rejects empty category
    renderer.handleUIUpdate({
        301: {
            error_message: 'The Category field is required.',
        },
    });

    assert.equal(select.classList.contains('ui-select-error'), true);
    assert.equal(select.getAttribute('aria-invalid'), 'true');
    assert.equal(group.querySelector('.ui-select-error-message')?.textContent, 'The Category field is required.');

    // Backend clears validation error
    renderer.handleUIUpdate({
        301: {
            error_message: null,
        },
    });

    assert.equal(select.classList.contains('ui-select-error'), false);
    assert.equal(select.getAttribute('aria-invalid'), null);
    assert.equal(group.querySelector('.ui-select-error-message'), null);
});

test('ImageCropEditor aligns exported MIME type and filename extension for SVG, PNG, WebP, and JPEG inputs', () => {
    const dom = createDomEnvironment();
    const cropScript = fs.readFileSync(
        path.resolve('packages/idei/usim/resources/assets/js/components/image-crop-editor/index.js'),
        'utf8'
    );
    const scriptEl = dom.window.document.createElement('script');
    scriptEl.textContent = cropScript;
    dom.window.document.head.appendChild(scriptEl);

    const proto = dom.window.eval('ImageCropEditor.prototype');

    const svgFmt = proto._resolveOutputFormat.call({ imageFile: { name: 'logo.svg', type: 'image/svg+xml' } });
    assert.equal(svgFmt.mimeType, 'image/png');
    assert.equal(svgFmt.extension, 'png');
    assert.equal(proto._buildOutputFilename('logo.svg', svgFmt.extension), 'logo.png');

    const webpFmt = proto._resolveOutputFormat.call({ imageFile: { name: 'photo.webp', type: 'image/webp' } });
    assert.equal(webpFmt.mimeType, 'image/webp');
    assert.equal(webpFmt.extension, 'webp');
    assert.equal(proto._buildOutputFilename('photo.webp', webpFmt.extension), 'photo.webp');

    const jpgFmt = proto._resolveOutputFormat.call({ imageFile: { name: 'camera.jpeg', type: 'image/jpeg' } });
    assert.equal(jpgFmt.mimeType, 'image/jpeg');
    assert.equal(jpgFmt.extension, 'jpg');
    assert.equal(proto._buildOutputFilename('camera.jpeg', jpgFmt.extension), 'camera.jpg');
});

test('UploaderComponent renders existing_file with remove button, dispatches remove_action without opening file picker or adding hidden inputs, and supports free vs 16:9 aspect modes', () => {
    const dispatchedEvents = [];
    const dom = createDomEnvironment();
    const { document, UIRenderer } = dom.window;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        400: {
            type: 'container',
            parent: 'main',
            name: 'cnt_detail_form',
            _order: 1,
        },
        401: {
            type: 'uploader',
            parent: 400,
            name: 'upl_banner',
            label: 'Banner',
            remove_action: 'clear_media',
            allowed_types: ['image/*'],
            max_files: 1,
            multiple: false,
            max_size: 5,
            aspect_ratio: '16:9',
            size_level: 3,
            existing_file: 'http://localhost/files/uploads/images/banner-16-9.webp',
            reset_version: 0,
            _order: 1,
        },
        402: {
            type: 'uploader',
            parent: 400,
            name: 'upl_free',
            label: 'Free Image',
            remove_action: 'clear_media',
            allowed_types: ['image/*'],
            max_files: 1,
            multiple: false,
            max_size: 5,
            aspect_ratio: null,
            size_level: 2,
            existing_file: null,
            reset_version: 0,
            _order: 2,
        },
    });

    const bannerUploader = renderer.components.get('401');
    const freeUploader = renderer.components.get('402');
    assert.ok(bannerUploader && freeUploader);

    const bannerDropzone = document.querySelector('[data-component-id="401"] .ui-uploader-dropzone');
    const freeDropzone = document.querySelector('[data-component-id="402"] .ui-uploader-dropzone');
    assert.equal(bannerDropzone.classList.contains('ui-uploader-fixed-aspect'), true);
    assert.equal(bannerDropzone.style.width, '256px');
    assert.equal(bannerDropzone.style.height, '144px');
    assert.equal(freeDropzone.classList.contains('ui-uploader-free-aspect'), true);
    assert.equal(freeDropzone.style.width, '');

    // Protocol purity: only standard temp_ids hidden inputs exist
    const hiddenInputs = document.querySelectorAll('input[type="hidden"]');
    assert.equal(hiddenInputs.length, 2);

    let filePickerClicked = false;
    const fileInput = bannerDropzone.querySelector('input.ui-uploader-input');
    fileInput.addEventListener('click', () => {
        filePickerClicked = true;
    });
    bannerUploader.sendEventToBackend = (eventType, action, params) => {
        dispatchedEvents.push({ eventType, action, params });
    };

    const existingImg = bannerDropzone.querySelector('.ui-uploader-file-existing img');
    const removeBtn = bannerDropzone.querySelector('.ui-uploader-file-existing .ui-uploader-remove');
    assert.ok(existingImg, 'Existing image preview must render');
    assert.equal(existingImg.getAttribute('src'), 'http://localhost/files/uploads/images/banner-16-9.webp');
    assert.ok(removeBtn, 'Remove button (×) must render on existing image');

    removeBtn.click();

    assert.equal(filePickerClicked, false, 'Clicking × must not open the native file dialog');
    assert.equal(dispatchedEvents.length, 1);
    assert.equal(dispatchedEvents[0].eventType, 'click');
    assert.equal(dispatchedEvents[0].action, 'clear_media');
    assert.equal(dispatchedEvents[0].params?.component, 'upl_banner');

    // Simulate server diff emitted by `$this->upl_banner->clear()`
    renderer.handleUIUpdate({
        401: {
            existing_file: null,
            reset_version: 1,
        },
    });

    assert.equal(bannerDropzone.querySelector('.ui-uploader-file-existing'), null);
    const dropzoneContent = bannerDropzone.querySelector('.ui-uploader-dropzone-content');
    assert.equal(dropzoneContent.style.display, '');
});

test('UploaderComponent minimized mode renders compact thumbnail button, opens standalone JS overlay, and syncs previews across uploads and diffs', async () => {
    const dom = createDomEnvironment(async (url, options) => {
        if (String(url).includes('/api/upload/temporary') && options?.method === 'POST') {
            return {
                ok: true,
                status: 200,
                headers: { get: () => 'application/json' },
                json: async () => ({
                    success: true,
                    data: {
                        temp_id: 'temp-min-001',
                        filename: 'avatar-new.png',
                    },
                }),
            };
        }

        return {
            ok: true,
            status: 200,
            headers: { get: () => 'application/json' },
            json: async () => ({ success: true, data: {} }),
        };
    });

    const { document, UIRenderer, KeyboardEvent, File } = dom.window;
    const renderer = new UIRenderer();

    renderer.handleUIUpdate({
        500: {
            type: 'container',
            parent: 'main',
            name: 'cnt_detail_form',
            _order: 1,
        },
        501: {
            type: 'uploader',
            parent: 500,
            name: 'upl_profile_image',
            label: 'Profile image',
            allowed_types: ['image/*'],
            accept: 'image/*',
            max_files: 1,
            multiple: false,
            max_size: 5,
            aspect_ratio: '1:1',
            size_level: 2,
            minimized: true,
            remove_action: 'clear_media',
            existing_file: 'http://localhost/files/uploads/images/avatar-1.png',
            reset_version: 0,
            _order: 1,
        },
    });

    const group = document.querySelector('[data-component-id="501"]');
    assert.ok(group?.classList.contains('ui-uploader-minimized'), 'Minimized class must be applied');
    assert.equal(group.querySelector('.ui-uploader-dropzone'), null, 'Inline dropzone must not mount inside form when minimized');

    const trigger = group.querySelector('.ui-uploader-minimized-trigger');
    assert.ok(trigger, 'Compact minimized trigger button must render');
    assert.equal(trigger.style.width, '42px');
    assert.equal(trigger.style.height, '42px');
    assert.equal(
        trigger.querySelector('img.ui-uploader-minimized-thumb')?.getAttribute('src'),
        'http://localhost/files/uploads/images/avatar-1.png'
    );

    // Hidden temp_ids input stays inside the form container for Save context collection
    const hiddenInput = group.querySelector('input[type="hidden"][name="upl_profile_image_temp_ids"]');
    assert.ok(hiddenInput, 'Hidden temp_ids input must stay inside the form container');
    assert.equal(hiddenInput.value, '[]');

    // Overlay is not in DOM until user clicks trigger
    assert.equal(document.querySelector('.ui-uploader-overlay'), null);

    // Clicking trigger opens standalone JS overlay with full dropzone inside
    trigger.click();
    const overlay = document.querySelector('.ui-uploader-overlay');
    assert.ok(overlay?.classList.contains('is-open'), 'Overlay must open on click');
    assert.equal(trigger.getAttribute('aria-expanded'), 'true');
    assert.equal(overlay.querySelector('.ui-uploader-overlay-title')?.textContent, 'Profile image');

    const dropzone = overlay.querySelector('.ui-uploader-dropzone');
    assert.ok(dropzone, 'Full dropzone must render inside JS overlay');
    assert.equal(dropzone.style.width, '192px');
    assert.equal(dropzone.style.height, '192px');
    assert.equal(
        dropzone.querySelector('.ui-uploader-file-existing img')?.getAttribute('src'),
        'http://localhost/files/uploads/images/avatar-1.png'
    );

    // Overlay renders footer with Cancel and Confirm buttons
    const cancelBtn = overlay.querySelector('.ui-uploader-overlay-footer .ui-uploader-overlay-cancel');
    const confirmBtn = overlay.querySelector('.ui-uploader-overlay-footer .ui-uploader-overlay-confirm');
    assert.ok(cancelBtn, 'Overlay footer must render Cancel button');
    assert.ok(confirmBtn, 'Overlay footer must render Confirm button');

    // Uploading a new file updates temp_ids in form AND updates minimized trigger thumbnail
    const uploaderInstance = renderer.components.get('501');
    const newImage = new File(['fake-png-bytes'], 'avatar-new.png', { type: 'image/png' });
    await uploaderInstance.uploadFile(newImage);

    assert.equal(hiddenInput.value, '["temp-min-001"]');
    assert.equal(
        trigger.querySelector('img.ui-uploader-minimized-thumb')?.getAttribute('src'),
        'blob:http://localhost/fake-preview'
    );

    // Clicking Confirm keeps temp_ids and closes the overlay
    confirmBtn.click();
    assert.equal(document.querySelector('.ui-uploader-overlay'), null);
    assert.equal(trigger.getAttribute('aria-expanded'), 'false');
    assert.equal(hiddenInput.value, '["temp-min-001"]');

    // Server diff clearing existing_file while overlay is closed updates trigger to placeholder SVG
    renderer.handleUIUpdate({
        501: {
            existing_file: null,
            reset_version: 1,
        },
    });
    assert.equal(hiddenInput.value, '[]');
    assert.equal(trigger.querySelector('img.ui-uploader-minimized-thumb'), null);
    assert.ok(trigger.querySelector('.ui-uploader-minimized-placeholder svg'), 'Placeholder SVG must show when empty');

    // Re-opening overlay and calling destroy() cleans up overlay from document.body
    trigger.click();
    assert.ok(document.querySelector('.ui-uploader-overlay'));
    uploaderInstance.destroy();
    assert.equal(document.querySelector('.ui-uploader-overlay'), null);
});

test('UploaderComponent minimized overlay cancels edits on Cancel, X, and Escape and defers pre-existing deletes', async () => {
    const fetchCalls = [];
    let uploadCounter = 0;
    const dom = createDomEnvironment(async (url, opts = {}) => {
        const method = opts.method || 'GET';
        fetchCalls.push({ url, method });
        if (url === '/api/upload/temporary' && method === 'POST') {
            uploadCounter++;
            return {
                ok: true,
                status: 200,
                headers: { get: () => 'application/json' },
                json: async () => ({
                    success: true,
                    data: {
                        temp_id: `temp-cancel-${uploadCounter}`,
                        original_filename: `photo-${uploadCounter}.png`,
                        size: 1024,
                        type: 'image/png',
                    },
                }),
            };
        }
        return {
            ok: true,
            status: 200,
            headers: { get: () => 'application/json' },
            json: async () => ({ success: true }),
        };
    });

    const { document, UIRenderer, File, KeyboardEvent } = dom.window;
    let blobSeq = 0;
    dom.window.URL.createObjectURL = () => `blob:http://localhost/preview-${++blobSeq}`;

    const renderer = new UIRenderer();
    renderer.handleUIUpdate({
        600: { type: 'container', parent: 'main', name: 'cnt_form', _order: 1 },
        601: {
            type: 'uploader',
            parent: 600,
            name: 'upl_photo',
            label: 'Photo',
            confirm_label: 'Confirmar',
            cancel_label: 'Cancelar',
            allowed_types: ['image/*'],
            accept: 'image/*',
            max_files: 1,
            multiple: false,
            max_size: 5,
            aspect_ratio: '1:1',
            size_level: 1,
            minimized: true,
            existing_file: 'http://localhost/files/uploads/images/initial.png',
            reset_version: 0,
            _order: 1,
        },
    });

    const group = document.querySelector('[data-component-id="601"]');
    const trigger = group.querySelector('.ui-uploader-minimized-trigger');
    const hiddenInput = group.querySelector('input[type="hidden"][name="upl_photo_temp_ids"]');
    const uploaderInstance = renderer.components.get('601');

    // 1. Open, upload, click Cancel -> DELETE sent, restored to initial existing_file
    trigger.click();
    let overlay = document.querySelector('.ui-uploader-overlay');
    assert.equal(overlay.querySelector('.ui-uploader-overlay-confirm')?.textContent, 'Confirmar');
    assert.equal(overlay.querySelector('.ui-uploader-overlay-cancel')?.textContent, 'Cancelar');

    await uploaderInstance.uploadFile(new File(['a'], 'a.png', { type: 'image/png' }));
    assert.equal(hiddenInput.value, '["temp-cancel-1"]');

    overlay.querySelector('.ui-uploader-overlay-cancel').click();
    await Promise.resolve();
    assert.equal(document.querySelector('.ui-uploader-overlay'), null);
    assert.equal(hiddenInput.value, '[]');
    assert.equal(
        trigger.querySelector('img.ui-uploader-minimized-thumb')?.getAttribute('src'),
        'http://localhost/files/uploads/images/initial.png'
    );
    assert.ok(fetchCalls.some((c) => c.method === 'DELETE' && c.url === '/api/upload/temporary/temp-cancel-1'));

    // 2. Open, upload, press top × -> DELETE sent, restored to initial existing_file
    trigger.click();
    overlay = document.querySelector('.ui-uploader-overlay');
    await uploaderInstance.uploadFile(new File(['b'], 'b.png', { type: 'image/png' }));
    assert.equal(hiddenInput.value, '["temp-cancel-2"]');

    overlay.querySelector('.ui-uploader-overlay-close').click();
    await Promise.resolve();
    assert.equal(hiddenInput.value, '[]');
    assert.ok(fetchCalls.some((c) => c.method === 'DELETE' && c.url === '/api/upload/temporary/temp-cancel-2'));

    // 3. Open, upload, confirm -> temp-cancel-3 kept. Then reopen, remove it, cancel -> restored WITHOUT DELETE
    trigger.click();
    overlay = document.querySelector('.ui-uploader-overlay');
    await uploaderInstance.uploadFile(new File(['c'], 'c.png', { type: 'image/png' }));
    overlay.querySelector('.ui-uploader-overlay-confirm').click();
    assert.equal(hiddenInput.value, '["temp-cancel-3"]');

    fetchCalls.length = 0;
    trigger.click();
    overlay = document.querySelector('.ui-uploader-overlay');
    const removeBtn = overlay.querySelector('.ui-uploader-remove');
    assert.ok(removeBtn, 'Uploaded file must have remove button');
    removeBtn.click();
    assert.equal(hiddenInput.value, '[]');
    assert.equal(fetchCalls.filter((c) => c.method === 'DELETE').length, 0, 'Pre-existing delete must be deferred');

    // Escape cancels and restores temp-cancel-3 without firing DELETE
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await Promise.resolve();
    assert.equal(hiddenInput.value, '["temp-cancel-3"]');
    assert.equal(fetchCalls.filter((c) => c.method === 'DELETE').length, 0);

    // 4. Reopen, remove temp-cancel-3, click Confirm -> DELETE IS sent now
    trigger.click();
    overlay = document.querySelector('.ui-uploader-overlay');
    overlay.querySelector('.ui-uploader-remove').click();
    overlay.querySelector('.ui-uploader-overlay-confirm').click();
    await Promise.resolve();
    assert.equal(hiddenInput.value, '[]');
    assert.ok(fetchCalls.some((c) => c.method === 'DELETE' && c.url === '/api/upload/temporary/temp-cancel-3'));
});
