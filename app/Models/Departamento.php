<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Departamento del catálogo del INEI (R-62): dato de plataforma, sin `tenant_id` ni
 * BelongsToTenant. Lo carga la migración de datos cargar_catalogo_ubigeo.
 *
 * @property string $codigo
 * @property string $nombre
 * @property-read Collection<int, Provincia> $provincias
 */
#[Table('departamentos')]
#[Fillable(['codigo', 'nombre'])]
class Departamento extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    /**
     * @return HasMany<Provincia, $this>
     */
    public function provincias(): HasMany
    {
        return $this->hasMany(Provincia::class, 'departamento_codigo', 'codigo');
    }
}
