import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import GrupoDeFormulario, {
    CLASE_DOS_COLUMNAS,
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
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

                <div className="max-w-[880px]">
                    <UsoDelPlan limite={limite} />
                </div>

                <Form
                    {...store.form(slug)}
                    options={{ preserveScroll: true }}
                    className={CLASE_FORMULARIO_DEL_PANEL}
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

                                <GrupoDeFormulario titulo="Persona invitada">
                                    <div className={CLASE_DOS_COLUMNAS}>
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
                                                    aria-invalid={invalido(
                                                        'nombre',
                                                    )}
                                                    aria-describedby={
                                                        describedBy
                                                    }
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
                                                    aria-invalid={invalido(
                                                        'email',
                                                    )}
                                                    aria-describedby={
                                                        describedBy
                                                    }
                                                />
                                            )}
                                        </Campo>
                                    </div>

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
                                </GrupoDeFormulario>

                                <PieDeFormulario>
                                    <Button variant="outline" asChild>
                                        <Link href={index(slug)}>Cancelar</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || !limite.puede_crear
                                        }
                                    >
                                        {processing && <Spinner />}
                                        Enviar invitación
                                    </Button>
                                </PieDeFormulario>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}
