<?php

return [
    'title' => 'Usuarios',
    'menu_title' => 'Usuarios',
    'menu_label' => 'Usuarios',
    'icon' => 'users',

    'labels' => [
        'master_title' => 'Usuarios',
        'empty_title' => 'Ningún usuario seleccionado',
        'empty_description' => 'Selecciona un usuario en el panel izquierdo para ver o editar su perfil, o crea uno nuevo.',
        'lobby_banner' => '⚠️ Aprobación pendiente: este usuario se encuentra en Espera (Lobby) aguardando asignación a una unidad.',
    ],

    'actions' => [
        'new' => 'Nuevo',
        'empty_create' => 'Crear nuevo usuario',
        'create' => 'Crear usuario',
        'save' => 'Guardar cambios',
        'cancel' => 'Restablecer',
        'delete' => 'Eliminar',
        'approve_in_unit' => 'Aprobar en :unit',
        'approve_simple' => 'Aprobar usuario',
    ],

    'detail' => [
        'empty_heading' => 'Gestión de Usuarios',
        'creating_heading' => 'Nuevo usuario',
        'editing_heading' => 'Editando: :item',
        'viewing_heading' => 'Usuario: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Buscar usuarios...',
            'empty_message' => 'No hay usuarios disponibles',
            'no_results_message' => 'No se encontraron usuarios',
        ],
    ],

    'fields' => [
        'other_units' => [
            'label' => 'Otras membresías',
            'placeholder' => 'Sin otras membresías',
        ],
        'profile_image' => [
            'label' => 'Imagen de perfil',
        ],
        'name' => [
            'label' => 'Nombre completo',
            'placeholder' => 'Ej: María Pérez',
        ],
        'email' => [
            'label' => 'Correo electrónico',
            'placeholder' => 'Ej: maria@ejemplo.com',
        ],
        'password' => [
            'label' => 'Contraseña',
            'placeholder' => 'Mínimo 8 caracteres',
        ],
        'password_confirmation' => [
            'label' => 'Confirmar contraseña',
            'placeholder' => 'Repite la contraseña',
        ],
        'roles' => [
            'label' => 'Roles asignados',
            'label_in_unit' => 'Roles en :unit',
        ],
        'send_reset_email' => [
            'label' => 'Enviar correo de restablecimiento de contraseña',
        ],
        'send_verification_email' => [
            'label' => 'Enviar correo de verificación',
        ],
    ],

    'status' => [
        'ready' => 'Selecciona un usuario para editar o haz clic en Nuevo',
        'creating' => 'Creando nuevo usuario',
        'selected' => ':name · :status',
        'verified' => 'Correo verificado',
        'unverified' => 'Correo sin verificar',
        'unit' => 'Unidad: :unit',
    ],

    'confirm_delete' => [
        'title' => 'Eliminar usuario',
        'message' => '¿Seguro que deseas eliminar a ":item"? Esta acción no se puede deshacer.',
    ],

    'messages' => [
        'created' => 'Usuario creado exitosamente.',
        'updated' => 'Usuario actualizado exitosamente.',
        'deleted' => 'Usuario eliminado exitosamente.',
        'changes_discarded' => 'Se restablecieron los valores originales.',
        'not_found' => 'El usuario solicitado ya no existe.',
        'validation_error' => 'Revisa los campos marcados antes de continuar.',
    ],

    'table' => [
        'email' => 'Correo',
        'name' => 'Nombre',
        'roles' => 'Rol',
        'units' => 'Unidades',
        'permission' => 'Permisos',
        'updated' => 'Actualizado',
        'email_verified' => 'Verificado',
    ],
];
