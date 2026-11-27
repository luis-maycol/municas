import { router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus } from 'lucide-react';
import { useState } from 'react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import FormularioPuesto from '@/components/convocatorias/formulario-puesto';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatearRemuneracion } from '@/lib/moneda';
import { destroy, ordenar } from '@/routes/rrhh/puestos';
import type {
    ConvocatoriaDelPanel,
    OpcionDeGrupo,
    Puesto,
} from '@/types/convocatorias';

type Props = {
    slug: string;
    convocatoria: ConvocatoriaDelPanel;
    grupos: OpcionDeGrupo[];
    conFeDeErratas: boolean;
    /** Id del texto que explica por qué no se puede editar; sin él, se edita. */
    motivoSoloLectura?: string;
};

function DatoDelPuesto({ termino, valor }: { termino: string; valor: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-ayuda text-muted-foreground">{termino}</dt>
            <dd className="text-celda break-words">{valor}</dd>
        </div>
    );
}

function RequisitosDelPuesto({
    puesto,
    grupos,
}: {
    puesto: Puesto;
    grupos: OpcionDeGrupo[];
}) {
    return (
        <div className="grid gap-3">
            {grupos.map((grupo) => {
                const items = puesto.requisitos.filter(
                    (requisito) => requisito.grupo === grupo.valor,
                );

                if (items.length === 0) {
                    return null;
                }

                return (
                    <div key={grupo.valor} className="grid gap-1">
                        <p className="text-ayuda font-semibold">
                            {grupo.etiqueta}
                        </p>
                        <ul className="ml-5 list-disc text-celda">
                            {items.map((requisito) => (
                                <li key={requisito.id} className="break-words">
                                    {requisito.descripcion}
                                </li>
                            ))}
                        </ul>
                    </div>
                );
            })}
        </div>
    );
}

/**
 * Pestaña «Puestos»: agregar, editar, reordenar y quitar puestos (FR-002, FR-003). Cada cambio
 * envía la `version` de la convocatoria.
 */
export default function ListaDePuestos({
    slug,
    convocatoria,
    grupos,
    conFeDeErratas,
    motivoSoloLectura,
}: Props) {
    const [editando, setEditando] = useState<number | 'nuevo' | null>(null);
    const errores = usePage().props.errors as Record<
        string,
        string | undefined
    >;
    const errorDeOrden = errores.ids ?? errores.version;
    const editable = motivoSoloLectura === undefined;
    const puestos = convocatoria.puestos;

    function mover(indice: number, direccion: -1 | 1) {
        const ids = puestos.map((puesto) => puesto.id);
        [ids[indice], ids[indice + direccion]] = [
            ids[indice + direccion],
            ids[indice],
        ];

        router.post(
            ordenar.url({ municipalidad: slug, convocatoria: convocatoria.id }),
            { ids, version: convocatoria.version },
            { preserveScroll: true, preserveState: true },
        );
    }

    return (
        <div className="grid max-w-[880px] gap-4">
            {errorDeOrden && editando === null && (
                <Alert variant="destructive">
                    <AlertDescription>
                        <p role="alert">{errorDeOrden}</p>
                    </AlertDescription>
                </Alert>
            )}

            {puestos.length === 0 && editando !== 'nuevo' && (
                <div className="rounded-xl border border-border bg-card p-8">
                    <p className="text-cuerpo text-muted-foreground">
                        La convocatoria aún no tiene puestos. Para publicarla
                        necesita al menos uno, con sus requisitos.
                    </p>
                </div>
            )}

            <ol className="grid gap-4">
                {puestos.map((puesto, indice) =>
                    editando === puesto.id ? (
                        <li key={puesto.id}>
                            <FormularioPuesto
                                slug={slug}
                                convocatoriaId={convocatoria.id}
                                version={convocatoria.version}
                                grupos={grupos}
                                conFeDeErratas={conFeDeErratas}
                                puesto={puesto}
                                alTerminar={() => setEditando(null)}
                            />
                        </li>
                    ) : (
                        <li
                            key={puesto.id}
                            className="grid gap-4 rounded-xl border border-border bg-card p-6"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <h3 className="text-titulo-tarjeta font-semibold break-words">
                                    {puesto.cargo}
                                </h3>
                                {editable && (
                                    <div className="flex flex-wrap gap-2">
                                        {!conFeDeErratas && (
                                            <>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={`Subir el puesto ${puesto.cargo}`}
                                                    disabled={indice === 0}
                                                    onClick={() =>
                                                        mover(indice, -1)
                                                    }
                                                >
                                                    <ArrowUp aria-hidden="true" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={`Bajar el puesto ${puesto.cargo}`}
                                                    disabled={
                                                        indice ===
                                                        puestos.length - 1
                                                    }
                                                    onClick={() =>
                                                        mover(indice, 1)
                                                    }
                                                >
                                                    <ArrowDown aria-hidden="true" />
                                                </Button>
                                            </>
                                        )}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setEditando(puesto.id)
                                            }
                                        >
                                            Editar
                                            <span className="sr-only">
                                                {' '}
                                                el puesto {puesto.cargo}
                                            </span>
                                        </Button>
                                        <DialogoDeAccion
                                            disparador={
                                                <>
                                                    Quitar
                                                    <span className="sr-only">
                                                        {' '}
                                                        el puesto {puesto.cargo}
                                                    </span>
                                                </>
                                            }
                                            titulo={`¿Quitar el puesto ${puesto.cargo}?`}
                                            descripcion="Se borran el puesto y sus requisitos."
                                            accion={destroy.form({
                                                municipalidad: slug,
                                                convocatoria: convocatoria.id,
                                                puesto: puesto.id,
                                            })}
                                            etiquetaConfirmar="Quitar puesto"
                                            peligro
                                            camposConError={['fe_de_erratas']}
                                        >
                                            {(errores) => (
                                                <>
                                                    <input
                                                        type="hidden"
                                                        name="version"
                                                        value={
                                                            convocatoria.version
                                                        }
                                                    />
                                                    {conFeDeErratas && (
                                                        <CampoFeDeErratas
                                                            error={
                                                                errores.fe_de_erratas
                                                            }
                                                        />
                                                    )}
                                                </>
                                            )}
                                        </DialogoDeAccion>
                                    </div>
                                )}
                            </div>
                            <dl className="grid gap-3 sm:grid-cols-2">
                                <DatoDelPuesto
                                    termino="Órgano o unidad orgánica"
                                    valor={puesto.unidad_organica}
                                />
                                <DatoDelPuesto
                                    termino="Plazas"
                                    valor={String(puesto.plazas)}
                                />
                                <DatoDelPuesto
                                    termino="Remuneración mensual"
                                    valor={formatearRemuneracion(
                                        puesto.remuneracion_centimos,
                                    )}
                                />
                                <DatoDelPuesto
                                    termino="Lugar de prestación"
                                    valor={puesto.lugar_prestacion}
                                />
                                <DatoDelPuesto
                                    termino="Duración del contrato"
                                    valor={puesto.duracion_contrato}
                                />
                            </dl>
                            <RequisitosDelPuesto
                                puesto={puesto}
                                grupos={grupos}
                            />
                        </li>
                    ),
                )}
            </ol>

            {editando === 'nuevo' ? (
                <FormularioPuesto
                    slug={slug}
                    convocatoriaId={convocatoria.id}
                    version={convocatoria.version}
                    grupos={grupos}
                    conFeDeErratas={conFeDeErratas}
                    alTerminar={() => setEditando(null)}
                />
            ) : (
                editable && (
                    <div>
                        <Button
                            type="button"
                            onClick={() => setEditando('nuevo')}
                            className="w-full sm:w-auto"
                        >
                            <Plus aria-hidden="true" />
                            Agregar puesto
                        </Button>
                    </div>
                )
            )}
        </div>
    );
}
