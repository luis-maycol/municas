import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useId, useRef } from 'react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import {
    CLASE_DOS_COLUMNAS,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/rrhh/puestos';
import type {
    GrupoRequisito,
    OpcionDeGrupo,
    Puesto,
} from '@/types/convocatorias';

type RequisitoEnEdicion = {
    /** Clave local estable para React; los nuevos no tienen `id` hasta guardarse. */
    clave: string;
    id: number | null;
    grupo: GrupoRequisito;
    descripcion: string;
};

type DatosDelPuesto = {
    cargo: string;
    unidad_organica: string;
    plazas: string;
    remuneracion: string;
    lugar_prestacion: string;
    duracion_contrato: string;
    requisitos: RequisitoEnEdicion[];
    version: number;
    fe_de_erratas: string;
};

type Props = {
    slug: string;
    convocatoriaId: number;
    version: number;
    grupos: OpcionDeGrupo[];
    conFeDeErratas: boolean;
    /** Sin puesto, el formulario agrega uno nuevo. */
    puesto?: Puesto;
    alTerminar: () => void;
};

/** «2500.50» a partir de céntimos, sin `float`. */
function solesDesdeCentimos(centimos: number): string {
    return `${Math.trunc(centimos / 100)}.${String(centimos % 100).padStart(2, '0')}`;
}

let contador = 0;

function claveNueva(): string {
    contador += 1;

    return `nuevo-${contador}`;
}

/**
 * Mantiene los requisitos agrupados en el orden de `grupos`: así el orden enviado es el que se
 * ve y los errores por índice (`requisitos.3.descripcion`) apuntan al campo correcto.
 */
function ordenarPorGrupo(
    requisitos: RequisitoEnEdicion[],
    grupos: OpcionDeGrupo[],
): RequisitoEnEdicion[] {
    const posicion = (grupo: GrupoRequisito) =>
        grupos.findIndex((opcion) => opcion.valor === grupo);

    return requisitos
        .map((requisito, indice) => ({ requisito, indice }))
        .sort(
            (a, b) =>
                posicion(a.requisito.grupo) - posicion(b.requisito.grupo) ||
                a.indice - b.indice,
        )
        .map(({ requisito }) => requisito);
}

/**
 * Formulario de un puesto con sus requisitos como ítems verificables agrupados (FR-002,
 * FR-003). Cada ítem se agrega, sube, baja o quita con botones que dicen qué hacen; los
 * errores se anuncian y el foco va al primer campo con error.
 */
export default function FormularioPuesto({
    slug,
    convocatoriaId,
    version,
    grupos,
    conFeDeErratas,
    puesto,
    alTerminar,
}: Props) {
    const prefijo = useId();
    const formulario = useRef<HTMLFormElement>(null);
    const { data, setData, errors, processing, transform, submit } =
        useForm<DatosDelPuesto>({
            cargo: puesto?.cargo ?? '',
            unidad_organica: puesto?.unidad_organica ?? '',
            plazas: puesto ? String(puesto.plazas) : '1',
            remuneracion: puesto
                ? solesDesdeCentimos(puesto.remuneracion_centimos)
                : '',
            lugar_prestacion: puesto?.lugar_prestacion ?? '',
            duracion_contrato: puesto?.duracion_contrato ?? '',
            requisitos: ordenarPorGrupo(
                (puesto?.requisitos ?? []).map((requisito) => ({
                    ...requisito,
                    clave: `id-${requisito.id}`,
                })),
                grupos,
            ),
            version,
            fe_de_erratas: '',
        });
    const errores: Record<string, string | undefined> = errors;
    const id = (campo: string) => `${prefijo}-${campo}`;

    transform((datos) => ({
        ...datos,
        version,
        requisitos: datos.requisitos.map(({ id, grupo, descripcion }) => ({
            id,
            grupo,
            descripcion,
        })),
    }));

    function cambiarRequisitos(requisitos: RequisitoEnEdicion[]) {
        setData('requisitos', ordenarPorGrupo(requisitos, grupos));
    }

    function agregar(grupo: GrupoRequisito) {
        cambiarRequisitos([
            ...data.requisitos,
            { clave: claveNueva(), id: null, grupo, descripcion: '' },
        ]);
    }

    function mover(clave: string, direccion: -1 | 1) {
        const lista = [...data.requisitos];
        const indice = lista.findIndex((item) => item.clave === clave);
        const grupo = lista[indice].grupo;
        let destino = indice + direccion;

        while (
            destino >= 0 &&
            destino < lista.length &&
            lista[destino].grupo !== grupo
        ) {
            destino += direccion;
        }

        if (destino < 0 || destino >= lista.length) {
            return;
        }

        [lista[indice], lista[destino]] = [lista[destino], lista[indice]];
        setData('requisitos', lista);
    }

    function enviar(evento: FormEvent) {
        evento.preventDefault();

        const ruta = puesto
            ? update({
                  municipalidad: slug,
                  convocatoria: convocatoriaId,
                  puesto: puesto.id,
              })
            : store({ municipalidad: slug, convocatoria: convocatoriaId });

        submit(ruta, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => alTerminar(),
            onError: () =>
                requestAnimationFrame(() =>
                    formulario.current
                        ?.querySelector<HTMLElement>(
                            '[aria-invalid="true"], [data-error-general]',
                        )
                        ?.focus(),
                ),
        });
    }

    const invalido = (campo: string) => (errores[campo] ? true : undefined);
    const errorGeneral = errores.requisitos ?? errores.version;

    return (
        <form
            ref={formulario}
            onSubmit={enviar}
            noValidate
            className="grid gap-6 rounded-xl border border-border bg-card p-6 md:p-8"
        >
            <h3 className="text-titulo-tarjeta font-semibold">
                {puesto ? `Editar ${puesto.cargo}` : 'Nuevo puesto'}
            </h3>

            {errorGeneral && (
                <Alert variant="destructive" data-error-general tabIndex={-1}>
                    <AlertDescription>
                        <p role="alert">{errorGeneral}</p>
                    </AlertDescription>
                </Alert>
            )}

            <div className={CLASE_DOS_COLUMNAS}>
                <Campo id={id('cargo')} etiqueta="Cargo" error={errores.cargo}>
                    {(describedBy) => (
                        <Input
                            id={id('cargo')}
                            value={data.cargo}
                            onChange={(e) => setData('cargo', e.target.value)}
                            maxLength={150}
                            required
                            aria-invalid={invalido('cargo')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
                <Campo
                    id={id('unidad')}
                    etiqueta="Órgano o unidad orgánica"
                    error={errores.unidad_organica}
                >
                    {(describedBy) => (
                        <Input
                            id={id('unidad')}
                            value={data.unidad_organica}
                            onChange={(e) =>
                                setData('unidad_organica', e.target.value)
                            }
                            maxLength={150}
                            required
                            aria-invalid={invalido('unidad_organica')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
                <Campo
                    id={id('plazas')}
                    etiqueta="Número de plazas"
                    ayuda="Entero de 1 a 99."
                    error={errores.plazas}
                >
                    {(describedBy) => (
                        <Input
                            id={id('plazas')}
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={99}
                            value={data.plazas}
                            onChange={(e) => setData('plazas', e.target.value)}
                            required
                            aria-invalid={invalido('plazas')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
                <Campo
                    id={id('remuneracion')}
                    etiqueta="Remuneración mensual (S/)"
                    ayuda="En soles, con a lo sumo dos decimales. Ejemplo: 2500.50"
                    error={errores.remuneracion}
                >
                    {(describedBy) => (
                        <Input
                            id={id('remuneracion')}
                            inputMode="decimal"
                            value={data.remuneracion}
                            onChange={(e) =>
                                setData('remuneracion', e.target.value)
                            }
                            required
                            aria-invalid={invalido('remuneracion')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
                <Campo
                    id={id('lugar')}
                    etiqueta="Lugar de prestación del servicio"
                    error={errores.lugar_prestacion}
                >
                    {(describedBy) => (
                        <Input
                            id={id('lugar')}
                            value={data.lugar_prestacion}
                            onChange={(e) =>
                                setData('lugar_prestacion', e.target.value)
                            }
                            maxLength={200}
                            required
                            aria-invalid={invalido('lugar_prestacion')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
                <Campo
                    id={id('duracion')}
                    etiqueta="Duración del contrato"
                    ayuda="Por ejemplo: Hasta el 31 de diciembre de 2026, renovable."
                    error={errores.duracion_contrato}
                >
                    {(describedBy) => (
                        <Input
                            id={id('duracion')}
                            value={data.duracion_contrato}
                            onChange={(e) =>
                                setData('duracion_contrato', e.target.value)
                            }
                            maxLength={150}
                            required
                            aria-invalid={invalido('duracion_contrato')}
                            aria-describedby={describedBy}
                        />
                    )}
                </Campo>
            </div>

            <fieldset className="grid min-w-0 gap-5">
                <legend className="mb-2 text-etiqueta font-semibold">
                    Requisitos mínimos
                </legend>
                <p className="text-ayuda text-muted-foreground">
                    Cada requisito es un ítem que el comité debe poder
                    verificar. Se exige al menos uno de formación académica.
                </p>

                {grupos.map((grupo) => {
                    const items = data.requisitos
                        .map((requisito, indice) => ({ requisito, indice }))
                        .filter(
                            ({ requisito }) => requisito.grupo === grupo.valor,
                        );

                    return (
                        <section
                            key={grupo.valor}
                            aria-labelledby={id(`grupo-${grupo.valor}`)}
                            className="grid gap-3 rounded-lg border border-border p-4"
                        >
                            <h4
                                id={id(`grupo-${grupo.valor}`)}
                                className="text-etiqueta font-semibold"
                            >
                                {grupo.etiqueta}
                            </h4>

                            {items.length === 0 && (
                                <p className="text-ayuda text-muted-foreground">
                                    Sin requisitos en este grupo.
                                </p>
                            )}

                            <ol className="grid gap-3">
                                {items.map(
                                    ({ requisito, indice }, posicion) => {
                                        const campo = `requisitos.${indice}.descripcion`;
                                        const idCampo = id(
                                            `requisito-${requisito.clave}`,
                                        );
                                        const nombre = `${grupo.etiqueta}, requisito ${posicion + 1}`;

                                        return (
                                            <li
                                                key={requisito.clave}
                                                className="grid gap-2"
                                            >
                                                <Label htmlFor={idCampo}>
                                                    Requisito {posicion + 1}
                                                    <span className="sr-only">
                                                        {' '}
                                                        de {grupo.etiqueta}
                                                    </span>
                                                </Label>
                                                <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                                                    <textarea
                                                        id={idCampo}
                                                        value={
                                                            requisito.descripcion
                                                        }
                                                        onChange={(e) =>
                                                            cambiarRequisitos(
                                                                data.requisitos.map(
                                                                    (item) =>
                                                                        item.clave ===
                                                                        requisito.clave
                                                                            ? {
                                                                                  ...item,
                                                                                  descripcion:
                                                                                      e
                                                                                          .target
                                                                                          .value,
                                                                              }
                                                                            : item,
                                                                ),
                                                            )
                                                        }
                                                        maxLength={500}
                                                        rows={2}
                                                        required
                                                        aria-invalid={invalido(
                                                            campo,
                                                        )}
                                                        aria-describedby={
                                                            errores[campo]
                                                                ? `${idCampo}-error`
                                                                : undefined
                                                        }
                                                        className={`${CLASE_AREA_DE_TEXTO} min-h-20`}
                                                    />
                                                    <div className="flex gap-2">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            aria-label={`Subir ${nombre}`}
                                                            disabled={
                                                                posicion === 0
                                                            }
                                                            onClick={() =>
                                                                mover(
                                                                    requisito.clave,
                                                                    -1,
                                                                )
                                                            }
                                                        >
                                                            <ArrowUp aria-hidden="true" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            aria-label={`Bajar ${nombre}`}
                                                            disabled={
                                                                posicion ===
                                                                items.length - 1
                                                            }
                                                            onClick={() =>
                                                                mover(
                                                                    requisito.clave,
                                                                    1,
                                                                )
                                                            }
                                                        >
                                                            <ArrowDown aria-hidden="true" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            aria-label={`Quitar ${nombre}`}
                                                            className="border-destructive text-destructive"
                                                            onClick={() =>
                                                                setData(
                                                                    'requisitos',
                                                                    data.requisitos.filter(
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            item.clave !==
                                                                            requisito.clave,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            <Trash2 aria-hidden="true" />
                                                        </Button>
                                                    </div>
                                                </div>
                                                <InputError
                                                    id={`${idCampo}-error`}
                                                    role="alert"
                                                    message={errores[campo]}
                                                />
                                            </li>
                                        );
                                    },
                                )}
                            </ol>

                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => agregar(grupo.valor)}
                                >
                                    <Plus aria-hidden="true" />
                                    Agregar requisito
                                    <span className="sr-only">
                                        {' '}
                                        de {grupo.etiqueta}
                                    </span>
                                </Button>
                            </div>
                        </section>
                    );
                })}
            </fieldset>

            {conFeDeErratas && (
                <CampoFeDeErratas
                    error={errores.fe_de_erratas}
                    valor={data.fe_de_erratas}
                    alCambiar={(texto) => setData('fe_de_erratas', texto)}
                />
            )}

            <PieDeFormulario>
                <Button type="button" variant="outline" onClick={alTerminar}>
                    Cancelar
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    {puesto ? 'Guardar puesto' : 'Agregar puesto'}
                </Button>
            </PieDeFormulario>
        </form>
    );
}
