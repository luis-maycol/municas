<?php

use App\Models\Municipalidad;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T049: estas pruebas pasan por la ruta POST /admin/municipalidades.

beforeEach(function () {
    Notification::fake();
    Storage::fake(config('filesystems.default'));
});

function registrarConLogo(UploadedFile $logo): TestResponse
{
    return test()->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.create'))
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad(['logo' => $logo]));
}

test('un SVG se rechaza con su motivo y no se guarda nada', function () {
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    registrarConLogo($svg)->assertSessionHasErrors('logo');

    expect(Municipalidad::query()->count())->toBe(0)
        ->and(Storage::disk(config('filesystems.default'))->allFiles())->toBeEmpty();
});

test('un archivo de más de 1 MB se rechaza con su motivo y no se guarda nada', function () {
    registrarConLogo(UploadedFile::fake()->image('logo.png')->size(1025))->assertSessionHasErrors('logo');

    expect(Municipalidad::query()->count())->toBe(0)
        ->and(Storage::disk(config('filesystems.default'))->allFiles())->toBeEmpty();
});

test('un logo PNG, JPG o WebP se acepta y se guarda en logos/{municipalidad_id}/{uuid}.{ext}', function (string $archivo, string $extension) {
    registrarConLogo(UploadedFile::fake()->image($archivo, 200, 200)->size(100))->assertSessionHasNoErrors();

    $municipalidad = Municipalidad::query()->where('slug', 'huamanga')->firstOrFail();

    expect($municipalidad->logo_ruta)->toMatch("#^logos/{$municipalidad->id}/[0-9a-f-]{36}\.{$extension}$#");
    Storage::disk(config('filesystems.default'))->assertExists($municipalidad->logo_ruta);
})->with([
    'png' => ['logo.png', 'png'],
    'jpg' => ['logo.jpg', 'jpg'],
    'webp' => ['logo.webp', 'webp'],
]);
