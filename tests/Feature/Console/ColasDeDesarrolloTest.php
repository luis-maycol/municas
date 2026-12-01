<?php

use App\Jobs\VerificarDocumento;
use Illuminate\Foundation\DevCommands;

// R-94: las colas de la 005 tienen sus propios procesos; en desarrollo, `composer run dev` las
// escucha todas en un solo proceso.

test('composer run dev escucha las colas de verificación, de constancias y la cola por defecto', function () {
    $cola = collect(DevCommands::commands())->firstWhere('name', 'queue');

    expect($cola['command'] ?? null)->toBe('php artisan queue:listen --tries=1 --timeout=0 --queue=verificacion,constancias,default');
});

test('VerificarDocumento va a la cola de verificación', function () {
    expect((new VerificarDocumento(1, 1))->queue)->toBe('verificacion');
});
