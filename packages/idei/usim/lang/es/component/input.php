<?php

return [
    'verification' => [
        'verify_button' => 'Verificar',
        'resend_button' => 'Reenviar',
        'resend_countdown' => 'Reenviar (:seconds s)',
        'sending' => 'Enviando...',
        'confirm_button' => 'Confirmar',
        'confirming' => 'Validando...',
        'change_button' => 'Cambiar',
        'verified_badge' => 'Verificado',
        'code_placeholder' => 'Código de :length dígitos',
        'pending_hint' => 'Verificá tu email para poder enviar el formulario.',
        'code_sent' => 'Te enviamos un código de verificación a :email. Expira en :minutes minutos.',
        'verified_success' => 'Email verificado correctamente.',
        'errors' => [
            'invalid_email' => 'Ingresa una dirección de email válida.',
            'cooldown' => 'Espera :seconds segundos antes de solicitar un nuevo código.',
            'code_required' => 'Ingresa el código de verificación.',
            'code_expired' => 'El código expiró o no existe. Solicita uno nuevo.',
            'code_invalid' => 'Código incorrecto. Te quedan :remaining intentos.',
            'too_many_attempts' => 'Superaste el máximo de intentos. Solicita un nuevo código.',
            'not_verified' => 'Debes verificar tu dirección de email antes de continuar.',
            'send_failed' => 'No se pudo enviar el código de verificación. Intenta nuevamente.',
        ],
    ],
];
