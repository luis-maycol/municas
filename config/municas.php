<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Slugs reservados
    |--------------------------------------------------------------------------
    |
    | Segmentos de primer nivel que no pueden usarse como slug de una
    | municipalidad. La lista crece con cada ruta nueva de primer nivel.
    |
    */

    'slugs_reservados' => [
        'admin',
        'api',
        'login',
        'convocatorias',
        'register',
        'logout',
        'dashboard',
        'settings',
        'forgot-password',
        'reset-password',
        'email',
        'two-factor-challenge',
        'user',
        'invitaciones',
        'postulante',
        'rrhh',
        'up',
        'storage',
        'build',
        'politica-privacidad',
        'passkeys',
    ],

    'invitacion_dias' => 7,

    'politica_privacidad_version' => '2026-10',

    'sesion_minutos_personal' => 60,

    'sesion_minutos_postulante' => 120,

    /*
    |--------------------------------------------------------------------------
    | Rutas exentas
    |--------------------------------------------------------------------------
    |
    | Única lista cerrada de patrones de nombre de ruta (comodín de Str::is)
    | que pueden usarse sin doble factor configurado y con la municipalidad
    | suspendida.
    |
    */

    'rutas_exentas' => [
        'login',
        'login.store',
        'logout',
        'security.edit',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'passkey.confirm',
        'passkey.confirm-options',
        'two-factor.*',
        'verification.*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rutas de seguridad de la cuenta
    |--------------------------------------------------------------------------
    |
    | Escrituras sobre la seguridad de la propia cuenta (contraseña y passkeys)
    | permitidas con la municipalidad suspendida, además de las rutas exentas:
    | la suspensión protege los datos de la municipalidad, no la cuenta. Solo
    | la usa ModoSoloLectura; el doble factor sigue exigiéndose antes.
    |
    */

    'rutas_seguridad_de_cuenta' => [
        'user-password.update',
        'passkey.registration-options',
        'passkey.store',
        'passkey.destroy',
    ],

];
