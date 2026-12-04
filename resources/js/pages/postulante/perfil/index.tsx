import { Form, Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AvisoCambioCorreo from '@/components/aviso-cambio-correo';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import type { ErroresDelFormulario } from '@/components/dialogo-de-accion';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    formatearDiaDeCalendario,
    formatearFechaHora,
    formatearMesDeCalendario,
} from '@/lib/fecha';
import {
    create as crearExperiencia,
    edit as editarExperiencia,
} from '@/routes/postulante/experiencias';
import {
    create as crearFormacion,
    edit as editarFormacion,
} from '@/routes/postulante/formaciones';
import { update } from '@/routes/postulante/perfil';
import { store as solicitarCorreccion } from '@/routes/postulante/perfil/correcciones';
import { store as solicitarCambioCorreo } from '@/routes/postulante/perfil/correo';
import { store as solicitarEliminacion } from '@/routes/postulante/perfil/eliminacion';
import { send as reenviarVerificacion } from '@/routes/verification';

type Identidad = {
    dni: string;
    nombres: string;
    fecha_nacimiento: string;
};

type Contacto = {
    email: string;
    email_verificado: boolean;
    email_pendiente: string | null;
    celular: string;
};

type Formacion = {
    id: number;
    nivel: string;
    nivel_etiqueta: string;
    institucion: string;
    carrera: string;
    fecha_obtencion: string;
};

type Experiencia = {
    id: number;
    entidad: string;
    cargo: string;
    fecha_inicio: string;
    fecha_fin: string | null;
    actual: boolean;
    es_sector_publico: boolean;
};

type CorreccionPendiente = {
    id: number;
    campo_etiqueta: string;
    valor_solicitado: string;
    revision_vence_en: string;
};

type Props = {
    identidad: Identidad;
    contacto: Contacto;
    formaciones: Formacion[];
    experiencias: Experiencia[];
    topes: { formaciones: number; experiencias: number };
    correccionesPendientes: CorreccionPendiente[];
    eliminacionPendiente: boolean;
    /** Por qué todavía no puede eliminar su cuenta, o nulo (R-98). */
    eliminacionBloqueada: string | null;
    estadoVerificacion: string | null;
};

const CLASE_TARJETA =
    'rounded-xl border border-border bg-card p-5 sm:px-8 sm:py-7';

const CLASE_SOLO_LECTURA = 'bg-muted';

const CAMPOS_DE_IDENTIDAD = [
    { valor: 'dni', etiqueta: 'DNI' },
    { valor: 'nombres', etiqueta: 'Nombres y apellidos' },
    { valor: 'fecha_nacimiento', etiqueta: 'Fecha de nacimiento' },
] as const;

type CampoDeIdentidad = (typeof CAMPOS_DE_IDENTIDAD)[number]['valor'];

/**
 * Campos del pedido de corrección. El dato correcto cambia de tipo según lo que se corrige:
 * teclado numérico para el DNI y selector de fecha para el nacimiento.
 */
function CamposDeCorreccion({ errores }: { errores: ErroresDelFormulario }) {
    const [campo, setCampo] = useState<CampoDeIdentidad | ''>('');
    const invalido = (nombre: string) => (errores[nombre] ? true : undefined);

    return (
        <div className="grid gap-5">
            <Campo
                id="correccion-campo"
                etiqueta="Dato que quieres corregir"
                error={errores.campo}
            >
                {(describedBy) => (
                    <select
                        id="correccion-campo"
                        name="campo"
                        value={campo}
                        onChange={(evento) =>
                            setCampo(evento.target.value as CampoDeIdentidad)
                        }
                        required
                        className={CLASE_SELECT}
                        aria-invalid={invalido('campo')}
                        aria-describedby={describedBy}
                    >
                        <option value="" disabled>
                            Elige el dato
                        </option>
                        {CAMPOS_DE_IDENTIDAD.map((opcion) => (
                            <option key={opcion.valor} value={opcion.valor}>
                                {opcion.etiqueta}
                            </option>
                        ))}
                    </select>
                )}
            </Campo>

            <Campo
                id="correccion-valor"
                etiqueta="Dato correcto"
                ayuda={
                    campo === 'dni'
                        ? 'Los 8 dígitos de tu DNI.'
                        : 'Escríbelo tal como figura en tu DNI.'
                }
                error={errores.valor_solicitado}
            >
                {(describedBy) => (
                    <Input
                        key={campo}
                        id="correccion-valor"
                        name="valor_solicitado"
                        type={campo === 'fecha_nacimiento' ? 'date' : 'text'}
                        inputMode={campo === 'dni' ? 'numeric' : undefined}
                        maxLength={campo === 'dni' ? 8 : 150}
                        autoComplete="off"
                        required
                        className={campo === 'dni' ? 'font-mono' : undefined}
                        aria-invalid={invalido('valor_solicitado')}
                        aria-describedby={describedBy}
                    />
                )}
            </Campo>

            <Campo
                id="correccion-motivo"
                etiqueta="Motivo"
                ayuda="Cuéntanos qué está mal y por qué. No necesitas adjuntar documentos."
                error={errores.motivo}
            >
                {(describedBy) => (
                    <textarea
                        id="correccion-motivo"
                        name="motivo"
                        maxLength={2000}
                        rows={4}
                        required
                        className={CLASE_AREA_DE_TEXTO}
                        aria-invalid={invalido('motivo')}
                        aria-describedby={describedBy}
                    />
                )}
            </Campo>
        </div>
    );
}

function DatosPersonales({
    identidad,
    contacto,
    correccionesPendientes,
}: Pick<Props, 'identidad' | 'contacto' | 'correccionesPendientes'>) {
    return (
        <section aria-labelledby="datos-titulo" className={CLASE_TARJETA}>
            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="datos-titulo"
                    className="text-titulo-tarjeta font-semibold"
                >
                    Datos personales
                </h2>
                <Badge
                    variant={
                        contacto.email_verificado ? 'secondary' : 'outline'
                    }
                    className="h-6 rounded-full px-2.5"
                >
                    {contacto.email_verificado
                        ? 'Correo verificado'
                        : 'Correo sin verificar'}
                </Badge>
            </div>
            <p
                id="identidad-ayuda"
                className="mb-5 text-ayuda text-muted-foreground"
            >
                El DNI, los nombres y la fecha de nacimiento están protegidos.
                Si hay un error, solicita una corrección.
            </p>

            <div className="grid gap-5">
                <div className="grid gap-5 sm:grid-cols-2">
                    <Campo id="dni" etiqueta="DNI">
                        {() => (
                            <Input
                                id="dni"
                                readOnly
                                value={identidad.dni}
                                className={`${CLASE_SOLO_LECTURA} font-mono tracking-wide`}
                                aria-describedby="identidad-ayuda"
                            />
                        )}
                    </Campo>
                    <Campo id="fecha_nacimiento" etiqueta="Fecha de nacimiento">
                        {() => (
                            <Input
                                id="fecha_nacimiento"
                                readOnly
                                value={formatearDiaDeCalendario(
                                    identidad.fecha_nacimiento,
                                )}
                                className={CLASE_SOLO_LECTURA}
                                aria-describedby="identidad-ayuda"
                            />
                        )}
                    </Campo>
                </div>

                <Campo id="nombres" etiqueta="Nombres y apellidos">
                    {() => (
                        <Input
                            id="nombres"
                            readOnly
                            value={identidad.nombres}
                            className={CLASE_SOLO_LECTURA}
                            aria-describedby="identidad-ayuda"
                        />
                    )}
                </Campo>

                {correccionesPendientes.length > 0 && (
                    <div className="grid gap-2 rounded-lg border border-border bg-muted p-4 text-celda">
                        <h3 className="font-semibold">
                            Correcciones en revisión
                        </h3>
                        <ul className="grid gap-2">
                            {correccionesPendientes.map((solicitud) => (
                                <li key={solicitud.id} className="break-words">
                                    {solicitud.campo_etiqueta}: «
                                    {solicitud.valor_solicitado}». Te
                                    responderemos a más tardar el{' '}
                                    {formatearFechaHora(
                                        solicitud.revision_vence_en,
                                    )}{' '}
                                    (hora de Lima).
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div>
                    <DialogoDeAccion
                        disparador="Solicitar corrección de identidad"
                        titulo="Solicitar corrección de identidad"
                        descripcion="Un administrador de MuniCAS revisará tu pedido en un plazo de 5 días hábiles y podría escribirte para validarlo. Te avisaremos el resultado por correo."
                        accion={solicitarCorreccion.form()}
                        etiquetaConfirmar="Enviar solicitud"
                        varianteDisparador="link"
                        tamanoDisparador="default"
                        claseDisparador="h-11 px-0 font-semibold"
                        camposConError={['campo', 'valor_solicitado', 'motivo']}
                    >
                        {(errores) => <CamposDeCorreccion errores={errores} />}
                    </DialogoDeAccion>
                </div>

                <div className="grid gap-5 border-t border-border pt-5 sm:grid-cols-2">
                    <Form
                        {...update.form()}
                        options={{ preserveScroll: true }}
                        className="grid content-start gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Campo
                                    id="celular"
                                    etiqueta="Celular"
                                    ayuda="9 dígitos, empieza con 9."
                                    error={errors.celular}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="celular"
                                            name="celular"
                                            defaultValue={contacto.celular}
                                            inputMode="numeric"
                                            autoComplete="tel-national"
                                            maxLength={9}
                                            required
                                            className="font-mono tracking-wide"
                                            aria-invalid={
                                                errors.celular
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full sm:w-auto"
                                    >
                                        {processing && <Spinner />}
                                        Guardar celular
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>

                    <div className="grid content-start gap-2">
                        <Campo id="email-actual" etiqueta="Correo electrónico">
                            {() => (
                                <Input
                                    id="email-actual"
                                    readOnly
                                    value={contacto.email}
                                    className={CLASE_SOLO_LECTURA}
                                    aria-describedby={
                                        contacto.email_pendiente
                                            ? 'email-pendiente'
                                            : undefined
                                    }
                                />
                            )}
                        </Campo>

                        {contacto.email_pendiente && (
                            <AvisoCambioCorreo
                                id="email-pendiente"
                                emailPendiente={contacto.email_pendiente}
                            />
                        )}

                        <div>
                            <DialogoDeAccion
                                disparador="Cambiar correo"
                                titulo="Cambiar correo electrónico"
                                descripcion="Te enviaremos un enlace al correo nuevo. Tu correo actual sigue vigente hasta que lo confirmes, y le avisaremos del cambio."
                                accion={solicitarCambioCorreo.form()}
                                etiquetaConfirmar="Enviar enlace"
                                varianteDisparador="link"
                                tamanoDisparador="default"
                                claseDisparador="h-11 px-0 font-semibold"
                                camposConError={['email']}
                            >
                                {(errores) => (
                                    <Campo
                                        id="email-nuevo"
                                        etiqueta="Correo nuevo"
                                        error={errores.email}
                                    >
                                        {(describedBy) => (
                                            <Input
                                                id="email-nuevo"
                                                name="email"
                                                type="email"
                                                maxLength={255}
                                                autoComplete="email"
                                                required
                                                aria-invalid={
                                                    errores.email
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy}
                                            />
                                        )}
                                    </Campo>
                                )}
                            </DialogoDeAccion>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

function EncabezadoDeLista({
    id,
    titulo,
    registradas,
    tope,
    plural,
    agregar,
}: {
    id: string;
    titulo: string;
    registradas: number;
    tope: number;
    plural: string;
    agregar: ReturnType<typeof crearFormacion>;
}) {
    const lleno = registradas >= tope;

    return (
        <div className="mb-2 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id={id} className="text-titulo-tarjeta font-semibold">
                    {titulo}
                </h2>
                <p
                    id={`${id}-tope`}
                    className="text-ayuda text-muted-foreground"
                >
                    {lleno
                        ? `Llegaste al máximo de ${tope} ${plural}. Elimina una para agregar otra.`
                        : `${registradas} de ${tope} ${plural} registradas.`}
                </p>
            </div>
            {lleno ? (
                <Button
                    variant="outline"
                    disabled
                    className="w-full sm:w-auto"
                    aria-describedby={`${id}-tope`}
                >
                    <Plus aria-hidden="true" />
                    Agregar
                </Button>
            ) : (
                <Button variant="outline" asChild className="w-full sm:w-auto">
                    <Link href={agregar}>
                        <Plus aria-hidden="true" />
                        Agregar
                        <span className="sr-only"> {titulo.toLowerCase()}</span>
                    </Link>
                </Button>
            )}
        </div>
    );
}

function Formaciones({
    formaciones,
    tope,
}: {
    formaciones: Formacion[];
    tope: number;
}) {
    return (
        <section aria-labelledby="formacion-titulo" className={CLASE_TARJETA}>
            <EncabezadoDeLista
                id="formacion-titulo"
                titulo="Formación académica"
                registradas={formaciones.length}
                tope={tope}
                plural="formaciones"
                agregar={crearFormacion()}
            />

            {formaciones.length === 0 ? (
                <p className="pt-4 text-ayuda text-muted-foreground">
                    Aún no registras tu formación. Agrégala para que figure en
                    tus postulaciones.
                </p>
            ) : (
                <ul>
                    {formaciones.map((formacion) => (
                        <li
                            key={formacion.id}
                            className="flex flex-col gap-3 border-t border-border py-4 first:border-t-0 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div className="min-w-0">
                                <p className="font-semibold break-words">
                                    {formacion.carrera}
                                </p>
                                <p className="text-celda break-words text-foreground">
                                    {formacion.institucion} ·{' '}
                                    {formacion.nivel_etiqueta}
                                </p>
                                <p className="text-ayuda text-muted-foreground">
                                    Obtenido en{' '}
                                    {formatearMesDeCalendario(
                                        formacion.fecha_obtencion,
                                    )}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                asChild
                                className="w-full shrink-0 sm:w-auto"
                            >
                                <Link href={editarFormacion(formacion.id)}>
                                    Editar
                                    <span className="sr-only">
                                        {' '}
                                        {formacion.carrera}
                                    </span>
                                </Link>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function periodo(experiencia: Experiencia): string {
    const inicio = formatearMesDeCalendario(experiencia.fecha_inicio);

    if (experiencia.actual || !experiencia.fecha_fin) {
        return `${inicio} – actualidad`;
    }

    return `${inicio} – ${formatearMesDeCalendario(experiencia.fecha_fin)}`;
}

function Experiencias({
    experiencias,
    tope,
}: {
    experiencias: Experiencia[];
    tope: number;
}) {
    return (
        <section aria-labelledby="experiencia-titulo" className={CLASE_TARJETA}>
            <EncabezadoDeLista
                id="experiencia-titulo"
                titulo="Experiencia laboral"
                registradas={experiencias.length}
                tope={tope}
                plural="experiencias"
                agregar={crearExperiencia()}
            />

            {experiencias.length === 0 ? (
                <p className="pt-4 text-ayuda text-muted-foreground">
                    Aún no registras experiencia laboral. Agrégala para que
                    figure en tus postulaciones.
                </p>
            ) : (
                <ul>
                    {experiencias.map((experiencia) => (
                        <li
                            key={experiencia.id}
                            className="flex flex-col gap-3 border-t border-border py-4 first:border-t-0 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div className="min-w-0">
                                <p className="font-semibold break-words">
                                    {experiencia.cargo}
                                </p>
                                <p className="text-celda break-words text-foreground">
                                    {experiencia.entidad} ·{' '}
                                    {experiencia.es_sector_publico
                                        ? 'Sector público'
                                        : 'Sector privado'}
                                </p>
                                <p className="text-ayuda text-muted-foreground">
                                    {periodo(experiencia)}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                asChild
                                className="w-full shrink-0 sm:w-auto"
                            >
                                <Link href={editarExperiencia(experiencia.id)}>
                                    Editar
                                    <span className="sr-only">
                                        {' '}
                                        {experiencia.cargo}
                                    </span>
                                </Link>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export function EliminarCuenta({
    pendiente,
    bloqueo,
}: {
    pendiente: boolean;
    bloqueo: string | null;
}) {
    return (
        <section aria-labelledby="cuenta-titulo" className={CLASE_TARJETA}>
            <h2
                id="cuenta-titulo"
                className="mb-2 text-titulo-tarjeta font-semibold"
            >
                Eliminar mi cuenta
            </h2>
            <p className="mb-4 max-w-[600px] text-cuerpo text-foreground">
                Tus datos de perfil y tus borradores se eliminan de la
                aplicación y no podrás volver a ingresar. Las postulaciones que
                enviaste se conservan bloqueadas por el plazo del proceso y
                luego se eliminan. Un administrador revisará la solicitud.
            </p>

            {pendiente ? (
                <p className="rounded-lg border border-border bg-muted p-4 text-cuerpo">
                    Tu solicitud de eliminación está en revisión. Te avisaremos
                    por correo cuando la resolvamos.
                </p>
            ) : bloqueo ? (
                <p className="rounded-lg border border-border bg-muted p-4 text-cuerpo">
                    {bloqueo}
                </p>
            ) : (
                <DialogoDeAccion
                    disparador="Solicitar eliminación"
                    titulo="¿Solicitar la eliminación de tu cuenta?"
                    descripcion="Si se aprueba, se eliminan de la aplicación los datos de tu perfil (DNI, nombres, correo, celular, formación y experiencia) y tus borradores sin enviar, y ya no podrás iniciar sesión. Las postulaciones que enviaste, con sus documentos, quedan bloqueadas: solo las ve quien las necesita para el concurso y la auditoría, y se eliminan al cumplir el plazo de conservación. Las copias de respaldo cifradas de lo eliminado se eliminan automáticamente en un máximo de 30 días. No se puede deshacer."
                    accion={solicitarEliminacion.form()}
                    etiquetaConfirmar="Solicitar eliminación"
                    peligro
                    tamanoDisparador="default"
                    claseDisparador="w-full sm:w-auto"
                    camposConError={['motivo']}
                >
                    {(errores) => (
                        <Campo
                            id="eliminacion-motivo"
                            etiqueta="Motivo (opcional)"
                            error={errores.motivo}
                        >
                            {(describedBy) => (
                                <textarea
                                    id="eliminacion-motivo"
                                    name="motivo"
                                    maxLength={2000}
                                    rows={3}
                                    className={CLASE_AREA_DE_TEXTO}
                                    aria-invalid={
                                        errores.motivo ? true : undefined
                                    }
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>
                    )}
                </DialogoDeAccion>
            )}
        </section>
    );
}

/**
 * Sin el correo verificado puede editar su perfil, pero no postular (FR-012).
 */
function AvisoDeVerificacion({
    email,
    enlaceReenviado,
}: {
    email: string;
    enlaceReenviado: boolean;
}) {
    return (
        <Alert variant="warning" aria-labelledby="verificacion-titulo">
            <AlertTitle
                id="verificacion-titulo"
                className="line-clamp-none font-semibold"
            >
                Verifica tu correo para poder postular
            </AlertTitle>
            <AlertDescription className="gap-3">
                <p className="break-words">
                    Te enviamos un enlace a <strong>{email}</strong>. Ábrelo
                    desde ese correo para verificar tu cuenta; vale 60 minutos.
                    Si no lo encuentras, revisa la carpeta de correo no deseado
                    o pide uno nuevo. Mientras tanto puedes completar tu perfil.
                </p>
                {enlaceReenviado && (
                    <p role="status" className="font-medium">
                        Te enviamos un nuevo enlace de verificación.
                    </p>
                )}
                <Form {...reenviarVerificacion.form()}>
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing}
                            className="w-full sm:w-auto"
                        >
                            {processing && <Spinner />}
                            Reenviar correo de verificación
                        </Button>
                    )}
                </Form>
            </AlertDescription>
        </Alert>
    );
}

export default function PerfilDelPostulante({
    identidad,
    contacto,
    formaciones,
    experiencias,
    topes,
    correccionesPendientes,
    eliminacionPendiente,
    eliminacionBloqueada,
    estadoVerificacion,
}: Props) {
    return (
        <>
            <Head title="Mi perfil" />

            <div className="flex flex-col gap-5">
                <header className="space-y-1.5">
                    <h1 className="text-titulo-pagina font-bold">Mi perfil</h1>
                    <p className="text-cuerpo text-foreground">
                        Esta información se usará en todas tus postulaciones.
                    </p>
                </header>

                {!contacto.email_verificado && (
                    <AvisoDeVerificacion
                        email={contacto.email}
                        enlaceReenviado={
                            estadoVerificacion === 'verification-link-sent'
                        }
                    />
                )}

                <DatosPersonales
                    identidad={identidad}
                    contacto={contacto}
                    correccionesPendientes={correccionesPendientes}
                />
                <Formaciones
                    formaciones={formaciones}
                    tope={topes.formaciones}
                />
                <Experiencias
                    experiencias={experiencias}
                    tope={topes.experiencias}
                />
                <EliminarCuenta
                    pendiente={eliminacionPendiente}
                    bloqueo={eliminacionBloqueada}
                />
            </div>
        </>
    );
}
