import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import UsoDelPlan from '@/components/uso-del-plan';
import type { LimiteDeUsuarios } from '@/components/uso-del-plan';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store } from '@/routes/rrhh/usuarios';

type Props = {
    limite: LimiteDeUsuarios;
    roles: { valor: string; etiqueta: string }[];
};

export default function InvitarUsuario({ limite, roles }: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';

    setLayoutProps({
        breadcrumbs: [
            { title: 'Usuarios', href: index(slug) },
            { title: 'Invitar usuario', href: create(slug) },
        ],
    });

    return (
        <>
            <Head title="Invitar usuario" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Invitar usuario
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        La persona recibe por correo un enlace de un solo uso
                        para activar su cuenta en la municipalidad.
                    </p>
                </header>

                <div className="max-w-2xl">
                    <UsoDelPlan limite={limite} />
                </div>

                <Form
                    {...store.form(slug)}
                    options={{ preserveScroll: true }}
                    className="grid max-w-2xl gap-6 rounded-xl border border-border bg-card p-6 md:p-8"
                >
                    {({ processing, errors: erroresDelServidor }) => {
                        const errors: Record<string, string | undefined> =
                            erroresDelServidor;
                        const invalido = (nombre: string) =>
                            errors[nombre] ? true : undefined;

                        return (
                            <>
                                {errors.plan && (
                                    <Alert variant="destructive">
                                        <AlertDescription>
                                            {errors.plan}
                                        </AlertDescription>
                                    </Alert>
                                )}

                                <Campo
                                    id="nombre"
                                    etiqueta="Nombre completo"
                                    error={errors.nombre}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="nombre"
                                            name="nombre"
                                            maxLength={150}
                                            autoComplete="off"
                                            required
                                            aria-invalid={invalido('nombre')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>

                                <Campo
                                    id="email"
                                    etiqueta="Correo electrónico"
                                    ayuda="Debe ser un correo que no use otra cuenta de MuniCAS."
                                    error={errors.email}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            maxLength={255}
                                            autoComplete="off"
                                            required
                                            aria-invalid={invalido('email')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>

                                <Campo
                                    id="rol"
                                    etiqueta="Rol"
                                    ayuda="Recursos Humanos administra convocatorias y usuarios; el evaluador califica a los postulantes."
                                    error={errors.rol}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="rol"
                                            name="rol"
                                            defaultValue=""
                                            required
                                            className={CLASE_SELECT}
                                            aria-invalid={invalido('rol')}
                                            aria-describedby={describedBy}
                                        >
                                            <option value="" disabled>
                                                Seleccionar un rol
                                            </option>
                                            {roles.map((rol) => (
                                                <option
                                                    key={rol.valor}
                                                    value={rol.valor}
                                                >
                                                    {rol.etiqueta}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>

                                <div className="flex flex-col-reverse gap-3 sm:flex-row">
                                    <Button
                                        variant="outline"
                                        asChild
                                        className="w-full sm:w-auto"
                                    >
                                        <Link href={index(slug)}>Cancelar</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || !limite.puede_crear
                                        }
                                        className="w-full sm:w-auto"
                                    >
                                        {processing && <Spinner />}
                                        Enviar invitación
                                    </Button>
                                </div>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}
