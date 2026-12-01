<?php

namespace App\Actions\Postulaciones;

use App\Models\Postulacion;
use App\Models\Sustento;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Validation\ValidationException;

/**
 * Quita un sustento del borrador (FR-008, R-85, R-87): lo marca `desvinculado_en` y sube
 * `revision` con la guarda de plazo, en una transacción `READ COMMITTED`. No borra el objeto: si
 * el sustento es de una versión enviada, esa versión lo conserva; la limpieza diaria borra los que
 * no pertenecen a ninguna.
 */
class QuitarSustento
{
    public function __construct(
        private readonly GuardarBorrador $guardar,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException en `plazo`
     */
    public function ejecutar(Postulacion $postulacion, Sustento $sustento): void
    {
        ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $sustento): void {
            $this->guardar->subirRevision($postulacion, null);

            Sustento::query()
                ->whereKey($sustento->id)
                ->whereNull('desvinculado_en')
                ->update(['desvinculado_en' => $this->reloj->expresionAhora()]);
        });
    }
}
