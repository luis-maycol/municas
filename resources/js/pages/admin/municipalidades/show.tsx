import { Form, Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import AccionesDeEstadoMunicipalidad from '@/components/acciones-de-estado-municipalidad';
import type { MetricasDeUso } from '@/components/consumo-del-plan';
import ConsumoDelPlan from '@/components/consumo-del-plan';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import EstadoMunicipalidad from '@/components/estado-municipalidad';
import InputError from '@/components/input-error';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import type { DatosDeMunicipalidad } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { formatearSoles } from '@/lib/moneda';
import { edit, index } from '@/routes/admin/municipalidades';
import { update as corregirIdentificador } from '@/routes/admin/municipalidades/identificador';
import { store as reemitirInvitacion } from '@/routes/admin/municipalidades/invitaciones';
import { restablecerDobleFactor } from '@/routes/admin/usuarios';

type Administrador = {
    nombre: string;
    email: string;
    estado: string;
    vence_en: string;
};

type CuentaRrhh = {
    id: number;
    nombre: string;
    email: string | null;
    activo: boolean;
    doble_factor: boolean;
};

type Props = {
    municipalidad: DatosDeMunicipalidad;
    administrador: Administrador | null;
    puedeReemitir: boolean;
    cuentasRrhh: CuentaRrhh[];
    metricas: MetricasDeUso;
};

const ESTADOS_DE_INVITACION: Record<string, string> = {
    pendiente: 'Pendiente',
    usada: 'Cuenta activada',
    reemplazada: 'Reemplazada',
};

function Dato({ etiqueta, children }: { etiqueta: string; children: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-ayuda text-muted-foreground">{etiqueta}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

export default function DetalleDeMunicipalidad({
    municipalidad,
    administrador,
    puedeReemitir,
    cuentasRrhh,
    metricas,
}: Props) {
    return (
        <>
            <Head title={municipalidad.razon_social} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-4">
                        <LogoMunicipalidad
                            razonSocial={municipalidad.razon_social}
                            src={municipalidad.logo_url}
                            className="size-14"
                        />
                        <div className="space-y-1">
                            <h1 className="text-titulo-pagina font-bold">
                                {municipalidad.razon_social}
                            </h1>
                            <EstadoMunicipalidad
                                estado={municipalidad.estado}
                                etiqueta={municipalidad.estado_etiqueta}
                            />
                        </div>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={edit(municipalidad.slug)}>
                            <Pencil aria-hidden="true" />
                            Editar datos
                        </Link>
                    </Button>
                </header>

                <div className="grid max-w-2xl items-start gap-6 xl:max-w-none xl:grid-cols-2">
                    <div data-columna="entidad" className="grid gap-6">
                        <section
                            aria-labelledby="datos-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="datos-titulo"
                                className="mb-4 text-titulo-tarjeta font-semibold"
                            >
                                Datos de la entidad
                            </h2>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <Dato etiqueta="RUC">{municipalidad.ruc}</Dato>
                                <Dato etiqueta="Ubigeo">
                                    {municipalidad.ubigeo}
                                </Dato>
                                <Dato etiqueta="Tipo">
                                    {municipalidad.tipo_etiqueta}
                                </Dato>
                                <Dato etiqueta="Identificador corto">
                                    {municipalidad.slug}
                                </Dato>
                            </dl>
                        </section>
                        <section
                            aria-labelledby="plan-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="plan-titulo"
                                className="mb-4 text-titulo-tarjeta font-semibold"
                            >
                                Plan contratado
                            </h2>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <Dato etiqueta="Plan">
                                    {municipalidad.plan_visible === false
                                        ? `${municipalidad.plan ?? '—'} (oculto al público)`
                                        : (municipalidad.plan ?? '—')}
                                </Dato>
                                <Dato etiqueta="Periodo de pago">
                                    {municipalidad.periodo_etiqueta}
                                </Dato>
                                <Dato etiqueta="Precio pactado">
                                    {`${formatearSoles(municipalidad.precio_pactado_centimos)} · incluye IGV`}
                                </Dato>
                            </dl>
                        </section>
                        <section
                            aria-labelledby="identificador-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="identificador-titulo"
                                className="mb-2 text-titulo-tarjeta font-semibold"
                            >
                                Corregir identificador corto
                            </h2>
                            <p className="mb-4 text-ayuda text-muted-foreground">
                                Solo se puede corregir mientras la municipalidad
                                no tenga convocatorias publicadas, porque cambia
                                la dirección de sus páginas.
                            </p>

                            <Form
                                {...corregirIdentificador.form(
                                    municipalidad.slug,
                                )}
                                options={{ preserveScroll: true }}
                                resetOnSuccess={['slug']}
                                className="grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="nuevo_slug">
                                                Nuevo identificador corto
                                            </Label>
                                            <Input
                                                id="nuevo_slug"
                                                name="slug"
                                                minLength={3}
                                                maxLength={40}
                                                required
                                                className="font-mono"
                                                aria-invalid={
                                                    errors.slug
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={
                                                    errors.slug
                                                        ? 'nuevo-slug-error'
                                                        : undefined
                                                }
                                            />
                                            <InputError
                                                id="nuevo-slug-error"
                                                role="alert"
                                                message={errors.slug}
                                                className="text-destructive"
                                            />
                                        </div>
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Corregir identificador
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </section>
                    </div>
                    <div data-columna="operacion" className="grid gap-6">
                        <section
                            aria-labelledby="consumo-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="consumo-titulo"
                                className="mb-2 text-titulo-tarjeta font-semibold"
                            >
                                Uso frente al plan {metricas.plan.nombre}
                            </h2>
                            <p className="mb-4 text-ayuda text-muted-foreground">
                                Solo conteos. Los datos de postulantes y los
                                expedientes no se consultan desde aquí.
                            </p>
                            <ConsumoDelPlan metricas={metricas} />
                        </section>
                        <section
                            aria-labelledby="estado-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="estado-titulo"
                                className="mb-2 text-titulo-tarjeta font-semibold"
                            >
                                Estado de la municipalidad
                            </h2>
                            <p className="mb-4 text-ayuda text-muted-foreground">
                                {municipalidad.estado === 'activa' &&
                                    'Activa: su personal trabaja con normalidad. Suspenderla es reversible; la baja es definitiva.'}
                                {municipalidad.estado === 'suspendida' &&
                                    'Suspendida: su personal solo puede consultar. Se puede reactivar o dar de baja.'}
                                {municipalidad.estado === 'de_baja' &&
                                    'De baja: su personal ya no puede ingresar. La baja es definitiva y el historial se conserva.'}
                            </p>
                            <AccionesDeEstadoMunicipalidad
                                slug={municipalidad.slug}
                                razonSocial={municipalidad.razon_social}
                                estado={municipalidad.estado}
                                claseDisparador="w-full sm:w-auto"
                            />
                        </section>
                        <section
                            aria-labelledby="administrador-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="administrador-titulo"
                                className="mb-4 text-titulo-tarjeta font-semibold"
                            >
                                Administrador de Recursos Humanos
                            </h2>

                            {administrador === null ? (
                                <p className="text-ayuda text-muted-foreground">
                                    Esta municipalidad no tiene una invitación
                                    de administrador registrada.
                                </p>
                            ) : (
                                <div className="grid gap-4">
                                    <dl className="grid gap-4 sm:grid-cols-2">
                                        <Dato etiqueta="Nombre">
                                            {administrador.nombre}
                                        </Dato>
                                        <Dato etiqueta="Correo">
                                            {administrador.email}
                                        </Dato>
                                        <Dato etiqueta="Invitación">
                                            {ESTADOS_DE_INVITACION[
                                                administrador.estado
                                            ] ?? administrador.estado}
                                        </Dato>
                                        {administrador.estado !== 'usada' && (
                                            <Dato etiqueta="Vence">
                                                {formatearFechaHora(
                                                    administrador.vence_en,
                                                )}
                                            </Dato>
                                        )}
                                    </dl>

                                    {puedeReemitir && (
                                        <Form
                                            {...reemitirInvitacion.form(
                                                municipalidad.slug,
                                            )}
                                            options={{ preserveScroll: true }}
                                            className="grid gap-3"
                                        >
                                            {({ processing, errors }) => (
                                                <>
                                                    {errors.invitacion && (
                                                        <Alert variant="destructive">
                                                            <AlertDescription>
                                                                {
                                                                    errors.invitacion
                                                                }
                                                            </AlertDescription>
                                                        </Alert>
                                                    )}
                                                    <div>
                                                        <Button
                                                            type="submit"
                                                            variant="outline"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            {processing && (
                                                                <Spinner />
                                                            )}
                                                            Reemitir invitación
                                                        </Button>
                                                    </div>
                                                    <p className="text-ayuda text-muted-foreground">
                                                        Envía un enlace nuevo al
                                                        mismo correo. El
                                                        anterior deja de
                                                        funcionar.
                                                    </p>
                                                </>
                                            )}
                                        </Form>
                                    )}
                                </div>
                            )}
                        </section>
                        <section
                            aria-labelledby="cuentas-rrhh-titulo"
                            className="rounded-xl border border-border bg-card p-6 md:p-8"
                        >
                            <h2
                                id="cuentas-rrhh-titulo"
                                className="mb-2 text-titulo-tarjeta font-semibold"
                            >
                                Cuentas de Recursos Humanos
                            </h2>
                            <p className="mb-4 text-ayuda text-muted-foreground">
                                Si un administrador perdió su doble factor y sus
                                códigos de recuperación, al restablecerlo podrá
                                configurar uno nuevo.
                            </p>

                            {cuentasRrhh.length === 0 ? (
                                <p className="text-ayuda text-muted-foreground">
                                    Aún no hay cuentas de Recursos Humanos
                                    activadas.
                                </p>
                            ) : (
                                <ul className="flex flex-col divide-y divide-border">
                                    {cuentasRrhh.map((cuenta) => (
                                        <li
                                            key={cuenta.id}
                                            className="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-semibold break-words">
                                                    {cuenta.nombre}
                                                </p>
                                                <p className="text-ayuda break-all text-muted-foreground">
                                                    {cuenta.email}
                                                </p>
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    <Badge
                                                        variant={
                                                            cuenta.activo
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                        className="h-6 rounded-full px-2.5"
                                                    >
                                                        {cuenta.activo
                                                            ? 'Activo'
                                                            : 'Desactivado'}
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            cuenta.doble_factor
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                        className="h-6 rounded-full px-2.5"
                                                    >
                                                        {cuenta.doble_factor
                                                            ? 'Doble factor configurado'
                                                            : 'Doble factor pendiente'}
                                                    </Badge>
                                                </div>
                                            </div>
                                            <DialogoDeAccion
                                                disparador={
                                                    <>
                                                        Restablecer doble factor
                                                        <span className="sr-only">
                                                            {' '}
                                                            de {cuenta.nombre}
                                                        </span>
                                                    </>
                                                }
                                                titulo={`¿Restablecer el doble factor de ${cuenta.nombre}?`}
                                                descripcion="Se cerrarán sus sesiones abiertas y sus códigos de recuperación dejarán de servir. Recibirá un aviso por correo y deberá configurar un nuevo doble factor al iniciar sesión."
                                                accion={restablecerDobleFactor.form(
                                                    cuenta.id,
                                                )}
                                                etiquetaConfirmar="Restablecer doble factor"
                                                peligro
                                                claseDisparador="w-full sm:w-auto"
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                </div>
            </div>
        </>
    );
}

DetalleDeMunicipalidad.layout = {
    breadcrumbs: [
        { title: 'Municipalidades', href: index() },
        { title: 'Detalle', href: index() },
    ],
};
