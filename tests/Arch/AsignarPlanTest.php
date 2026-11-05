<?php

use Illuminate\Support\Str;

/**
 * R-33: `AsignarPlan` es la única clase de app/ que escribe el plan contratado de una
 * municipalidad (`plan_id`, `periodo` y `precio_pactado_centimos`).
 */
const CAMPOS_DEL_PLAN_CONTRATADO = ['plan_id', 'periodo', 'precio_pactado_centimos'];

const UNICO_ESCRITOR_DEL_PLAN = 'app/Actions/Municipalidades/AsignarPlan.php';

/** Métodos de Eloquent y del constructor de consultas que escriben columnas. */
const METODOS_QUE_ESCRIBEN = [
    'fill', 'forceFill', 'update', 'updateQuietly', 'updateOrCreate', 'updateOrInsert', 'firstOrCreate',
    'create', 'forceCreate', 'createQuietly', 'insert', 'insertOrIgnore', 'upsert', 'setAttribute', 'setRawAttributes',
];

/**
 * Lista "ruta: forma" de cada escritura de los campos del plan contratado en un código PHP:
 * asignación de propiedad (`->plan_id =`) o clave del arreglo que recibe un método que escribe.
 *
 * @return list<string>
 */
function escriturasDelPlanContratado(string $ruta, string $codigo): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($codigo),
        fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
    ));
    $campos = array_map(fn (string $campo): string => "'{$campo}'", CAMPOS_DEL_PLAN_CONTRATADO);
    $encontradas = [];

    foreach ($tokens as $i => $token) {
        $siguiente = $tokens[$i + 1] ?? null;

        // `$municipalidad->plan_id = …` (también `??=`).
        if ($token->is(T_OBJECT_OPERATOR) && isset($tokens[$i + 2])
            && in_array($siguiente?->text, CAMPOS_DEL_PLAN_CONTRATADO, true)
            && in_array($tokens[$i + 2]->text, ['=', '??='], true)) {
            $encontradas[] = "{$ruta}: ->{$siguiente->text} =";
        }

        // `->forceFill([... 'plan_id' => ...])`, `::create([...])`, `->setAttribute('plan_id', ...)`.
        if ($token->is(T_STRING) && in_array($token->text, METODOS_QUE_ESCRIBEN, true) && $siguiente?->text === '('
            && ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
            $profundidad = 0;

            for ($j = $i + 1; $j < count($tokens); $j++) {
                $texto = $tokens[$j]->text;
                $profundidad += match ($texto) {
                    '(', '[' => 1,
                    ')', ']' => -1,
                    default => 0,
                };

                if ($profundidad === 0) {
                    break;
                }

                $esClave = ($tokens[$j + 1] ?? null)?->is(T_DOUBLE_ARROW)
                    || ($token->text === 'setAttribute' && $tokens[$j - 1]->text === '(');

                if (in_array($texto, $campos, true) && $esClave) {
                    $encontradas[] = "{$ruta}: {$token->text}({$texto})";
                }
            }
        }
    }

    return $encontradas;
}

/**
 * @return list<string>
 */
function escriturasDelPlanFueraDeAsignarPlan(): array
{
    $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    $encontradas = [];

    foreach ($archivos as $archivo) {
        if ($archivo->getExtension() !== 'php') {
            continue;
        }

        $ruta = 'app/'.str_replace('\\', '/', Str::after($archivo->getPathname(), app_path().DIRECTORY_SEPARATOR));

        if ($ruta !== UNICO_ESCRITOR_DEL_PLAN) {
            array_push($encontradas, ...escriturasDelPlanContratado($ruta, (string) file_get_contents($archivo->getPathname())));
        }
    }

    sort($encontradas);

    return $encontradas;
}

test('solo AsignarPlan escribe plan_id, periodo y precio_pactado_centimos de la municipalidad', function () {
    expect(escriturasDelPlanFueraDeAsignarPlan())->toBe([]);
});

test('el detector reconoce cada forma de escritura y no confunde lecturas ni auditorías', function () {
    $escrituras = <<<'PHP'
        <?php
        $municipalidad->plan_id = 3;
        $municipalidad->forceFill(['periodo' => $periodo])->save();
        Municipalidad::query()->whereKey(1)->update(['precio_pactado_centimos' => 100]);
        $municipalidad->setAttribute('plan_id', 2);
        Municipalidad::create(['razon_social' => 'X', 'plan_id' => 1]);
        PHP;

    $lecturas = <<<'PHP'
        <?php
        $id = $municipalidad->plan_id;
        if ($municipalidad->plan_id === $plan->id) {}
        $this->auditor->registrar('municipalidad.creada', $municipalidad, ['plan_id' => $municipalidad->plan_id]);
        SolicitudCambioPlan::create(['plan_actual_id' => 1, 'periodo_solicitado' => 'anual']);
        PHP;

    expect(escriturasDelPlanContratado('a.php', $escrituras))->toBe([
        'a.php: ->plan_id =',
        'a.php: forceFill(\'periodo\')',
        'a.php: update(\'precio_pactado_centimos\')',
        'a.php: setAttribute(\'plan_id\')',
        'a.php: create(\'plan_id\')',
    ])->and(escriturasDelPlanContratado('b.php', $lecturas))->toBe([]);
});
