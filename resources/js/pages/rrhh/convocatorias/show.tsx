import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import DatosConvocatoria from '@/components/convocatorias/datos-convocatoria';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import ListaDePuestos from '@/components/convocatorias/lista-de-puestos';
import Pestanas from '@/components/convocatorias/pestanas';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import { destroy, index, show } from '@/routes/rrhh/convocatorias';
import type {
    ConvocatoriaDelPanel,
    EdicionPermitida,
    OpcionDeGrupo,
} from '@/types/convocatorias';

type Props = {
    convocatoria: ConvocatoriaDelPanel;
    edicion: EdicionPermitida;
    grupos: OpcionDeGrupo[];
    hora_servidor: string;
};

const MOTIVO_SOLO_LECTURA = 'motivo-solo-lectura';

const AVISOS_DE_EDICION: Record<EdicionPermitida, string | null> = {
    libre: null,
    con_fe_de_erratas:
        'La convocatoria está publicada: cada cambio exige una fe de erratas.',
    solo_posteriores:
        'La postulación ya empezó: los puestos, requisitos, evaluación y documentos quedaron fijos.',
    ninguna: 'La convocatoria terminó: ya no se puede editar.',
};

/**
 * Detalle de una convocatoria en el panel, con pestañas (FR-001 a FR-006). Lo que se puede
 * editar sale de `edicion` (estado efectivo con la hora de la BD); el servidor vuelve a
 * decidirlo con la guarda de R-66.
 */
export default function DetalleDeConvocatoria({
    convocatoria,
    edicion,
    grupos,
}: Props) {
    const { municipalidadSlug, municipalidadEstado } = usePage().props;
    const slug = municipalidadSlug ?? '';
    const [pestana, setPestana] = useState('datos');
    const suspendida = municipalidadEstado === 'suspendida';
    const editable = !suspendida && edicion === 'libre';
    const motivo = editable ? undefined : MOTIVO_SOLO_LECTURA;
    const aviso = suspendida
        ? 'Las acciones están deshabilitadas: la municipalidad está suspendida y solo se permite consultar.'
        : AVISOS_DE_EDICION[edicion];

    setLayoutProps({
        breadcrumbs: [
            { title: 'Convocatorias', href: index(slug) },
            {
                title: convocatoria.codigo,
                href: show({
                    municipalidad: slug,
                    convocatoria: convocatoria.id,
                }),
            },
        ],
    });

    return (
        <>
            <Head title={convocatoria.codigo} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-2">
                        <h1 className="font-mono text-titulo-pagina font-bold break-words">
                            {convocatoria.codigo}
                        </h1>
                        <EstadoDeLaConvocatoria
                            estado={convocatoria.estado_efectivo}
                            etiqueta={convocatoria.estado_etiqueta}
                        />
                        {aviso && (
                            <p
                                id={MOTIVO_SOLO_LECTURA}
                                className="text-ayuda font-medium text-warning"
                            >
                                {aviso}
                            </p>
                        )}
                    </div>
                    {convocatoria.estado === 'borrador' &&
                        convocatoria.publicada_en === null && (
                            <DialogoDeAccion
                                disparador="Eliminar borrador"
                                titulo={`¿Eliminar el borrador ${convocatoria.codigo}?`}
                                descripcion="Se borran la convocatoria, sus puestos y sus requisitos. No se puede deshacer."
                                accion={destroy.form({
                                    municipalidad: slug,
                                    convocatoria: convocatoria.id,
                                })}
                                etiquetaConfirmar="Eliminar borrador"
                                peligro
                                claseDisparador="w-full sm:w-auto"
                                motivoDeshabilitado={
                                    suspendida ? MOTIVO_SOLO_LECTURA : undefined
                                }
                            />
                        )}
                </header>

                <Pestanas
                    etiqueta="Secciones de la convocatoria"
                    activa={pestana}
                    alCambiar={setPestana}
                    pestanas={[
                        {
                            id: 'datos',
                            titulo: 'Datos',
                            contenido: (
                                <DatosConvocatoria
                                    slug={slug}
                                    convocatoria={convocatoria}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                        {
                            id: 'puestos',
                            titulo: `Puestos (${convocatoria.puestos.length})`,
                            contenido: (
                                <ListaDePuestos
                                    slug={slug}
                                    convocatoria={convocatoria}
                                    grupos={grupos}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                    ]}
                />
            </div>
        </>
    );
}
