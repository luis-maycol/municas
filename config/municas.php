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
        'demo',
        'archivos',
        // No es una ruta de Laravel: la ruta del borde `municas.online/asistente/*` va al Worker
        // del asistente (feature 007, R-123) y taparía una municipalidad con este identificador.
        'asistente',
    ],

    'invitacion_dias' => 7,

    /*
    | Versión de la política de privacidad que se guarda con cada aceptación. Subirla no
    | obliga a nadie a aceptar de nuevo: las cuentas conservan la versión que aceptaron.
    */

    'politica_privacidad_version' => '2026-12',

    'sesion_minutos_personal' => 60,

    'sesion_minutos_postulante' => 120,

    /*
    |--------------------------------------------------------------------------
    | Landing comercial y solicitudes de demo
    |--------------------------------------------------------------------------
    |
    | Marca de precios referenciales en la landing (FR-007), segundos mínimos
    | entre la carga del formulario de demo y su envío (anti-spam, FR-019),
    | meses de conservación de las solicitudes de demo (FR-022) y correo de
    | contacto que muestran la landing y la política de privacidad (FR-022b).
    |
    */

    'precios_referenciales' => env('MUNICAS_PRECIOS_REFERENCIALES', true),

    'demo_segundos_minimos' => 3,

    'demo_conservacion_meses' => 12,

    'correo_contacto' => env('MUNICAS_CORREO_CONTACTO'),

    /*
    |--------------------------------------------------------------------------
    | Registro de postulantes
    |--------------------------------------------------------------------------
    |
    | Interruptor del registro público de postulantes (spec 003, FR-038, R-55):
    | `abierto` o `cerrado`. Sin valor o con uno no reconocido, solo queda
    | abierto en local y en pruebas: producción falla cerrado mientras no
    | exista el acuerdo de tratamiento de datos.
    |
    */

    'registro_postulantes_abierto' => match (env('MUNICAS_REGISTRO_POSTULANTES')) {
        'abierto' => true,
        'cerrado' => false,
        default => in_array(env('APP_ENV'), ['local', 'testing'], true),
    },

    /*
    |--------------------------------------------------------------------------
    | Caché del catálogo de planes
    |--------------------------------------------------------------------------
    |
    | La landing lee el catálogo público desde la caché (FR-040). El interruptor
    | permite medir con y sin caché (FR-043); el vencimiento es una red de
    | seguridad, porque cada cambio de plan borra la clave (FR-041, R-53).
    |
    */

    'cache_planes' => (bool) env('MUNICAS_CACHE_PLANES', true),

    'cache_planes_segundos' => 3600,

    /*
    |--------------------------------------------------------------------------
    | Convocatorias y portal público (feature 004)
    |--------------------------------------------------------------------------
    |
    | Caché del portal con su interruptor para medir sin ella (FR-034, R-69);
    | días hábiles mínimos de difusión en Talento Perú (FR-009, R-81); tamaño
    | máximo de cada documento (FR-015); vigencia de las URL prefirmadas de
    | subida y descarga (R-67, R-68) y horas tras las que se limpian los
    | documentos que nunca se confirmaron (R-67).
    |
    */

    'cache_convocatorias' => (bool) env('MUNICAS_CACHE_CONVOCATORIAS', true),

    'cache_convocatorias_segundos' => 3600,

    'difusion_minima_dias_habiles' => 10,

    'documento_max_bytes' => 10485760,

    'subida_minutos' => 15,

    'descarga_minutos' => 5,

    'documentos_pendientes_horas' => 24,

    /*
    |--------------------------------------------------------------------------
    | Postulaciones y expedientes (feature 005)
    |--------------------------------------------------------------------------
    |
    | Límites de los sustentos: por archivo, por expediente y cantidad de
    | archivos (FR-016, R-87). Horas tras las que se borran los sustentos sin
    | confirmar o quitados que ninguna versión usa, y días tras el cierre en que se borran los
    | sustentos que nunca se enviaron y los que solo pertenecen a versiones reemplazadas
    | (R-87). Minutos
    | antes del cierre en que el asistente avisa que queda poco (FR-005).
    | Porcentajes del límite del plan que muestran un aviso en el panel de RRHH
    | y segundos que se guarda en caché el total de bytes de ese aviso (FR-017a,
    | R-92). Colas propias de la verificación de archivos y de las constancias
    | (R-94).
    |
    */

    'sustento_max_bytes' => 10485760,

    'expediente_max_bytes' => 52428800,

    'expediente_max_archivos' => 40,

    'sustentos_sin_uso_horas' => 24,

    'sustentos_no_enviados_dias' => 7,

    'sustentos_reemplazados_dias' => 7,

    'aviso_cierre_minutos' => 15,

    'aviso_almacenamiento' => [80, 100],

    'aviso_almacenamiento_cache_segundos' => 600,

    'cola_verificacion' => 'verificacion',

    'cola_constancias' => 'constancias',

    /*
    | Años, contados desde el cierre de la postulación de la convocatoria, que se conservan
    | bloqueadas las postulaciones enviadas de una cuenta eliminada antes de que
    | `municas:suprimir-postulaciones` elimine su contenido personal (FR-040, R-98).
    | Valor provisional: pendiente de confirmar con un especialista.
    */

    'postulaciones_retencion_anios' => 5,

    /*
    |--------------------------------------------------------------------------
    | Evaluación, resultados y reclamos (feature 006)
    |--------------------------------------------------------------------------
    |
    | Tamaño máximo del escaneo firmado del acta (FR-021, R-105), bajo el tope
    | de plataforma de 50 MB; hora de inicio y de fin (último minuto incluido,
    | hora de Lima) que se propone para el plazo de reclamos (FR-029); y
    | resultados por página en la página pública (R-107) y peticiones por minuto
    | que acepta de cada visitante. Ese límite solo se amplía durante una sesión
    | de pruebas de carga (docs/operacion.md); vacío, cero o no numérico vale 60.
    |
    */

    'acta_max_bytes' => 20971520,

    'reclamos_hora_inicio_defecto' => '08:00',

    'reclamos_hora_fin_defecto' => '11:59',

    'resultados_por_pagina' => 50,

    'limite_resultados_por_minuto' => (int) env('MUNICAS_LIMITE_RESULTADOS', 60) ?: 60,

    /*
    |--------------------------------------------------------------------------
    | Avisos y asistente virtual (feature 007)
    |--------------------------------------------------------------------------
    |
    | URL del Worker del asistente que recibe el widget del portal (R-128):
    | nula o vacía significa que no hay botón, así que el asistente se apaga
    | sin desplegar nada. Segundos que se guarda en caché el contexto público
    | que lee el Worker (FR-021) y tope de convocatorias de su índice compacto
    | (R-122). Los avisos por correo no tienen variables propias (FR-014).
    |
    */

    'asistente_url' => env('MUNICAS_ASISTENTE_URL'),

    'asistente_cache_segundos' => 300,

    'asistente_max_convocatorias' => 50,

    /*
    |--------------------------------------------------------------------------
    | Rangos de IP de Cloudflare
    |--------------------------------------------------------------------------
    |
    | Proxies de confianza para obtener la IP real del visitante (FR-007, R-48).
    | La lista vive en deploy/servidor/rangos-cloudflare.txt, la misma que usa
    | el firewall del servidor.
    |
    */

    'rangos_cloudflare' => array_values(array_filter(array_map(
        trim(...),
        file(base_path('deploy/servidor/rangos-cloudflare.txt')) ?: [],
    ))),

    /*
    |--------------------------------------------------------------------------
    | Datos de prueba
    |--------------------------------------------------------------------------
    |
    | Contraseña del postulante de prueba que crea DatabaseSeeder solo en el
    | entorno local. Sin valor, el seeder no crea usuarios de prueba.
    |
    */

    'contrasena_de_prueba' => env('MUNICAS_CONTRASENA_DE_PRUEBA'),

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
