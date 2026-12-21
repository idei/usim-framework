<?php

return [
    'menu_title' => 'Registrarse',
    'icon' => '📝',
    'title' => 'Crear Cuenta',
    'description' => 'Completa tus datos para registrarte',
    'name' => [
        'label' => 'Nombre',
        'placeholder' => 'Ingresa tu nombre',
    ],
    'photo' => [
        'label' => 'Foto',
    ],
    'username' => [
        'label' => 'Nombre de usuario',
        'placeholder' => 'Ej. juan_perez',
        'taken' => 'Este nombre de usuario ya está en uso.',
    ],
    'email' => [
        'label' => 'Correo',
        'placeholder' => 'Ingresa tu correo',
    ],
    'password' => [
        'label' => 'Contraseña',
        'placeholder' => 'Ingresa tu contraseña',
    ],
    'confirm_password' => [
        'label' => 'Confirmar contraseña',
        'placeholder' => 'Confirma tu contraseña',
    ],
    'invitation' => [
        'toggle' => '¿Tienes un código de invitación?',
        'label' => 'Código de invitación',
        'placeholder' => 'Ej: INV-7K2M-9X4P',
        'apply' => 'Aplicar',
        'applied' => 'Invitación válida · Roles: :roles · Unidad: :unit',
        'invalid' => 'El código de invitación es inválido o ya expiró.',
    ],
    'accept_terms' => 'Acepto los términos y condiciones',
    'read_terms' => 'Leer términos y condiciones',
    'actions' => [
        'submit' => 'Registrarse',
        'cancel' => 'Cancelar',
        'login' => '¿Ya tienes una cuenta? Inicia sesión',
    ],
    'email_already_registered' => 'Este correo electrónico ya está registrado.',
    'terms_required' => 'Debes aceptar los términos y condiciones para registrarte.',
    'validation_errors' => 'Por favor corrige los errores en el formulario.',
    'success' => 'Usuario registrado exitosamente.',
];
