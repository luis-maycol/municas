<?php

use App\Models\TextoLegal;
use App\Notifications\EliminacionCuentaResuelta;

// T457: los textos dicen lo que pasa al eliminar la cuenta (FR-039, FR-040): se elimina de la
// aplicación, lo enviado se conserva bloqueado por su plazo y los respaldos vencen en 30 días.

test('el correo de la aprobación dice qué se elimina, qué se conserva bloqueado y cuándo vencen los respaldos', function () {
    $texto = implode(' ', (new EliminacionCuentaResuelta(true, null))->toMail(new stdClass)->introLines);

    expect($texto)
        ->toContain('de la aplicación')
        ->toContain('quedan bloqueadas')
        ->toContain('plazo de conservación')
        ->toContain('máximo de 30 días');
});

test('el consentimiento vigente dice qué pasa al eliminar la cuenta y con los respaldos', function () {
    $consentimiento = TextoLegal::query()->where('clave', 'consentimiento_datos')->orderByDesc('vigente_desde')->firstOrFail();

    expect($consentimiento->version)->toBe('2026-12')
        ->and($consentimiento->contenido)
        ->toContain('se eliminan de la aplicación')
        ->toContain('bloqueadas')
        ->toContain('máximo de 30 días')
        ->and($consentimiento->sha256)->toBe(hash('sha256', $consentimiento->contenido));
});
