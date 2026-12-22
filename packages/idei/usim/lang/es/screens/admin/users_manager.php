<?php

return [
    'title' => 'Usuarios',
    'menu_title' => 'Usuarios',
    'menu_label' => 'Usuarios',
    'icon' => 'users',

    'labels' => [
        'master_title' => 'Usuarios',
        'empty_title' => 'Ningún usuario seleccionado',
        'empty_description' => 'Selecciona un usuario en el panel izquierdo para ver o editar su perfil, o genera una invitación para un nuevo usuario.',
        'lobby_banner' => '⚠️ Aprobación pendiente: este usuario se encuentra en Espera (Lobby) aguardando asignación a una unidad.',
    ],

    'actions' => [
        'new' => 'Invitar',
        'refresh' => 'Actualizar',
        'empty_create' => 'Invitar nuevo usuario',
        'create' => 'Generar código de invitación',
        'generate_invitation' => 'Generar código de invitación',
        'revoke_invitation' => 'Revocar código',
        'save' => 'Guardar cambios',
        'cancel' => 'Restablecer',
        'delete' => 'Eliminar',
        'approve_in_unit' => 'Aprobar en :unit',
        'approve_simple' => 'Aprobar usuario',
    ],

    'detail' => [
        'empty_heading' => 'Gestión de Usuarios',
        'creating_heading' => 'Invitar nuevo usuario',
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
        'pending_invitations' => [
            'label' => 'Invitaciones pendientes activas',
            'placeholder' => 'No hay invitaciones pendientes en esta unidad',
        ],
        'invitation_label' => [
            'label' => 'Referencia de invitación (opcional)',
            'placeholder' => 'Ej: Para Juan Pérez - Área Sistemas',
        ],
        'invitation_code' => [
            'label' => 'Código de invitación generado (comparte este código con el usuario)',
        ],
        'profile_image' => [
            'label' => 'Imagen de perfil',
        ],
        'name' => [
            'label' => 'Nombre completo',
            'placeholder' => 'Ej: María Pérez',
        ],
        'username' => [
            'label' => 'Nombre de usuario',
            'placeholder' => '@usuario',
        ],
        'email' => [
            'label' => 'Correo electrónico',
            'placeholder' => 'Ej: maria@ejemplo.com',
        ],
        'roles' => [
            'label' => 'Roles asignados',
            'label_in_unit' => 'Roles en :unit',
        ],
        'send_reset_email' => [
            'label' => 'Enviar correo de restablecimiento de contraseña',
        ],
    ],

    'invitation' => [
        'hint' => 'Roles: :roles · Unidad: :unit · Vence: :expires. El usuario deberá ingresarlo en Registrarse y verificar su propio correo.',
    ],

    'status' => [
        'ready' => 'Selecciona un usuario para editar o haz clic en Invitar',
        'creating' => 'Generando invitación de usuario',
        'selected' => ':name · :email',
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
        'invitation_created' => 'Código de invitación generado: :code',
        'invitation_revoked' => 'Invitación revocada correctamente.',
        'invitation_not_found' => 'La invitación ya no existe o ya fue utilizada.',
        'refreshed' => 'Lista de usuarios actualizada.',
        'external_update' => 'Este usuario fue modificado externamente. Haz clic en Actualizar para cargar la última versión.',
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
    ],
];
