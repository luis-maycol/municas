<?php

use App\Models\Plan;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T170: LandingController (T166) y la página `landing` (T170).

test('la portada sin sesión renderiza la landing comercial con sus datos públicos', function () {
    config()->set('municas.correo_contacto', 'ventas@municas.pe');

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->has('planes')
            ->where('precios_referenciales', true)
            ->where('correo_contacto', 'ventas@municas.pe')
            ->where('conservacion_meses', config('municas.demo_conservacion_meses'))
            ->where('inicio', null)
        );
});

test('la portada ya no es la página genérica de bienvenida', function () {
    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('landing'));

    expect(resource_path('js/pages/welcome.tsx'))->not->toBeFile();
});

test('la landing responde 200 aunque no haya planes visibles', function () {
    Plan::factory()->oculto()->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->where('planes', [])
        );
});

test('los textos que envía el servidor a la landing usan tuteo, no formas de usted', function () {
    Plan::factory()->create(['descripcion' => 'Distritales con pocas convocatorias al año.']);

    $props = json_encode($this->get(route('home'))->viewData('page')['props'], JSON_UNESCAPED_UNICODE);

    foreach (['usted', 'solicite', 'comuníquese', 'ingrese', 'su municipalidad', 'le invita'] as $forma) {
        expect(mb_strtolower((string) $props))->not->toContain($forma);
    }
});

test('un correo de contacto vacío o con espacios llega como nulo para que la landing no ofrezca la demo', function (?string $configurado) {
    config()->set('municas.correo_contacto', $configurado);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->where('correo_contacto', null)
        );
})->with([
    'sin definir' => null,
    'vacío' => '',
    'solo espacios' => '   ',
]);

test('el correo de contacto llega sin espacios alrededor', function () {
    config()->set('municas.correo_contacto', '  ventas@municas.pe ');

    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('correo_contacto', 'ventas@municas.pe'));
});
