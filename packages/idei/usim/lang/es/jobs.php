<?php

return [
    'status' => [
        'queued' => 'En cola',
        'running' => 'En curso',
        'completed' => 'Completado',
        'failed' => 'Falló',
        'cancelled' => 'Cancelado',
    ],

    'columns' => [
        'status' => 'Estado del trabajo',
    ],

    'actions' => [
        'run' => 'Ejecutar tarea asíncrona',
        'notify_email' => 'Notificarme por email al finalizar',
        'retry' => 'Reintentar',
        'cancel' => 'Cancelar',
    ],

    'labels' => [
        'idle' => 'Sin tareas activas',
    ],

    'messages' => [
        'dispatched' => 'Tarea en segundo plano encolada.',
        'cancelled' => 'Tarea en segundo plano cancelada.',
        'retried' => 'Tarea en segundo plano reencolada.',
        'failed' => 'La tarea en segundo plano falló.',
    ],

    'mail' => [
        'completed_subject' => 'Tarea completada: :job',
        'failed_subject' => 'Tarea fallida: :job',
        'greeting' => '¡Hola!',
        'completed_body' => 'Tu tarea en segundo plano ":job" finalizó correctamente.',
        'failed_body' => 'Tu tarea en segundo plano ":job" falló antes de completarse.',
        'stage_detail' => 'Etapa: :stage',
        'error_detail' => 'Error: :error',
        'action_open' => 'Abrir pantalla',
    ],
];
