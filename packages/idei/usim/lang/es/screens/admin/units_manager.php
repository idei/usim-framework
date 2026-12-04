<?php

return [
    'title' => 'Unidades',
    'menu_title' => 'Unidades',
    'menu_label' => 'Unidades',
    'icon' => 'layout-grid',

    'labels' => [
        'master_title' => 'Unidades',
        'empty_title' => 'Ninguna unidad seleccionada',
        'empty_description' => 'Selecciona una unidad organizacional en el panel izquierdo para editar su jerarquía o crear una nueva.',
        'system_notice' => 'Esta es una unidad reservada del sistema. Las unidades del sistema no pueden modificarse ni eliminarse.',
    ],

    'actions' => [
        'new' => 'Nueva',
        'empty_create' => 'Agregar unidad',
        'create' => 'Crear unidad',
        'save' => 'Guardar cambios',
        'cancel' => 'Restablecer',
        'delete' => 'Eliminar',
    ],

    'detail' => [
        'empty_heading' => 'Unidades Organizacionales',
        'creating_heading' => 'Nueva unidad',
        'editing_heading' => 'Unidad: :item',
        'viewing_heading' => 'Unidad: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Buscar unidades...',
            'empty_message' => 'No hay unidades configuradas',
            'no_results_message' => 'No se encontraron unidades',
        ],
    ],

    'fields' => [
        'slug' => [
            'label' => 'Identificador (Slug)',
            'placeholder' => 'ej. ingenieria, sede_norte',
        ],
        'type' => [
            'label' => 'Tipo de unidad',
            'placeholder' => 'ej. department, institute, team',
        ],
        'parent' => [
            'label' => 'Unidad padre',
            'placeholder' => 'Unidad raíz (sin padre)',
        ],
    ],

    'badges' => [
        'system' => 'Sistema',
        'operational' => 'Operativa',
    ],

    'status' => [
        'ready' => 'Selecciona una unidad organizacional o registra una nueva',
        'creating' => 'Registrando nueva unidad organizacional',
        'selected' => ':name (:slug) · :type',
    ],

    'confirm_delete' => [
        'title' => 'Eliminar unidad organizacional',
        'message' => '¿Seguro que deseas eliminar la unidad ":item"? Las subunidades pasarán al nivel raíz.',
    ],

    'validation' => [
        'invalid_slug' => 'Ingresa un slug válido (2 a 64 letras, números, guiones bajos o medios).',
        'duplicate_slug' => 'Ya existe una unidad organizacional con este slug.',
        'invalid_parent' => 'Selecciona una unidad padre operativa válida sin ciclos jerárquicos.',
    ],

    'messages' => [
        'created' => 'Unidad organizacional creada exitosamente.',
        'updated' => 'Unidad organizacional actualizada exitosamente.',
        'deleted' => 'Unidad organizacional eliminada exitosamente.',
        'changes_discarded' => 'Se descartaron los cambios sin guardar.',
        'not_found' => 'No se encontró la unidad organizacional solicitada.',
        'cannot_delete_system' => 'Las unidades reservadas del sistema no pueden eliminarse.',
        'validation_error' => 'Por favor revisa los campos resaltados.',
    ],
];
