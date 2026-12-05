<?php

namespace App\Services;

/**
 * Inspección de un PDF del disco `archivos` sin cargarlo en memoria (R-87, Regla 4): lo lee por
 * partes de 1 MB, calcula su SHA-256 y su tamaño real, mira los primeros bytes (`%PDF-`), busca
 * `%%EOF` en el último kilobyte y `/Encrypt` en todo el archivo, y cuenta los objetos
 * `/Type /Page` (sin la `s` del árbol de páginas). Sin una librería de PDF, el conteo es de
 * mejor esfuerzo: si el PDF guarda sus objetos comprimidos (`/ObjStm`) o no se ve ninguna
 * página, `paginas` queda nula.
 *
 * Cada búsqueda se hace sobre el bloque nuevo más el último kilobyte del anterior, para no
 * perder un objeto partido entre dos bloques. Una página se cuenta en el bloque donde está el
 * carácter que la sigue, así que nunca se cuenta dos veces ni se confunde con `/Pages`.
 */
class InspectorDePdf
{
    /** Bytes que se leen por vez. */
    private const int BLOQUE = 1048576;

    /** Bytes del bloque anterior que se conservan; `%%EOF` debe estar en el último kilobyte. */
    private const int ARRASTRE = 1024;

    private const string PAGINA = '#/Type\s*/Page(?=[^A-Za-z0-9])#';

    public function __construct(private readonly AlmacenDeDocumentos $almacen) {}

    /**
     * Nulo si el objeto no existe o no se pudo leer.
     */
    public function inspeccionar(string $clave): ?InspeccionDePdf
    {
        $flujo = $this->almacen->abrir($clave);

        if ($flujo === null) {
            return null;
        }

        try {
            $contexto = hash_init('sha256');
            $tamano = 0;
            $cabecera = '';
            $arrastre = '';
            $cifrado = false;
            $comprimido = false;
            $paginas = 0;

            while (! feof($flujo)) {
                $bloque = fread($flujo, self::BLOQUE);

                if ($bloque === false) {
                    return null;
                }

                hash_update($contexto, $bloque);
                $tamano += strlen($bloque);

                if (strlen($cabecera) < 5) {
                    $cabecera .= substr($bloque, 0, 5 - strlen($cabecera));
                }

                $ventana = $arrastre.$bloque;
                $cifrado = $cifrado || str_contains($ventana, '/Encrypt');
                $comprimido = $comprimido || preg_match('#/Type\s*/ObjStm#', $ventana) === 1;
                $paginas += $this->paginasNuevas($ventana, strlen($arrastre));
                $arrastre = substr($ventana, -self::ARRASTRE);
            }

            // Una página al final exacto del archivo no tiene carácter que la siga.
            if (preg_match('#/Type\s*/Page\z#', $arrastre) === 1) {
                $paginas++;
            }

            return new InspeccionDePdf(
                tamano: $tamano,
                sha256: hash_final($contexto),
                cabecera_valida: $cabecera === '%PDF-',
                fin_valido: str_contains($arrastre, '%%EOF'),
                cifrado: $cifrado,
                paginas: $comprimido || $paginas === 0 ? null : $paginas,
            );
        } finally {
            fclose($flujo);
        }
    }

    /**
     * Páginas de la ventana cuyo carácter siguiente está en el bloque nuevo (desde `$inicio`).
     */
    private function paginasNuevas(string $ventana, int $inicio): int
    {
        preg_match_all(self::PAGINA, $ventana, $coincidencias, PREG_OFFSET_CAPTURE);

        return count(array_filter(
            $coincidencias[0],
            fn (array $coincidencia): bool => $inicio <= $coincidencia[1] + strlen($coincidencia[0]),
        ));
    }
}
