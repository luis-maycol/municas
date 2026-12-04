import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ComunicadosDeLaConvocatoria from '@/components/convocatorias/comunicados-de-la-convocatoria';
import DatosConvocatoria from '@/components/convocatorias/datos-convocatoria';
import DialogoDeCancelacion from '@/components/convocatorias/dialogo-de-cancelacion';
import DocumentosConvocatoria from '@/components/convocatorias/documentos-convocatoria';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import FormularioComite from '@/components/convocatorias/formulario-comite';
import FormularioCronograma from '@/components/convocatorias/formulario-cronograma';
import FormularioEtapasPosteriores from '@/components/convocatorias/formulario-etapas-posteriores';
import FormularioEvaluacion from '@/components/convocatorias/formulario-evaluacion';
import FormularioProrroga from '@/components/convocatorias/formulario-prorroga';
import ListaDePuestos from '@/components/convocatorias/lista-de-puestos';
import Pestanas from '@/components/convocatorias/pestanas';
import PostulacionesDeLaConvocatoria from '@/components/convocatorias/postulaciones-de-la-convocatoria';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import { Campo } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { finDePlazo } from '@/lib/fecha';
import {
    copiar,
    destroy,
    index,
    publicar,
    show,
} from '@/routes/rrhh/convocatorias';
import type {
    ComunicadoDelPanel,
    ConvocatoriaDelPanel,
    CronogramaDelFormulario,
    DocumentoDelPanel,
    EdicionPermitida,
    EstadoConvocatoria,
    EtapaDeEvaluacion,
    MiembroDelComite,
    OpcionDeCargo,
    OpcionDeGrupo,
    PersonaDelPersonal,
    ProrrogaDisponible,
    TipoEtapaEvaluacion,
} from '@/types/convocatorias';

type Props = {
    convocatoria: ConvocatoriaDelPanel;
    edicion: EdicionPermitida;
    grupos: OpcionDeGrupo[];
    cargos: OpcionDeCargo[];
    cronograma: CronogramaDelFormulario;
    evaluacion: Record<TipoEtapaEvaluacion, EtapaDeEvaluacion | null>;
    comite: MiembroDelComite[];
    personal: PersonaDelPersonal[];
    documentos: DocumentoDelPanel[];
    comunicados: ComunicadoDelPanel[];
    faltantes_para_publicar: string[];
    prorroga: ProrrogaDisponible;
    documento_max_bytes: number;
    hora_servidor: string;
};

const MOTIVO_SOLO_LECTURA = 'motivo-solo-lectura';

/** Estados desde los que RRHH puede cancelar (FR-017, FR-027). */
const ESTADOS_CANCELABLES: EstadoConvocatoria[] = [
    'publicada',
    'en_postulacion',
    'cerrada',
    'en_evaluacion',
];

const AVISOS_DE_EDICION: Record<EdicionPermitida, string | null> = {
    libre: null,
    con_fe_de_erratas:
        'La convocatoria está publicada y la postulación aún no empieza: cada cambio exige una fe de erratas, que se publica con él.',
    solo_posteriores:
        'La postulación ya empezó: los puestos, requisitos, evaluación y documentos quedaron fijos.',
    ninguna: 'La convocatoria terminó: ya no se puede editar.',
};

function ListaDeFaltantes({ faltantes }: { faltantes: string[] }) {
    return (
        <ul className="ml-5 list-disc">
            {faltantes.map((faltante) => (
                <li key={faltante}>{faltante}</li>
            ))}
        </ul>
    );
}

/**
 * Detalle de una convocatoria en el panel (FR-001 a FR-027): pestañas de datos, puestos,
 * cronograma, evaluación, comité, documentos y, fuera del borrador, comunicados y postulaciones; la lista de lo
 * que falta para publicar, la publicación y la cancelación; desde el inicio de la postulación, la pestaña «Prórroga y fechas» con la
 * prórroga (o la reapertura tras una suspensión) y el cambio de etapas posteriores. Lo que se
 * puede editar sale de `edicion` y `prorroga` (estado efectivo con la hora de la BD); el
 * servidor vuelve a decidirlo con la guarda de R-66.
 */
export default function DetalleDeConvocatoria({
    convocatoria,
    edicion,
    grupos,
    cargos,
    cronograma,
    evaluacion,
    comite,
    personal,
    documentos,
    comunicados,
    faltantes_para_publicar: faltantes,
    prorroga,
    documento_max_bytes: maximoBytes,
}: Props) {
    const { municipalidadSlug, municipalidadEstado, errors } = usePage().props;
    const slug = municipalidadSlug ?? '';
    const [pestana, setPestana] = useState('datos');
    const suspendida = municipalidadEstado === 'suspendida';
    const esBorrador = convocatoria.estado === 'borrador';
    const conFeDeErratas = edicion === 'con_fe_de_erratas';
    const editable =
        !suspendida && (edicion === 'libre' || edicion === 'con_fe_de_erratas');
    const motivo = editable ? undefined : MOTIVO_SOLO_LECTURA;
    const motivoDelComite =
        !suspendida && edicion !== 'ninguna' ? undefined : MOTIVO_SOLO_LECTURA;
    const aviso = suspendida
        ? 'Las acciones están deshabilitadas: la municipalidad está suspendida y solo se permite consultar.'
        : AVISOS_DE_EDICION[edicion];
    const erroresDeLaPagina = Object.entries(
        errors as Record<string, string | undefined>,
    )
        .filter(([clave]) => clave.startsWith('faltantes.'))
        .map(([, mensaje]) => mensaje as string);
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const conProrroga = prorroga.disponible || prorroga.reapertura;
    const conPosteriores = edicion === 'solo_posteriores';
    const motivoDeFechas = suspendida ? MOTIVO_SOLO_LECTURA : undefined;
    const cancelable = ESTADOS_CANCELABLES.includes(convocatoria.estado);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Convocatorias', href: index(slug) },
            { title: convocatoria.codigo, href: show(argumentos) },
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
                        {convocatoria.postulacion_cierre_en && (
                            <p className="text-ayuda text-muted-foreground">
                                <span className="font-semibold text-foreground">
                                    Cierre vigente:
                                </span>{' '}
                                {finDePlazo(convocatoria.postulacion_cierre_en)}{' '}
                                (hora de Lima)
                            </p>
                        )}
                        {aviso && (
                            <p
                                id={MOTIVO_SOLO_LECTURA}
                                className="text-ayuda font-medium text-warning"
                            >
                                {aviso}
                            </p>
                        )}
                    </div>
                    <DialogoDeAccion
                        disparador="Nueva convocatoria a partir de esta"
                        titulo="Nueva convocatoria a partir de esta"
                        descripcion={
                            <>
                                Se crea un borrador con el objeto, las
                                bonificaciones, los puestos con sus requisitos y
                                la configuración de la evaluación. No se copian
                                las fechas del cronograma, el comité, los
                                documentos, los comunicados ni las prórrogas.
                                Esta convocatoria no cambia.
                            </>
                        }
                        accion={copiar.form(argumentos)}
                        etiquetaConfirmar="Crear borrador"
                        camposConError={['codigo']}
                        tamanoDisparador="default"
                        claseDisparador="w-full sm:w-auto"
                        motivoDeshabilitado={
                            suspendida ? MOTIVO_SOLO_LECTURA : undefined
                        }
                    >
                        {(errores) => (
                            <Campo
                                id="copia-codigo"
                                etiqueta="Código de la convocatoria nueva"
                                ayuda="Por ejemplo, CAS N.° 010-2026-MDS/CS. Máximo 60 caracteres; no puede repetirse en la municipalidad."
                                error={errores.codigo}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="copia-codigo"
                                        name="codigo"
                                        maxLength={60}
                                        required
                                        aria-invalid={
                                            errores.codigo ? true : undefined
                                        }
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        )}
                    </DialogoDeAccion>
                    {cancelable && (
                        <DialogoDeCancelacion
                            slug={slug}
                            convocatoriaId={convocatoria.id}
                            codigo={convocatoria.codigo}
                            version={convocatoria.version}
                            documentos={documentos}
                            maximoBytes={maximoBytes}
                            motivoDeshabilitado={
                                suspendida ? MOTIVO_SOLO_LECTURA : undefined
                            }
                        />
                    )}
                    {esBorrador && (
                        <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                            {convocatoria.publicada_en === null && (
                                <DialogoDeAccion
                                    disparador="Eliminar borrador"
                                    titulo={`¿Eliminar el borrador ${convocatoria.codigo}?`}
                                    descripcion="Se borran la convocatoria, sus puestos, requisitos, comité y documentos. No se puede deshacer."
                                    accion={destroy.form(argumentos)}
                                    etiquetaConfirmar="Eliminar borrador"
                                    peligro
                                    claseDisparador="w-full sm:w-auto"
                                    tamanoDisparador="default"
                                    motivoDeshabilitado={
                                        suspendida
                                            ? MOTIVO_SOLO_LECTURA
                                            : undefined
                                    }
                                />
                            )}
                            <DialogoDeAccion
                                disparador="Publicar"
                                titulo={`¿Publicar ${convocatoria.codigo}?`}
                                descripcion={
                                    faltantes.length > 0 ? (
                                        <>
                                            Aún no se puede publicar. Falta:
                                            <ListaDeFaltantes
                                                faltantes={faltantes}
                                            />
                                        </>
                                    ) : (
                                        'Pasará a «Publicada» y aparecerá en el portal público. Desde entonces, cada cambio exigirá una fe de erratas y, desde el inicio de la postulación, los puestos, requisitos, evaluación y documentos quedarán fijos.'
                                    )
                                }
                                accion={publicar.form(argumentos)}
                                etiquetaConfirmar="Publicar convocatoria"
                                confirmarDeshabilitado={faltantes.length > 0}
                                varianteDisparador="default"
                                tamanoDisparador="default"
                                claseDisparador="w-full sm:w-auto"
                                motivoDeshabilitado={
                                    suspendida ? MOTIVO_SOLO_LECTURA : undefined
                                }
                            >
                                <input
                                    type="hidden"
                                    name="version"
                                    value={convocatoria.version}
                                />
                            </DialogoDeAccion>
                        </div>
                    )}
                </header>

                {esBorrador && faltantes.length > 0 && (
                    <Alert>
                        <AlertTitle>Para publicar falta</AlertTitle>
                        <AlertDescription>
                            <ListaDeFaltantes faltantes={faltantes} />
                        </AlertDescription>
                    </Alert>
                )}

                {prorroga.reapertura && (
                    <Alert variant="warning">
                        <AlertTitle>Se puede reabrir la postulación</AlertTitle>
                        <AlertDescription>
                            <p>
                                La municipalidad estuvo suspendida durante la
                                postulación y la evaluación curricular aún no
                                empieza: una prórroga con motivo y sustento
                                devuelve la convocatoria a «En postulación».
                                Está en la pestaña «Prórroga y fechas».
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                {erroresDeLaPagina.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>
                            {esBorrador
                                ? 'No se publicó'
                                : 'El cambio no se guardó'}
                        </AlertTitle>
                        <AlertDescription>
                            <p role="alert">
                                {esBorrador
                                    ? 'Aún no se puede publicar. Falta:'
                                    : 'La convocatoria publicada debe seguir completa:'}
                            </p>
                            <ListaDeFaltantes faltantes={erroresDeLaPagina} />
                        </AlertDescription>
                    </Alert>
                )}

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
                                    conFeDeErratas={conFeDeErratas}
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
                                    conFeDeErratas={conFeDeErratas}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                        {
                            id: 'cronograma',
                            titulo: 'Cronograma',
                            contenido: (
                                <FormularioCronograma
                                    slug={slug}
                                    convocatoriaId={convocatoria.id}
                                    version={convocatoria.version}
                                    cronograma={cronograma}
                                    conFeDeErratas={conFeDeErratas}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                        {
                            id: 'evaluacion',
                            titulo: 'Evaluación',
                            contenido: (
                                <FormularioEvaluacion
                                    slug={slug}
                                    convocatoriaId={convocatoria.id}
                                    version={convocatoria.version}
                                    evaluacion={evaluacion}
                                    conFeDeErratas={conFeDeErratas}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                        {
                            id: 'comite',
                            titulo: 'Comité',
                            contenido: (
                                <FormularioComite
                                    slug={slug}
                                    convocatoriaId={convocatoria.id}
                                    version={convocatoria.version}
                                    comite={comite}
                                    personal={personal}
                                    cargos={cargos}
                                    esBorrador={esBorrador}
                                    motivoSoloLectura={
                                        esBorrador ? motivo : motivoDelComite
                                    }
                                />
                            ),
                        },
                        {
                            id: 'documentos',
                            titulo: `Documentos (${documentos.length})`,
                            contenido: (
                                <DocumentosConvocatoria
                                    slug={slug}
                                    convocatoriaId={convocatoria.id}
                                    documentos={documentos}
                                    maximoBytes={maximoBytes}
                                    esBorrador={esBorrador}
                                    conFeDeErratas={conFeDeErratas}
                                    motivoSoloLectura={motivo}
                                />
                            ),
                        },
                        ...(esBorrador
                            ? []
                            : [
                                  {
                                      id: 'comunicados',
                                      titulo: `Comunicados (${comunicados.length})`,
                                      contenido: (
                                          <ComunicadosDeLaConvocatoria
                                              slug={slug}
                                              convocatoriaId={convocatoria.id}
                                              comunicados={comunicados}
                                              documentos={documentos}
                                              maximoBytes={maximoBytes}
                                              motivoSoloLectura={motivoDeFechas}
                                          />
                                      ),
                                  },
                                  {
                                      id: 'postulaciones',
                                      titulo: 'Postulaciones',
                                      contenido: (
                                          <PostulacionesDeLaConvocatoria
                                              slug={slug}
                                              convocatoriaId={convocatoria.id}
                                          />
                                      ),
                                  },
                              ]),
                        ...(conProrroga || conPosteriores
                            ? [
                                  {
                                      id: 'prorroga',
                                      titulo: 'Prórroga y fechas',
                                      contenido: (
                                          <div className="grid gap-10">
                                              {conProrroga && (
                                                  <FormularioProrroga
                                                      slug={slug}
                                                      convocatoriaId={
                                                          convocatoria.id
                                                      }
                                                      version={
                                                          convocatoria.version
                                                      }
                                                      cronograma={cronograma}
                                                      documentos={documentos}
                                                      maximoBytes={maximoBytes}
                                                      reapertura={
                                                          prorroga.reapertura
                                                      }
                                                      motivoSoloLectura={
                                                          motivoDeFechas
                                                      }
                                                  />
                                              )}
                                              {conPosteriores && (
                                                  <section
                                                      aria-labelledby="titulo-posteriores"
                                                      className="grid gap-4"
                                                  >
                                                      <h2
                                                          id="titulo-posteriores"
                                                          className="text-titulo-tarjeta font-semibold"
                                                      >
                                                          Cambiar etapas
                                                          posteriores
                                                      </h2>
                                                      <FormularioEtapasPosteriores
                                                          slug={slug}
                                                          convocatoriaId={
                                                              convocatoria.id
                                                          }
                                                          version={
                                                              convocatoria.version
                                                          }
                                                          cronograma={
                                                              cronograma
                                                          }
                                                          motivoSoloLectura={
                                                              motivoDeFechas
                                                          }
                                                      />
                                                  </section>
                                              )}
                                          </div>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </div>
        </>
    );
}
