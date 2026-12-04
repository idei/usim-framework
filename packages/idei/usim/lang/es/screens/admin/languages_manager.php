<?php

return [
    'title' => 'Idiomas',
    'menu_title' => 'Idiomas',
    'menu_label' => 'Idiomas',
    'icon' => 'globe',

    'labels' => [
        'master_title' => 'Idiomas',
        'empty_title' => 'Ningún idioma seleccionado',
        'empty_description' => 'Selecciona un idioma del panel izquierdo para configurar su estado e idioma de respaldo, o registra uno nuevo.',
        'fallback_notice' => 'Este es el idioma de respaldo activo. Define otro idioma como respaldo antes de desactivar o eliminar este.',
    ],

    'actions' => [
        'new' => 'Nuevo',
        'empty_create' => 'Agregar idioma',
        'create' => 'Crear idioma',
        'save' => 'Guardar cambios',
        'cancel' => 'Restablecer',
        'delete' => 'Eliminar',
    ],

    'detail' => [
        'empty_heading' => 'Gestión de Idiomas',
        'creating_heading' => 'Nuevo idioma',
        'editing_heading' => 'Idioma: :item',
        'viewing_heading' => 'Idioma: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Buscar idiomas...',
            'empty_message' => 'No hay idiomas configurados',
            'no_results_message' => 'No se encontraron idiomas coincidentes',
        ],
    ],

    'fields' => [
        'code' => [
            'label' => 'Código ISO',
            'placeholder' => 'ej. en, es, pt_BR',
        ],
        'name' => [
            'label' => 'Nombre del sistema',
            'placeholder' => 'ej. Spanish',
        ],
        'native_name' => [
            'label' => 'Nombre nativo',
            'placeholder' => 'ej. Español',
        ],
        'is_active' => [
            'label' => 'Habilitado en selector de idioma y traducciones',
        ],
        'is_fallback' => [
            'label' => 'Idioma de respaldo predeterminado',
        ],
    ],

    'badges' => [
        'fallback' => 'Respaldo',
        'active' => 'Activo',
        'inactive' => 'Inactivo',
    ],

    'status' => [
        'ready' => 'Selecciona un idioma para configurarlo o agrega uno nuevo',
        'creating' => 'Registrando nuevo idioma',
        'selected' => ':name (:code) · :status',
    ],

    'confirm_delete' => [
        'title' => 'Eliminar idioma',
        'message' => '¿Estás seguro de que deseas eliminar el idioma ":item"?',
    ],

    'validation' => [
        'invalid_code' => 'Ingresa un código de idioma válido (ej. en, es, pt_BR).',
        'duplicate_code' => 'Ya existe un idioma con este código.',
        'required_name' => 'El nombre del idioma es obligatorio.',
    ],

    'messages' => [
        'created' => 'Idioma creado exitosamente.',
        'updated' => 'Idioma actualizado exitosamente.',
        'deleted' => 'Idioma eliminado exitosamente.',
        'changes_discarded' => 'Cambios descartados.',
        'not_found' => 'No se encontró el idioma solicitado.',
        'cannot_delete_fallback' => 'No se puede eliminar el idioma de respaldo activo.',
        'validation_error' => 'Revisa los campos marcados en el formulario.',
    ],
];
