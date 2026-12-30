<?php

return [
    'title' => 'Logs de la Aplicación',
    'close' => 'Cerrar',
    'labels' => [
        'file' => 'Archivo de log',
        'level' => 'Nivel',
        'lines' => 'Últimas líneas',
        'interval' => 'Cada',
        'auto_refresh' => 'Auto',
    ],
    'levels' => [
        'all' => 'Todos los niveles',
        'error' => 'Error',
        'warning' => 'Advertencia',
        'notice' => 'Aviso',
        'info' => 'Info',
        'debug' => 'Debug',
    ],
    'intervals' => [
        '2' => '2s',
        '5' => '5s',
        '10' => '10s',
        '30' => '30s',
        '60' => '60s',
    ],
    'actions' => [
        'refresh' => 'Actualizar',
        'clear' => 'Limpiar log',
        'confirm_clear' => 'Sí, limpiar log',
        'cancel_clear' => 'Cancelar',
    ],
    'confirm' => [
        'clear_message' => 'Se vaciará el contenido de ":file" sin eliminar el archivo. ¿Continuar?',
    ],
    'messages' => [
        'no_files' => 'No se encontraron archivos .log en storage/logs.',
        'empty' => 'Este archivo de log no tiene entradas que coincidan con el filtro actual.',
        'cleared' => 'El log ":file" se limpió correctamente.',
        'clear_failed' => 'No se pudo limpiar el log ":file".',
        'select_file' => 'Selecciona primero un archivo de log.',
        'meta' => ':file · :size · :shown/:matched líneas · actualizado :time',
        'meta_truncated' => ':file · :size (últimos 2 MB) · :shown/:matched líneas · actualizado :time',
        'meta_empty' => 'Sin archivo de log seleccionado',
    ],
];
