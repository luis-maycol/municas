import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import UsoDelPlan from '@/components/uso-del-plan';
import type { LimiteDeUsuarios } from '@/components/uso-del-plan';
import { formatearFechaHora } from '@/lib/fecha';
import { reemitir } from '@/routes/rrhh/invitaciones';
import {
    create,
    desactivar,
    index,
    reactivar,
    update,
} from '@/routes/rrhh/usuarios';
import type { RouteFormDefinition } from '@/wayfinder';

type Usuario = {
    id: number;
    nombre: string;
    email: string | null;
    rol: string;
    rol_etiqueta: string;
    estado: 'activo' | 'desactivado';
    estado_etiqueta: string;
};

type Invitacion = {
    id: number;
    nombre: string;
    email: string;
    rol_etiqueta: string;
    vence_en: string;
    vencida: boolean;
};

type Paginado<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    usuarios: Paginado<Usuario>;
    invitaciones: Invitacion[];
    limite: LimiteDeUsuarios;
    usuarioActualId: number;
};

type AccionDeFormulario = RouteFormDefinition<'post'>;

const ROLES = [
    { valor: 'evaluador', etiqueta: 'Evaluador' },
    { valor: 'rrhh', etiqueta: 'Recursos Humanos' },
];

function EstadoUsuario({ usuario }: { usuario: Usuario }) {
    return (
        <Badge
            variant={usuario.estado === 'activo' ? 'secondary' : 'outline'}
            className="h-6 rounded-full px-2.5"
        >
            {usuario.estado_etiqueta}
        </Badge>
    );
}

function EstadoInvitacion({ invitacion }: { invitacion: Invitacion }) {
    return (
        <Badge
            variant={invitacion.vencida ? 'outline' : 'secondary'}
            className="h-6 rounded-full px-2.5"
        >
            {invitacion.vencida ? 'Vencida' : 'Pendiente'}
        </Badge>
    );
}

/**
 * Diálogo accesible (foco atrapado, título y descripción anunciados) que confirma una
 * acción antes de enviarla. Se cierra solo si el servidor la acepta.
 */
function DialogoDeAccion({
    disparador,
    titulo,
    descripcion,
    accion,
    etiquetaConfirmar,
    peligro = false,
    claseDisparador,
    children,
}: {
    disparador: ReactNode;
    titulo: string;
    descripcion: string;
    accion: AccionDeFormulario;
    etiquetaConfirmar: string;
    peligro?: boolean;
    claseDisparador?: string;
    children?: ReactNode;
}) {
    const [abierto, setAbierto] = useState(false);

    return (
        <Dialog open={abierto} onOpenChange={setAbierto}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    className={
                        peligro
                            ? `border-destructive text-destructive ${claseDisparador ?? ''}`
                            : claseDisparador
                    }
                >
                    {disparador}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <Form
                    {...accion}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAbierto(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => {
                        const mensajes = Object.values(
                            errors as Record<string, string | undefined>,
                        ).filter(Boolean);

                        return (
                            <>
                                <DialogHeader>
                                    <DialogTitle>{titulo}</DialogTitle>
                                    <DialogDescription>
                                        {descripcion}
                                    </DialogDescription>
                                </DialogHeader>

                                {children}

                                {mensajes.length > 0 && (
                                    <Alert variant="destructive">
                                        <AlertDescription>
                                            {mensajes.map((mensaje) => (
                                                <p key={mensaje}>{mensaje}</p>
                                            ))}
                                        </AlertDescription>
                                    </Alert>
                                )}

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant={
                                            peligro ? 'destructive' : 'default'
                                        }
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        {etiquetaConfirmar}
                                    </Button>
                                </DialogFooter>
                            </>
                        );
                    }}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function AccionesDeUsuario({
    slug,
    usuario,
    esActual,
    anchoCompleto = false,
}: {
    slug: string;
    usuario: Usuario;
    esActual: boolean;
    anchoCompleto?: boolean;
}) {
    const ancho = anchoCompleto ? 'w-full sm:w-auto' : undefined;
    const argumentos = { municipalidad: slug, usuario: usuario.id };
    const nombreOculto = <span className="sr-only"> a {usuario.nombre}</span>;

    return (
        <div className="flex flex-wrap gap-2 md:justify-end">
            {esActual && (
                <span className="self-center text-sm text-muted-foreground">
                    Tú
                </span>
            )}
            <DialogoDeAccion
                disparador={
                    <>
                        Cambiar rol
                        <span className="sr-only"> de {usuario.nombre}</span>
                    </>
                }
                titulo={`Cambiar el rol de ${usuario.nombre}`}
                descripcion="La municipalidad debe conservar al menos un administrador de Recursos Humanos activo."
                accion={update.form(argumentos)}
                etiquetaConfirmar="Guardar rol"
                claseDisparador={ancho}
            >
                <div className="grid gap-2">
                    <Label htmlFor={`rol-${usuario.id}`}>Rol</Label>
                    <select
                        id={`rol-${usuario.id}`}
                        name="rol"
                        defaultValue={usuario.rol}
                        className={CLASE_SELECT}
                    >
                        {ROLES.map((rol) => (
                            <option key={rol.valor} value={rol.valor}>
                                {rol.etiqueta}
                            </option>
                        ))}
                    </select>
                </div>
            </DialogoDeAccion>
            {usuario.estado === 'activo'
                ? !esActual && (
                      <DialogoDeAccion
                          disparador={<>Desactivar{nombreOculto}</>}
                          titulo={`¿Desactivar a ${usuario.nombre}?`}
                          descripcion="Perderá el acceso desde su siguiente acción en MuniCAS. Su historial se conserva y puedes reactivarlo después."
                          accion={desactivar.form(argumentos)}
                          etiquetaConfirmar="Desactivar"
                          peligro
                          claseDisparador={ancho}
                      />
                  )
                : !esActual && (
                      <DialogoDeAccion
                          disparador={<>Reactivar{nombreOculto}</>}
                          titulo={`¿Reactivar a ${usuario.nombre}?`}
                          descripcion="Recupera el acceso con su rol actual. Cuenta otra vez para el límite de usuarios del plan."
                          accion={reactivar.form(argumentos)}
                          etiquetaConfirmar="Reactivar"
                          claseDisparador={ancho}
                      />
                  )}
        </div>
    );
}

function ReemitirInvitacion({
    slug,
    invitacion,
    anchoCompleto = false,
}: {
    slug: string;
    invitacion: Invitacion;
    anchoCompleto?: boolean;
}) {
    return (
        <DialogoDeAccion
            disparador={
                <>
                    {invitacion.vencida ? 'Reemitir' : 'Reenviar'}
                    <span className="sr-only">
                        {' '}
                        la invitación de {invitacion.email}
                    </span>
                </>
            }
            titulo={`¿Enviar una nueva invitación a ${invitacion.email}?`}
            descripcion="Se envía un enlace nuevo al mismo correo y con el mismo rol. El enlace anterior deja de funcionar."
            accion={reemitir.form({
                municipalidad: slug,
                invitacion: invitacion.id,
            })}
            etiquetaConfirmar="Enviar invitación"
            claseDisparador={anchoCompleto ? 'w-full sm:w-auto' : undefined}
        />
    );
}

export default function ListaDeUsuarios({
    usuarios,
    invitaciones,
    limite,
    usuarioActualId,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';

    setLayoutProps({
        breadcrumbs: [{ title: 'Usuarios', href: index(slug) }],
    });

    return (
        <>
            <Head title="Usuarios" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-[1.75rem] leading-tight font-bold">
                            Usuarios
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Personal que puede acceder al espacio de tu
                            municipalidad.
                        </p>
                    </div>
                    {limite.puede_crear ? (
                        <Button asChild className="w-full sm:w-auto">
                            <Link href={create(slug)}>
                                <Plus aria-hidden="true" />
                                Invitar usuario
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            disabled
                            className="w-full sm:w-auto"
                            aria-describedby="limite-alcanzado"
                        >
                            <Plus aria-hidden="true" />
                            Invitar usuario
                            <span id="limite-alcanzado" className="sr-only">
                                No disponible: se alcanzó el límite del plan.
                            </span>
                        </Button>
                    )}
                </header>

                <UsoDelPlan limite={limite} />

                <section
                    aria-labelledby="equipo-titulo"
                    className="flex flex-col gap-3"
                >
                    <h2 id="equipo-titulo" className="text-base font-semibold">
                        Equipo
                    </h2>

                    {usuarios.data.length === 0 ? (
                        <div className="rounded-xl border border-border bg-card p-8">
                            <p className="text-sm text-muted-foreground">
                                Aún no hay personal registrado en tu
                                municipalidad.
                            </p>
                        </div>
                    ) : (
                        <>
                            <ul className="flex flex-col gap-3 md:hidden">
                                {usuarios.data.map((usuario) => (
                                    <li
                                        key={usuario.id}
                                        className="min-w-0 rounded-xl border border-border bg-card p-4"
                                    >
                                        <p className="font-semibold break-words">
                                            {usuario.nombre}
                                        </p>
                                        <p className="text-sm break-all text-muted-foreground">
                                            {usuario.email}
                                        </p>
                                        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                                            <span>{usuario.rol_etiqueta}</span>
                                            <EstadoUsuario usuario={usuario} />
                                        </div>
                                        <div className="mt-4">
                                            <AccionesDeUsuario
                                                slug={slug}
                                                usuario={usuario}
                                                esActual={
                                                    usuario.id ===
                                                    usuarioActualId
                                                }
                                                anchoCompleto
                                            />
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden overflow-x-auto rounded-xl border border-border bg-card md:block">
                                <table className="w-full border-collapse text-sm">
                                    <caption className="sr-only">
                                        Personal de la municipalidad
                                    </caption>
                                    <thead>
                                        <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Nombre
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Rol
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Estado
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                <span className="sr-only">
                                                    Acciones
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {usuarios.data.map((usuario) => (
                                            <tr
                                                key={usuario.id}
                                                className="border-b border-border last:border-b-0"
                                            >
                                                <th
                                                    scope="row"
                                                    className="px-4 py-3.5 text-left font-normal"
                                                >
                                                    <span className="block font-semibold">
                                                        {usuario.nombre}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {usuario.email}
                                                    </span>
                                                </th>
                                                <td className="px-4 py-3.5">
                                                    {usuario.rol_etiqueta}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <EstadoUsuario
                                                        usuario={usuario}
                                                    />
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <AccionesDeUsuario
                                                        slug={slug}
                                                        usuario={usuario}
                                                        esActual={
                                                            usuario.id ===
                                                            usuarioActualId
                                                        }
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {(usuarios.prev_page_url ||
                                usuarios.next_page_url) && (
                                <nav
                                    aria-label="Paginación"
                                    className="flex justify-between gap-2"
                                >
                                    {usuarios.prev_page_url ? (
                                        <Button variant="outline" asChild>
                                            <Link href={usuarios.prev_page_url}>
                                                Anterior
                                            </Link>
                                        </Button>
                                    ) : (
                                        <span />
                                    )}
                                    {usuarios.next_page_url && (
                                        <Button variant="outline" asChild>
                                            <Link href={usuarios.next_page_url}>
                                                Siguiente
                                            </Link>
                                        </Button>
                                    )}
                                </nav>
                            )}
                        </>
                    )}
                </section>

                <section
                    aria-labelledby="invitaciones-titulo"
                    className="flex flex-col gap-3"
                >
                    <h2
                        id="invitaciones-titulo"
                        className="text-base font-semibold"
                    >
                        Invitaciones pendientes
                    </h2>

                    {invitaciones.length === 0 ? (
                        <div className="rounded-xl border border-border bg-card p-8">
                            <p className="text-sm text-muted-foreground">
                                No hay invitaciones pendientes.
                            </p>
                        </div>
                    ) : (
                        <>
                            <ul className="flex flex-col gap-3 md:hidden">
                                {invitaciones.map((invitacion) => (
                                    <li
                                        key={invitacion.id}
                                        className="min-w-0 rounded-xl border border-border bg-card p-4"
                                    >
                                        <p className="font-semibold break-all">
                                            {invitacion.email}
                                        </p>
                                        <p className="text-sm break-words text-muted-foreground">
                                            {invitacion.nombre}
                                        </p>
                                        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                                            <span>
                                                {invitacion.rol_etiqueta}
                                            </span>
                                            <EstadoInvitacion
                                                invitacion={invitacion}
                                            />
                                        </div>
                                        <p className="mt-2 text-sm text-muted-foreground">
                                            Vence:{' '}
                                            {formatearFechaHora(
                                                invitacion.vence_en,
                                            )}
                                        </p>
                                        <div className="mt-4">
                                            <ReemitirInvitacion
                                                slug={slug}
                                                invitacion={invitacion}
                                                anchoCompleto
                                            />
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden overflow-x-auto rounded-xl border border-border bg-card md:block">
                                <table className="w-full border-collapse text-sm">
                                    <caption className="sr-only">
                                        Invitaciones pendientes de la
                                        municipalidad
                                    </caption>
                                    <thead>
                                        <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Correo
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Rol
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Vence
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Estado
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                <span className="sr-only">
                                                    Acciones
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {invitaciones.map((invitacion) => (
                                            <tr
                                                key={invitacion.id}
                                                className="border-b border-border last:border-b-0"
                                            >
                                                <th
                                                    scope="row"
                                                    className="px-4 py-3.5 text-left font-normal"
                                                >
                                                    <span className="block font-semibold">
                                                        {invitacion.email}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {invitacion.nombre}
                                                    </span>
                                                </th>
                                                <td className="px-4 py-3.5">
                                                    {invitacion.rol_etiqueta}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    {formatearFechaHora(
                                                        invitacion.vence_en,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <EstadoInvitacion
                                                        invitacion={invitacion}
                                                    />
                                                </td>
                                                <td className="px-4 py-3.5 text-right">
                                                    <ReemitirInvitacion
                                                        slug={slug}
                                                        invitacion={invitacion}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </section>
            </div>
        </>
    );
}
