<?php

return [
    'menu_title' => 'Profile',
    'icon' => '👤',
    'unauthenticated' => 'Debes iniciar sesión para ver tu perfil.',
    'actions' => [
        'change_email' => 'Cambiar email',
        'change_password' => 'Cambiar Contraseña',
        'personal_devices' => 'Mis Dispositivos Personales',
        'save' => 'Guardar Cambios',
    ],
    'change_email' => [
        'title' => 'Cambiar dirección de correo',
        'current_password_label' => 'Contraseña actual',
        'current_password_placeholder' => 'Ingresa tu contraseña actual',
        'new_email_label' => 'Nuevo correo electrónico',
        'new_email_placeholder' => 'Ingresa tu nuevo correo',
        'confirm' => 'Confirmar cambio',
        'cancel' => 'Cancelar',
        'success' => 'Correo electrónico actualizado correctamente.',
        'errors' => [
            'invalid_password' => 'La contraseña actual es incorrecta.',
            'same_email' => 'El nuevo correo debe ser diferente al actual.',
            'email_taken' => 'Este correo electrónico ya está en uso por otra cuenta.',
        ],
    ],
    'change_password' => [
        'title' => 'Cambiar contraseña',
        'current_password_label' => 'Contraseña actual',
        'current_password_placeholder' => 'Ingresa tu contraseña actual',
        'new_password_label' => 'Nueva contraseña',
        'new_password_placeholder' => 'Mínimo 8 caracteres',
        'confirm_password_label' => 'Repetir nueva contraseña',
        'confirm_password_placeholder' => 'Repite tu nueva contraseña',
        'confirm' => 'Actualizar contraseña',
        'cancel' => 'Cancelar',
        'success' => 'Contraseña actualizada correctamente.',
        'errors' => [
            'invalid_current' => 'La contraseña actual es incorrecta.',
            'min_length' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'same_password' => 'La nueva contraseña debe ser diferente a la actual.',
            'mismatch' => 'Las contraseñas nuevas no coinciden.',
        ],
    ],
    'change_password_button' => '🔒 Cambiar Contraseña',
    'email' => [
        'label' => 'Correo',
    ],
    'email_label' => 'Correo',
    'name' => [
        'label' => 'Nombre Completo',
        'placeholder' => 'Tu nombre completo',
    ],
    'username' => [
        'label' => 'Nombre de usuario',
        'placeholder' => 'Ej. juan_perez',
    ],
    'name_label' => 'Nombre Completo',
    'name_placeholder' => 'Tu nombre completo',
    'photo' => [
        'label' => 'Foto de Perfil',
    ],
    'photo_label' => 'Foto de Perfil',
    'save_button' => '💾 Guardar Cambios',
    'save_error' => 'Error al guardar el perfil: :error',
    'save_success' => 'Perfil actualizado',
    'section_title' => '👤 Configuración de Perfil',
    'title' => 'Mi Perfil',
    'toast' => [
        'save_error' => 'Error al guardar el perfil: :message',
        'unauthenticated' => 'Debes iniciar sesión para realizar esta acción.',
        'updated' => 'Perfil actualizado',
    ],
    'validation' => [
        'name_required' => 'El nombre es requerido',
    ],
];
