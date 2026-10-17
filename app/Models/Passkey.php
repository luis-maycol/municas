<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Laravel\Passkeys\Passkey as BasePasskey;

/**
 * Passkey de Fortify con el nombre de tabla fijado: el pluralizador en español
 * deduciría `passkeyes` a partir del nombre de la clase.
 */
#[Table('passkeys')]
class Passkey extends BasePasskey {}
