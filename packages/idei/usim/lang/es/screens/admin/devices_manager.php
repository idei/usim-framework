<?php

return [
    'title' => 'Dispositivos',
    'menu_title' => 'Dispositivos',
    'menu_label' => 'Dispositivos',
    'icon' => 'monitor',

    'labels' => [
        'master_title' => 'Dispositivos',
        'empty_title' => 'Ningún dispositivo seleccionado',
        'empty_description' => 'Selecciona un dispositivo en el panel izquierdo para gestionar sus unidades, roles o vinculación, o registra uno nuevo.',
        'pairing_title' => 'Vinculación por PIN',
        'pairing_instruction' => 'Ingresa el PIN de 4 dígitos que aparece en la pantalla del dispositivo para vincularlo.',
        'api_key_title' => 'API Key para IoT',
    ],

    'scopes' => [
        'institutional' => 'Institucional / Compartido',
        'personal' => 'Personal (Asociado a Usuario)',
        'personal_short' => 'Personal',
    ],

    'provisioning_modes' => [
        'pairing' => 'Vinculación por PIN (Interactivo)',
        'api_key' => 'API Key (IoT Headless)',
    ],

    'actions' => [
        'new' => 'Nuevo',
        'empty_create' => 'Registrar nuevo dispositivo',
        'create' => 'Crear dispositivo',
        'save' => 'Guardar cambios',
        'cancel' => 'Restablecer',
        'delete' => 'Eliminar',
        'pair_device' => 'Vincular con PIN',
        'unpair' => 'Desvincular',
        'generate_api_key' => 'Generar API Key',
        'rotate_api_key' => 'Rotar API Key',
        'revoke_api_key' => 'Revocar API Key',
    ],

    'detail' => [
        'empty_heading' => 'Gestión de Dispositivos',
        'creating_heading' => 'Nuevo dispositivo',
        'editing_heading' => 'Editando: :item',
        'viewing_heading' => 'Dispositivo: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Buscar dispositivos...',
            'empty_message' => 'No hay dispositivos registrados',
            'no_results_message' => 'No se encontraron dispositivos',
        ],
    ],

    'fields' => [
        'name' => [
            'label' => 'Nombre del dispositivo',
            'placeholder' => 'Ej: Smart TV Sala Principal',
        ],
        'scope' => [
            'label' => 'Alcance del dispositivo',
        ],
        'provisioning_mode' => [
            'label' => 'Modo de aprovisionamiento',
        ],
        'owner_user' => [
            'label' => 'Usuario propietario',
            'placeholder' => 'Selecciona la persona dueña de este dispositivo',
        ],
        'units' => [
            'label' => 'Unidades asignadas',
        ],
        'roles' => [
            'label' => 'Roles del dispositivo',
        ],
        'pin' => [
            'label' => 'PIN de emparejamiento',
            'placeholder' => 'Ej: 4419',
        ],
    ],

    'status' => [
        'paired' => 'Vinculado',
        'unpaired' => 'Sin vincular',
        'paired_badge' => '✅ Vinculado',
        'unpaired_badge' => '⚠️ Sin vincular',
        'ready' => 'Selecciona un dispositivo para gestionar o registra uno nuevo',
        'creating' => 'Registrando nuevo dispositivo',
        'selected' => ':name · :status · :units',
        'api_key_active' => 'API Key activa con prefijo: :prefix… (almacenada hasheada)',
        'api_key_none' => 'Aún no se emitió una API Key para este dispositivo.',
    ],

    'confirm_delete' => [
        'title' => 'Eliminar dispositivo',
        'message' => '¿Estás seguro de que deseas eliminar el dispositivo ":item"?',
    ],

    'messages' => [
        'created' => 'Dispositivo creado exitosamente.',
        'updated' => 'Dispositivo actualizado exitosamente.',
        'deleted' => 'Dispositivo eliminado exitosamente.',
        'changes_discarded' => 'Se restablecieron los valores originales.',
        'not_found' => 'Dispositivo no encontrado.',
        'validation_error' => 'Revisa los campos marcados antes de continuar.',
        'pin_length_error' => 'El PIN debe tener exactamente 4 dígitos.',
        'invalid_pin' => 'El PIN ingresado es incorrecto, expiró o no está esperando vinculación.',
        'paired_success' => '¡El dispositivo ha sido vinculado exitosamente!',
        'unpaired' => 'Dispositivo desvinculado exitosamente.',
        'cannot_delete_paired' => 'Desvincula el dispositivo antes de eliminarlo.',
        'api_key_generated' => 'API Key IoT generada exitosamente.',
        'api_key_generated_once' => 'Copia esta API Key ahora (solo se muestra una vez): :key',
        'api_key_revoked' => 'API Key IoT revocada exitosamente.',
    ],

    'unit_institutional' => '🏛️ Institucional (Todos)',

    'table' => [
        'name' => 'Dispositivo',
        'status' => 'Estado',
        'units' => 'Unidades',
        'roles' => 'Roles',
        'updated_at' => 'Actualizado',
    ],

    'modal' => [
        'edit_title' => 'Gestionar Dispositivo',
        'create_title' => 'Nuevo Dispositivo',
        'pairing_title' => 'Vincular Dispositivo',
        'select_device' => 'Seleccionar Dispositivo',
        'update_button' => 'Actualizar',
        'add_button' => 'Nuevo Dispositivo',
        'no_devices_available' => 'No hay dispositivos registrados',
    ],
];
