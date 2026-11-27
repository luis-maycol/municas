<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Provincia del catálogo del INEI (R-62): dato de plataforma, sin `tenant_id` ni
 * BelongsToTenant. Su código de 4 dígitos son los primeros del ubigeo de la municipalidad.
 *
 * @property string $codigo
 * @property string $departamento_codigo
 * @property string $nombre
 * @property-read Departamento $departamento
 * @property-read Collection<int, Municipalidad> $municipalidades
 */
#[Table('provincias')]
#[Fillable(['codigo', 'departamento_codigo', 'nombre'])]
class Provincia extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    /**
     * @return BelongsTo<Departamento, $this>
     */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_codigo', 'codigo');
    }

    /**
     * @return HasMany<Municipalidad, $this>
     */
    public function municipalidades(): HasMany
    {
        return $this->hasMany(Municipalidad::class, 'provincia_codigo', 'codigo');
    }
}
