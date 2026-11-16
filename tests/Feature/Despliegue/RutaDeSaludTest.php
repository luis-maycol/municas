<?php

// Rojo esperado hasta T241: listener de DiagnosingHealth que comprueba la base de datos y la
// caché (FR-019, R-49).

beforeEach(function () {
    config(['app.debug' => false]);
});

test('/up responde 200 con la base de datos y la caché activas', function () {
    $this->get('/up')->assertOk();
});

test('/up responde 500 sin detalles internos si la base de datos no responde', function () {
    $conexionOriginal = config('database.default');
    config([
        'database.connections.mysql_caida' => [
            ...config('database.connections.mysql'),
            'read' => ['host' => ['127.0.0.1']],
            'write' => ['host' => ['127.0.0.1']],
            'port' => 1,
            'username' => 'usuario_secreto_de_prueba',
        ],
        'database.default' => 'mysql_caida',
    ]);

    try {
        $respuesta = $this->get('/up');
    } finally {
        config(['database.default' => $conexionOriginal]);
    }

    $respuesta->assertInternalServerError();
    expect((string) $respuesta->getContent())
        ->not->toContain('SQLSTATE')
        ->not->toContain('usuario_secreto_de_prueba')
        ->not->toContain('127.0.0.1');
});

test('/up responde 500 sin detalles internos si la caché no responde', function () {
    config([
        'cache.stores.cache_caida' => ['driver' => 'redis', 'connection' => 'conexion_redis_inexistente'],
        'cache.default' => 'cache_caida',
    ]);

    $respuesta = $this->get('/up');

    $respuesta->assertInternalServerError();
    expect((string) $respuesta->getContent())
        ->not->toContain('conexion_redis_inexistente')
        ->not->toContain('Redis');
});
