import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/rrhh/usuarios';

type Usuario = {
    id: number;
    nombre: string;
    email: string | null;
    rol: string;
    rol_etiqueta: string;
    estado: 'activo' | 'desactivado';
    estado_etiqueta: string;
};

type Paginado<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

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

export default function ListaDeUsuarios({
    usuarios,
}: {
    usuarios: Paginado<Usuario>;
}) {
    const { municipalidadSlug } = usePage().props;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Usuarios', href: index(municipalidadSlug ?? '') },
        ],
    });

    return (
        <>
            <Head title="Usuarios" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Usuarios
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Personal que puede acceder al espacio de tu
                        municipalidad.
                    </p>
                </header>

                {usuarios.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-sm text-muted-foreground">
                            Aún no hay personal registrado en tu municipalidad.
                        </p>
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3 md:hidden">
                            {usuarios.data.map((usuario) => (
                                <li
                                    key={usuario.id}
                                    className="rounded-xl border border-border bg-card p-4"
                                >
                                    <p className="font-semibold">
                                        {usuario.nombre}
                                    </p>
                                    <p className="text-sm break-all text-muted-foreground">
                                        {usuario.email}
                                    </p>
                                    <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                                        <span>{usuario.rol_etiqueta}</span>
                                        <EstadoUsuario usuario={usuario} />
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
                                        <th scope="col" className="px-4 py-3">
                                            Nombre
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Correo
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Rol
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Estado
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
                                                className="px-4 py-3.5 text-left font-semibold"
                                            >
                                                {usuario.nombre}
                                            </th>
                                            <td className="px-4 py-3.5 text-muted-foreground">
                                                {usuario.email}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                {usuario.rol_etiqueta}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <EstadoUsuario
                                                    usuario={usuario}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {(usuarios.prev_page_url || usuarios.next_page_url) && (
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
            </div>
        </>
    );
}
