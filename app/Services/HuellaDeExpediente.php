<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Huella del expediente (R-86, FR-025, SC-008): el SHA-256 de la serialización canónica del
 * `contenido` de una versión. La canónica ordena las claves de los mapas en todos los niveles
 * (las listas conservan su orden), no escapa Unicode ni barras y solo admite enteros y cadenas:
 * un decimal lanza una excepción, porque su representación no es estable. MySQL reordena las
 * claves de una columna JSON, así que la verificación siempre vuelve a canonizar con este
 * servicio en lugar de comparar los bytes guardados.
 *
 * `contenido(...)`, que arma ese documento desde la postulación, se completa en US1 a US3.
 */
class HuellaDeExpediente
{
    /**
     * @param  array<mixed>  $contenido
     */
    public function canonica(array $contenido): string
    {
        return json_encode($this->ordenar($contenido), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * SHA-256 hexadecimal de la canónica.
     *
     * @param  array<mixed>  $contenido
     */
    public function calcular(array $contenido): string
    {
        return hash('sha256', $this->canonica($contenido));
    }

    private function ordenar(mixed $valor): mixed
    {
        if (is_float($valor)) {
            throw new InvalidArgumentException('El contenido de una versión solo admite enteros y cadenas: hay un decimal.');
        }

        if (! is_array($valor)) {
            return $valor;
        }

        $ordenado = array_map($this->ordenar(...), $valor);

        if (! array_is_list($ordenado)) {
            ksort($ordenado, SORT_STRING);
        }

        return $ordenado;
    }
}
