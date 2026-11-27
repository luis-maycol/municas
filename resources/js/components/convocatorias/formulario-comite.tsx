import { Form } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import GrupoDeFormulario, {
    CLASE_DOS_COLUMNAS,
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearDiaDeCalendario } from '@/lib/fecha';
import { reemplazar, update } from '@/routes/rrhh/comite';
import type {
    CargoComite,
    MiembroDelComite,
    OpcionDeCargo,
    PersonaDelPersonal,
} from '@/types/convocatorias';

/** Campo del formulario del borrador para cada cargo. */
const CAMPO_DEL_CARGO: Record<CargoComite, string> = {
    presidente: 'presidente_id',
    secretario: 'secretario_id',
    vocal: 'vocal_id',
    representante_area_usuaria: 'representante_id',
};

type Props = {
    slug: string;
    convocatoriaId: number;
    version: number;
    comite: MiembroDelComite[];
    personal: PersonaDelPersonal[];
    cargos: OpcionDeCargo[];
    esBorrador: boolean;
    motivoSoloLectura?: string;
};

function SelectorDePersona({
    id,
    nombre,
    valor,
    personal,
    opcional = false,
    error,
}: {
    id: string;
    nombre: string;
    valor?: number;
    personal: PersonaDelPersonal[];
    opcional?: boolean;
    error?: string;
}) {
    return (
        <select
            id={id}
            name={nombre}
            defaultValue={valor ?? ''}
            required={!opcional}
            className={CLASE_SELECT}
            aria-invalid={error ? true : undefined}
            aria-describedby={error ? `${id}-error` : undefined}
        >
            <option value="">
                {opcional ? 'Sin representante' : 'Elegir a una persona'}
            </option>
            {personal.map((persona) => (
                <option key={persona.id} value={persona.id}>
                    {persona.nombre} ({persona.rol_etiqueta})
                </option>
            ))}
        </select>
    );
}

/**
 * Pestaña «Comité» (FR-013, FR-014, R-75). En borrador se guarda completo; después de publicar,
 * cada miembro se reemplaza con una nueva resolución. Avisa si un miembro tiene la cuenta
 * desactivada. El portal nunca muestra el comité.
 */
export default function FormularioComite({
    slug,
    convocatoriaId,
    version,
    comite,
    personal,
    cargos,
    esBorrador,
    motivoSoloLectura,
}: Props) {
    const argumentos = { municipalidad: slug, convocatoria: convocatoriaId };
    const miembroDe = (cargo: CargoComite) =>
        comite.find((miembro) => miembro.cargo === cargo);
    const resolucion = comite[0];
    const desactivados = comite.filter((miembro) => miembro.desactivado);

    const avisoDeDesactivados = desactivados.length > 0 && (
        <Alert>
            <AlertTriangle aria-hidden="true" />
            <AlertDescription>
                <p>
                    Con la cuenta desactivada:{' '}
                    {desactivados
                        .map(
                            (miembro) =>
                                `${miembro.nombre} (${miembro.cargo_etiqueta})`,
                        )
                        .join(', ')}
                    .{' '}
                    {esBorrador
                        ? 'Hay que elegir a otra persona antes de publicar.'
                        : 'Conviene reemplazarlo con una nueva resolución.'}
                </p>
            </AlertDescription>
        </Alert>
    );

    if (!esBorrador) {
        return (
            <div className="grid max-w-[880px] gap-4">
                {avisoDeDesactivados}
                <ul className="grid gap-3">
                    {cargos.map((cargo) => {
                        const miembro = miembroDe(cargo.valor);

                        return (
                            <li
                                key={cargo.valor}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4"
                            >
                                <div className="min-w-0">
                                    <p className="text-ayuda text-muted-foreground">
                                        {cargo.etiqueta}
                                    </p>
                                    <p className="font-semibold break-words">
                                        {miembro?.nombre ?? 'Sin asignar'}
                                        {miembro?.desactivado &&
                                            ' (desactivado)'}
                                    </p>
                                    {miembro && (
                                        <p className="text-ayuda text-muted-foreground">
                                            {miembro.resolucion_numero}, del{' '}
                                            {formatearDiaDeCalendario(
                                                miembro.resolucion_fecha,
                                            )}
                                        </p>
                                    )}
                                </div>
                                <DialogoDeAccion
                                    disparador={
                                        <>
                                            Reemplazar
                                            <span className="sr-only">
                                                {' '}
                                                al {cargo.etiqueta}
                                            </span>
                                        </>
                                    }
                                    titulo={`Reemplazar al ${cargo.etiqueta.toLowerCase()} del comité`}
                                    descripcion="El cambio se registra con una nueva resolución de gerencia municipal y queda en la auditoría con el miembro anterior y el nuevo."
                                    accion={reemplazar.form(argumentos)}
                                    etiquetaConfirmar="Reemplazar miembro"
                                    camposConError={[
                                        'user_id',
                                        'resolucion_numero',
                                        'resolucion_fecha',
                                    ]}
                                    motivoDeshabilitado={motivoSoloLectura}
                                >
                                    {(errores) => (
                                        <>
                                            <input
                                                type="hidden"
                                                name="cargo"
                                                value={cargo.valor}
                                            />
                                            <input
                                                type="hidden"
                                                name="version"
                                                value={version}
                                            />
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`reemplazo-${cargo.valor}`}
                                                >
                                                    Nueva persona
                                                </Label>
                                                <SelectorDePersona
                                                    id={`reemplazo-${cargo.valor}`}
                                                    nombre="user_id"
                                                    personal={personal}
                                                    error={errores.user_id}
                                                />
                                                <InputError
                                                    id={`reemplazo-${cargo.valor}-error`}
                                                    role="alert"
                                                    message={errores.user_id}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`resolucion-${cargo.valor}`}
                                                >
                                                    Número de la resolución
                                                </Label>
                                                <Input
                                                    id={`resolucion-${cargo.valor}`}
                                                    name="resolucion_numero"
                                                    maxLength={80}
                                                    required
                                                    aria-invalid={
                                                        errores.resolucion_numero
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    role="alert"
                                                    message={
                                                        errores.resolucion_numero
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`fecha-${cargo.valor}`}
                                                >
                                                    Fecha de la resolución
                                                </Label>
                                                <Input
                                                    id={`fecha-${cargo.valor}`}
                                                    name="resolucion_fecha"
                                                    type="date"
                                                    required
                                                    aria-invalid={
                                                        errores.resolucion_fecha
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    role="alert"
                                                    message={
                                                        errores.resolucion_fecha
                                                    }
                                                />
                                            </div>
                                        </>
                                    )}
                                </DialogoDeAccion>
                            </li>
                        );
                    })}
                </ul>
            </div>
        );
    }

    return (
        <Form
            {...update.form(argumentos)}
            options={{ preserveScroll: true, preserveState: true }}
            className={CLASE_FORMULARIO_DEL_PANEL}
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;

                return (
                    <fieldset
                        disabled={motivoSoloLectura !== undefined}
                        className="grid min-w-0 gap-6"
                    >
                        <input type="hidden" name="version" value={version} />
                        {avisoDeDesactivados}
                        {errors.version && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">{errors.version}</p>
                                </AlertDescription>
                            </Alert>
                        )}

                        <GrupoDeFormulario
                            titulo="Miembros"
                            descripcion="Personal activo de la municipalidad, una persona distinta por cargo. El representante del área usuaria es opcional."
                        >
                            <div className={CLASE_DOS_COLUMNAS}>
                                {cargos.map((cargo) => {
                                    const campo = CAMPO_DEL_CARGO[cargo.valor];

                                    return (
                                        <Campo
                                            key={cargo.valor}
                                            id={`comite-${campo}`}
                                            etiqueta={cargo.etiqueta}
                                            error={errors[campo]}
                                        >
                                            {() => (
                                                <SelectorDePersona
                                                    id={`comite-${campo}`}
                                                    nombre={campo}
                                                    valor={
                                                        miembroDe(cargo.valor)
                                                            ?.user_id
                                                    }
                                                    personal={personal}
                                                    opcional={
                                                        cargo.valor ===
                                                        'representante_area_usuaria'
                                                    }
                                                    error={errors[campo]}
                                                />
                                            )}
                                        </Campo>
                                    );
                                })}
                            </div>
                        </GrupoDeFormulario>

                        <GrupoDeFormulario titulo="Resolución de gerencia municipal">
                            <div className={CLASE_DOS_COLUMNAS}>
                                <Campo
                                    id="resolucion_numero"
                                    etiqueta="Número"
                                    ayuda="Máximo 80 caracteres."
                                    error={errors.resolucion_numero}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="resolucion_numero"
                                            name="resolucion_numero"
                                            defaultValue={
                                                resolucion?.resolucion_numero ??
                                                ''
                                            }
                                            maxLength={80}
                                            required
                                            aria-invalid={
                                                errors.resolucion_numero
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="resolucion_fecha"
                                    etiqueta="Fecha"
                                    error={errors.resolucion_fecha}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="resolucion_fecha"
                                            name="resolucion_fecha"
                                            type="date"
                                            defaultValue={
                                                resolucion?.resolucion_fecha ??
                                                ''
                                            }
                                            required
                                            aria-invalid={
                                                errors.resolucion_fecha
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            </div>
                        </GrupoDeFormulario>

                        {motivoSoloLectura === undefined && (
                            <PieDeFormulario>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar comité
                                </Button>
                            </PieDeFormulario>
                        )}
                    </fieldset>
                );
            }}
        </Form>
    );
}
