<?php

return [
    'title' => 'Mis Unidades',
    'menu_title' => 'Mis Unidades',
    'menu_label' => 'Mis Unidades',
    'icon' => 'users',

    'master' => [
        'title' => 'Mis Unidades',
        'new' => 'Nueva unidad',
        'invitations' => 'Invitaciones',
        'invitations_count' => 'Invitaciones (:count)',
        'empty' => 'Aún no perteneces a ninguna unidad.',
    ],

    'empty' => [
        'title' => 'Selecciona o crea una unidad',
        'description' => 'Crea unidades organizacionales, invita colaboradores por @usuario y define roles y permisos específicos por unidad.',
        'create_action' => 'Crear unidad',
    ],

    'badges' => [
        'baseline' => 'General',
        'active' => 'Activa (:count)',
        'pending' => 'Pendiente (:count/:min)',
        'admin' => 'Admin',
    ],

    'tabs' => [
        'members' => 'Miembros',
        'roles' => 'Roles y Permisos',
        'settings' => 'Configuración',
    ],

    'actions' => [
        'activate_context' => 'Trabajar en esta unidad',
        'active_context' => 'Unidad activa',
    ],

    'status' => [
        'ready' => 'Selecciona una unidad del panel izquierdo',
        'selected' => ':unit · :members integrante(s)',
    ],
];
