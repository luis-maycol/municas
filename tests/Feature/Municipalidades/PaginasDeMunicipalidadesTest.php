<?php

use App\Models\Municipalidad;
use Inertia\Testing\AssertableInertia as Assert;

test('el listado entrega estado y plan de cada municipalidad', function () {
    $municipalidad = Municipalidad::factory()->suspendida()->create();

    $this->actingAs(superAdminConDobleFactor())
        ->get(route('admin.municipalidades.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/municipalidades/index')
            ->where('municipalidades.data.0.razon_social', $municipalidad->razon_social)
            ->where('municipalidades.data.0.estado_etiqueta', 'Suspendida')
            ->where('municipalidades.data.0.plan', $municipalidad->plan->nombre)
            ->where('municipalidades.data.0.logo_url', null));
});

test('el alta, el detalle y la edición se renderizan con sus opciones', function () {
    $municipalidad = Municipalidad::factory()->create();
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->get(route('admin.municipalidades.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/municipalidades/create')
            ->has('planes', 1)
            ->has('tipos', 2));

    $this->actingAs($superAdmin)
        ->get(route('admin.municipalidades.show', $municipalidad))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/municipalidades/show')
            ->where('municipalidad.tipo_etiqueta', $municipalidad->tipo->etiqueta()));

    $this->actingAs($superAdmin)
        ->get(route('admin.municipalidades.edit', $municipalidad))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/municipalidades/edit')
            ->where('municipalidad.slug', $municipalidad->slug));
});
