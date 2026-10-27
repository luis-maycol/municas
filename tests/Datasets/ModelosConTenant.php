<?php

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;

/*
| Todo modelo que use BelongsToTenant debe aparecer aquí (data-model.md §Aislamiento).
| Cada entrada: [clase, crear una fila en una municipalidad, instancia sin guardar y sin tenant_id].
*/
dataset('modelos_con_tenant', [
    'User' => [
        User::class,
        fn (Municipalidad $municipalidad): User => User::factory()->rrhh($municipalidad)->create(),
        fn (): User => User::factory()->make(['rol' => Rol::Rrhh, 'tenant_id' => null]),
    ],
    'Invitacion' => [
        Invitacion::class,
        fn (Municipalidad $municipalidad): Invitacion => Invitacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Invitacion => Invitacion::factory()->make(['tenant_id' => null]),
    ],
    'Auditoria' => [
        Auditoria::class,
        fn (Municipalidad $municipalidad): Auditoria => Auditoria::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Auditoria => Auditoria::factory()->make(['tenant_id' => null]),
    ],
]);
