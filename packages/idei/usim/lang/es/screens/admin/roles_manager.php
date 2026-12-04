<?php

return [
    'title' => 'Roles',
    'menu_title' => 'Roles',
    'menu_label' => 'Roles',
    'icon' => 'shield-check',

    'labels' => [
        'master_title' => 'Roles',
        'empty_title' => 'Ningún rol seleccionado',
        'empty_description' => 'Selecciona un rol en el panel izquierdo para revisar y asignar sus permisos.',
        'no_description' => 'Sin descripción disponible para este rol.',
        'home_screen' => 'Pantalla de inicio: :screen',
        'guard' => 'Guard: :guard',
        'priority' => 'Prioridad #:priority',
    ],

    'actions' => [
        'save' => 'Guardar permisos',
        'cancel' => 'Restablecer',
    ],

    'detail' => [
        'empty_heading' => 'Roles y Permisos',
        'creating_heading' => 'Nuevo rol',
        'editing_heading' => 'Rol: :item',
        'viewing_heading' => 'Rol: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Buscar roles...',
            'empty_message' => 'No hay roles disponibles',
            'no_results_message' => 'No se encontraron roles',
        ],
        'permissions' => [
            'title' => 'Permisos del rol',
            'search_placeholder' => 'Filtrar permisos...',
            'empty_message' => 'No hay permisos disponibles para este guard',
            'no_results_message' => 'No se encontraron permisos',
        ],
    ],

    'status' => [
        'ready' => 'Selecciona un rol para gestionar sus permisos',
        'selected' => ':role (:guard) · :count permiso(s) seleccionado(s)',
    ],

    'validation' => [
        'invalid_name' => 'Ingresa un identificador de rol válido (2 a 64 caracteres alfanuméricos).',
        'duplicate_name' => 'Ya existe un rol con este identificador para el guard seleccionado.',
    ],

    'messages' => [
        'created' => 'Rol creado exitosamente.',
        'updated' => 'Permisos del rol guardados exitosamente.',
        'deleted' => 'Rol eliminado exitosamente.',
        'changes_discarded' => 'Se restablecieron los permisos originales del rol.',
        'not_found' => 'El rol solicitado ya no existe.',
        'cannot_delete_system' => 'Los roles base del sistema no pueden eliminarse.',
        'validation_error' => 'Por favor revisa los campos del rol.',
    ],

    'table' => [
        'name' => 'Rol',
        'guard' => 'Guard',
        'home_screen' => 'Inicio',
        'priority' => 'Prioridad',
        'permission_name' => 'Permisos del rol',
        'permission_description' => 'Descripción',
    ],
];
