<?php

namespace App\Services;

use App\Models\Postulacion;
use App\Models\Postulante;
use InvalidArgumentException;

/**
 * Huella del expediente (R-86, FR-025, SC-008): el SHA-256 de la serialización canónica del
 * `contenido` de una versión. La canónica ordena las claves de los mapas en todos los niveles
 * (las listas conservan su orden), no escapa Unicode ni barras y solo admite enteros y cadenas:
 * un decimal lanza una excepción, porque su representación no es estable. MySQL reordena las
 * claves de una columna JSON, así que la verificación siempre vuelve a canonizar con este
 * servicio en lugar de comparar los bytes guardados.
 *
 * `contenido(...)` arma ese documento desde la postulación: en US1, el puesto y la identidad;
 * US2, US3 y US7 agregan los requisitos, las aceptaciones y las bonificaciones.
 */
class HuellaDeExpediente
{
    public const int ESQUEMA = 1;

    /**
     * Foto del expediente del esquema 1 (data-model.md) a partir del borrador: código, razón
     * social, convocatoria, puesto y la copia de la identidad del postulante tal como está al
     * enviar (FR-036). Nada depende de la hora del envío (R-86).
     *
     * @return array<string, mixed>
     */
    public function contenido(Postulacion $postulacion, Postulante $postulante): array
    {
        $postulacion->loadMissing(['municipalidad', 'convocatoria', 'puesto']);

        return [
            'esquema' => self::ESQUEMA,
            'postulacion' => ['codigo' => $postulacion->codigo],
            'municipalidad' => ['razon_social' => $postulacion->municipalidad->razon_social],
            'convocatoria' => ['id' => $postulacion->convocatoria->id, 'codigo' => $postulacion->convocatoria->codigo],
            'puesto' => ['id' => $postulacion->puesto->id, 'cargo' => $postulacion->puesto->cargo],
            'identidad' => [
                'dni' => (string) $postulante->dni,
                'nombres' => (string) $postulante->nombres,
                'fecha_nacimiento' => $postulante->fecha_nacimiento->format('Y-m-d'),
            ],
            'requisitos' => [],
            'bonificaciones' => [],
            'aceptaciones' => [],
        ];
    }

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
