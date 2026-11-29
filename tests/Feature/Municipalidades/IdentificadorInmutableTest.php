<?php

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Auditoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Collection;

// Rojo esperado hasta T049: estas pruebas pasan por las rutas PATCH de /admin/municipalidades.

function auditoriasDeSlugCorregido(): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Auditoria::query()->where('accion', 'municipalidad.slug_corregido')->get(),
    );
}

test('el PATCH de edición ignora el slug', function () {
    $municipalidad = Municipalidad::factory()->create(['slug' => 'huamanga']);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.update', $municipalidad), [
            'razon_social' => 'Municipalidad Provincial de Huamanga (actualizada)',
            'ruc' => $municipalidad->ruc,
            'ubigeo' => $municipalidad->ubigeo,
            'tipo' => $municipalidad->tipo->value,
            'plan_id' => $municipalidad->plan_id,
            'periodo' => $municipalidad->periodo->value,
            'slug' => 'otro-identificador',
        ])
        ->assertSessionHasNoErrors();

    $municipalidad->refresh();
    expect($municipalidad->slug)->toBe('huamanga')
        ->and($municipalidad->razon_social)->toBe('Municipalidad Provincial de Huamanga (actualizada)');
});

test('el identificador se corrige con su endpoint propio y se audita con antes y después', function () {
    $municipalidad = Municipalidad::factory()->create(['slug' => 'huamanga']);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.identificador.update', $municipalidad), ['slug' => 'ayacucho'])
        ->assertSessionHasNoErrors();

    expect($municipalidad->refresh()->slug)->toBe('ayacucho');

    $auditorias = auditoriasDeSlugCorregido();
    expect($auditorias)->toHaveCount(1)
        ->and($auditorias->first()->tenant_id)->toBe($municipalidad->id)
        ->and($auditorias->first()->detalle)->toMatchArray(['antes' => 'huamanga', 'despues' => 'ayacucho']);
});

test('con convocatorias publicadas el identificador no se corrige: 422 con motivo y sin auditoría', function () {
    app()->bind(ConvocatoriasPublicadasDeLaMunicipalidad::class, fn (): ConvocatoriasPublicadasDeLaMunicipalidad => new class implements ConvocatoriasPublicadasDeLaMunicipalidad
    {
        public function existe(Municipalidad $municipalidad): bool
        {
            return true;
        }
    });
    $municipalidad = Municipalidad::factory()->create(['slug' => 'huamanga']);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.identificador.update', $municipalidad), ['slug' => 'ayacucho'])
        ->assertSessionHasErrors('slug');

    expect($municipalidad->refresh()->slug)->toBe('huamanga')
        ->and(auditoriasDeSlugCorregido())->toHaveCount(0);
});

test('una convocatoria que se publicó bloquea la corrección del identificador; un borrador no', function () {
    $municipalidad = Municipalidad::factory()->create(['slug' => 'huamanga']);
    $borrador = enContextoGlobal(fn (): Convocatoria => Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]));
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->patch(route('admin.municipalidades.identificador.update', $municipalidad), ['slug' => 'ayacucho'])
        ->assertSessionHasNoErrors();

    expect($municipalidad->refresh()->slug)->toBe('ayacucho');

    enContextoGlobal(fn () => $borrador->forceFill(['estado' => 'publicada', 'publicada_en' => horaDeLaBd()])->save());

    $this->actingAs($superAdmin)
        ->patch(route('admin.municipalidades.identificador.update', $municipalidad), ['slug' => 'huamanga-centro'])
        ->assertSessionHasErrors(['slug' => 'El identificador corto ya no se puede cambiar: la municipalidad tiene convocatorias publicadas.']);

    expect($municipalidad->refresh()->slug)->toBe('ayacucho');
});
