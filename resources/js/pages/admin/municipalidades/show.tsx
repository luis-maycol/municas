import { Form, Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import EstadoMunicipalidad from '@/components/estado-municipalidad';
import InputError from '@/components/input-error';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import type { DatosDeMunicipalidad } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { edit, index } from '@/routes/admin/municipalidades';
import { update as corregirIdentificador } from '@/routes/admin/municipalidades/identificador';
import { store as reemitirInvitacion } from '@/routes/admin/municipalidades/invitaciones';

type Administrador = {
    nombre: string;
    email: string;
    estado: string;
    vence_en: string;
};

type Props = {
    municipalidad: DatosDeMunicipalidad;
    administrador: Administrador | null;
    puedeReemitir: boolean;
};

const ESTADOS_DE_INVITACION: Record<string, string> = {
    pendiente: 'Pendiente',
    usada: 'Cuenta activada',
    reemplazada: 'Reemplazada',
};

function Dato({ etiqueta, children }: { etiqueta: string; children: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{etiqueta}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

export default function DetalleDeMunicipalidad({
    municipalidad,
    administrador,
    puedeReemitir,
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
                            <h1 className="text-[1.75rem] leading-tight font-bold">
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

                <section
                    aria-labelledby="datos-titulo"
                    className="max-w-2xl rounded-xl border border-border bg-card p-6 md:p-8"
                >
                    <h2
                        id="datos-titulo"
                        className="mb-4 text-base font-semibold"
                    >
                        Datos de la entidad
                    </h2>
                    <dl className="grid gap-4 sm:grid-cols-2">
                        <Dato etiqueta="RUC">{municipalidad.ruc}</Dato>
                        <Dato etiqueta="Ubigeo">{municipalidad.ubigeo}</Dato>
                        <Dato etiqueta="Tipo">
                            {municipalidad.tipo_etiqueta}
                        </Dato>
                        <Dato etiqueta="Plan">{municipalidad.plan ?? '—'}</Dato>
                        <Dato etiqueta="Identificador corto">
                            {municipalidad.slug}
                        </Dato>
                    </dl>
                </section>

                <section
                    aria-labelledby="administrador-titulo"
                    className="max-w-2xl rounded-xl border border-border bg-card p-6 md:p-8"
                >
                    <h2
                        id="administrador-titulo"
                        className="mb-4 text-base font-semibold"
                    >
                        Administrador de Recursos Humanos
                    </h2>

                    {administrador === null ? (
                        <p className="text-sm text-muted-foreground">
                            Esta municipalidad no tiene una invitación de
                            administrador registrada.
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
                                                        {errors.invitacion}
                                                    </AlertDescription>
                                                </Alert>
                                            )}
                                            <div>
                                                <Button
                                                    type="submit"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    {processing && <Spinner />}
                                                    Reemitir invitación
                                                </Button>
                                            </div>
                                            <p className="text-sm text-muted-foreground">
                                                Envía un enlace nuevo al mismo
                                                correo. El anterior deja de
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
                    aria-labelledby="identificador-titulo"
                    className="max-w-2xl rounded-xl border border-border bg-card p-6 md:p-8"
                >
                    <h2
                        id="identificador-titulo"
                        className="mb-2 text-base font-semibold"
                    >
                        Corregir identificador corto
                    </h2>
                    <p className="mb-4 text-sm text-muted-foreground">
                        Solo se puede corregir mientras la municipalidad no
                        tenga convocatorias publicadas, porque cambia la
                        dirección de sus páginas.
                    </p>

                    <Form
                        {...corregirIdentificador.form(municipalidad.slug)}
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
                                            errors.slug ? true : undefined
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
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Corregir identificador
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>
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
