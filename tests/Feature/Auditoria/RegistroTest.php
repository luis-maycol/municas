<?php

use App\Enums\EstadoSolicitud;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\User;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T116–T121: suspensión auditada (T116–T117) y /admin/auditoria (T121).
// T146: los planes llevan los campos de la 002 (rojo esperado hasta T157).

beforeEach(function () {
    Notification::fake();
});

/**
 * @return Collection<int, Auditoria>
 */
function todasLasAuditorias(): Collection
{
    return consultarSinAislamiento(fn (): Collection => Auditoria::query()->orderBy('id')->get());
}

/**
 * Claves del `detalle`, también las anidadas.
 *
 * @param  array<string, mixed>  $detalle
 * @return list<string>
 */
function clavesDelDetalle(array $detalle): array
{
    $claves = [];

    foreach ($detalle as $clave => $valor) {
        $claves[] = (string) $clave;

        if (is_array($valor)) {
            $claves = [...$claves, ...clavesDelDetalle($valor)];
        }
    }

    return $claves;
}

function aprobarCorreccionDeDni(User $superAdmin, string $dniActual, string $dniSolicitado): void
{
    $postulante = crearPostulante(datos: ['dni' => $dniActual]);
    $solicitud = SolicitudCorreccionIdentidad::factory()->for($postulante)->create([
        'campo' => 'dni',
        'valor_actual' => $dniActual,
        'valor_solicitado' => $dniSolicitado,
        'estado' => EstadoSolicitud::Pendiente,
    ]);

    test()->actingAs($superAdmin)
        ->patch("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();
}

test('cada registro guarda actor, acción, sujeto, creado_en en UTC y la municipalidad afectada', function () {
    $municipalidad = Municipalidad::factory()->create();
    $superAdmin = superAdminConDobleFactor();
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora()->startOfSecond();

    $this->actingAs($superAdmin)
        ->post("/admin/municipalidades/{$municipalidad->slug}/suspender")
        ->assertSessionHasNoErrors();

    $despues = $reloj->ahora()->endOfSecond();
    $fila = todasLasAuditorias()->sole();

    expect($fila->actor_id)->toBe($superAdmin->id)
        ->and($fila->accion)->toBe('municipalidad.suspendida')
        ->and($fila->sujeto_tipo)->toBe($municipalidad->getMorphClass())
        ->and($fila->sujeto_id)->toBe($municipalidad->id)
        ->and($fila->tenant_id)->toBe($municipalidad->id)
        ->and($fila->creado_en->getTimezone()->getName())->toBe('UTC')
        ->and($fila->creado_en->between($antes, $despues))->toBeTrue();
});

test('las acciones de plataforma puras se registran sin municipalidad', function () {
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->post('/admin/planes', [
        'nombre' => 'Plan Distrital',
        'max_convocatorias_activas' => 2,
        'max_usuarios' => 5,
        'max_almacenamiento_mb' => 512,
        ...camposNuevosDePlan(),
    ])->assertSessionHasNoErrors();

    $plan = Plan::query()->where('nombre', 'Plan Distrital')->sole();

    $this->actingAs($superAdmin)->put("/admin/planes/{$plan->id}", [
        'nombre' => 'Plan Distrital',
        'max_convocatorias_activas' => 3,
        'max_usuarios' => 5,
        'max_almacenamiento_mb' => 512,
        ...camposNuevosDePlan($plan),
    ])->assertSessionHasNoErrors();

    aprobarCorreccionDeDni($superAdmin, '45678912', '45678921');

    $filas = todasLasAuditorias()->keyBy('accion');

    expect($filas->keys()->all())->toContain('plan.creado', 'plan.actualizado', 'identidad.corregida')
        ->and($filas->get('plan.creado')?->tenant_id)->toBeNull()
        ->and($filas->get('plan.actualizado')?->tenant_id)->toBeNull()
        ->and($filas->get('identidad.corregida')?->tenant_id)->toBeNull();
});

test('el detalle nunca guarda tokens ni contraseñas', function () {
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad())
        ->assertSessionHasNoErrors();

    $municipalidad = Municipalidad::query()->where('slug', 'huamanga')->sole();
    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$municipalidad->slug}/suspender");

    $filas = todasLasAuditorias();
    $claves = $filas->flatMap(fn (Auditoria $fila): array => clavesDelDetalle($fila->detalle ?? []))->unique();

    expect($filas->pluck('accion')->all())->toContain('municipalidad.registrada', 'invitacion.emitida', 'municipalidad.suspendida')
        ->and($claves->intersect(['token', 'token_hash', 'password']))->toBeEmpty()
        ->and($claves->filter(fn (string $clave): bool => str_starts_with($clave, 'two_factor_')))->toBeEmpty();
});

test('la corrección de DNI se audita sin el valor y ningún registro ni la página de auditoría contienen un DNI', function () {
    $superAdmin = superAdminConDobleFactor();

    aprobarCorreccionDeDni($superAdmin, '45678912', '45678921');

    $filas = todasLasAuditorias();
    $correccion = $filas->firstWhere('accion', 'identidad.corregida');
    $conDniCompleto = $filas->filter(fn (Auditoria $fila): bool => preg_match('/(?<!\d)\d{8}(?!\d)/', (string) json_encode($fila->detalle)) === 1);

    expect($correccion?->detalle)->toMatchArray(['campo' => 'dni', 'resultado' => 'aprobada'])
        ->and($correccion?->detalle)->not->toHaveKeys(['antes', 'despues'])
        ->and($conDniCompleto)->toBeEmpty();

    $contenido = $this->actingAs($superAdmin)->get('/admin/auditoria')
        ->assertOk()
        ->assertSee('resultado')
        ->getContent();

    expect($contenido)->not->toContain('45678912')->not->toContain('45678921')
        ->and((string) json_encode($correccion?->detalle))->not->toContain('8912')->not->toContain('8921');
});

test('RRHH ve solo las de su municipalidad, incluidas las del Súper Admin sobre ella', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$propia->slug}/suspender")->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$propia->slug}/reactivar")->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$ajena->slug}/suspender")->assertSessionHasNoErrors();
    $this->app['auth']->forgetGuards();

    $this->actingAs($rrhh)
        ->get("/{$propia->slug}/rrhh/auditoria")
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->has('registros.data', 2)
            ->where('registros.data.0.quien', 'Administración de MuniCAS'));
});

test('el Súper Admin ve las de plataforma y las de un Súper Admin sobre cualquier municipalidad, no las de RRHH', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$municipalidad->slug}/suspender")->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$otra->slug}/baja")->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->post('/admin/planes', [
        'nombre' => 'Plan Provincial',
        'max_convocatorias_activas' => 5,
        'max_usuarios' => 20,
        'max_almacenamiento_mb' => 2048,
        ...camposNuevosDePlan(),
    ])->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->post("/admin/municipalidades/{$municipalidad->slug}/reactivar")->assertSessionHasNoErrors();
    $this->app['auth']->forgetGuards();

    $this->actingAs($rrhh)
        ->post("/{$municipalidad->slug}/rrhh/usuarios/{$evaluador->id}/desactivar")
        ->assertSessionHasNoErrors();
    $this->app['auth']->forgetGuards();
    // Como en una petición nueva: el servicio `scoped` conserva el tenant de la petición de RRHH.
    app(MunicipalidadActual::class)->limpiar();

    $respuesta = $this->actingAs($superAdmin)
        ->get('/admin/auditoria')
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/auditoria/index')
            ->has('registros.data', 4));

    $municipalidades = collect($respuesta->viewData('page')['props']['registros']['data'])
        ->pluck('municipalidad')
        ->all();

    expect($municipalidades)->toEqualCanonicalizing([
        $municipalidad->razon_social,
        $otra->razon_social,
        null,
        $municipalidad->razon_social,
    ])->and(todasLasAuditorias()->pluck('accion')->all())->toContain('usuario.desactivado');
});

test('nadie edita ni borra registros: no hay rutas para hacerlo y el modelo lo rechaza', function () {
    $municipalidad = Municipalidad::factory()->create();
    $this->actingAs(superAdminConDobleFactor())
        ->post("/admin/municipalidades/{$municipalidad->slug}/suspender")
        ->assertSessionHasNoErrors();

    $metodosDeEscritura = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta): bool => Str::contains($ruta->uri(), 'auditoria'))
        ->flatMap(fn ($ruta): array => array_diff($ruta->methods(), ['GET', 'HEAD']))
        ->values()
        ->all();

    $fila = todasLasAuditorias()->sole();

    expect($metodosDeEscritura)->toBe([])
        ->and(fn () => consultarSinAislamiento(fn () => $fila->forceFill(['accion' => 'otra'])->save()))->toThrow(LogicException::class)
        ->and(fn () => consultarSinAislamiento(fn () => $fila->delete()))->toThrow(LogicException::class);
});

test('solo el Súper Admin consulta /admin/auditoria', function () {
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());

    $this->actingAs($rrhh)->get('/admin/auditoria')->assertForbidden();
});
