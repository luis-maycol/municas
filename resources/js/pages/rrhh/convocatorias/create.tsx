import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import GrupoDeFormulario, {
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store } from '@/routes/rrhh/convocatorias';

/**
 * Alta de un borrador con su código y objeto (FR-001). Los puestos, el cronograma y lo demás
 * se completan después en el detalle.
 */
export default function CrearConvocatoria() {
    const slug = usePage().props.municipalidadSlug ?? '';

    setLayoutProps({
        breadcrumbs: [
            { title: 'Convocatorias', href: index(slug) },
            { title: 'Crear convocatoria', href: create(slug) },
        ],
    });

    return (
        <>
            <Head title="Crear convocatoria" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Crear convocatoria
                    </h1>
                    <p className="text-cuerpo text-muted-foreground">
                        Se guarda como borrador. Nadie fuera de la municipalidad
                        la verá hasta que se publique.
                    </p>
                </header>

                <Form
                    {...store.form(slug)}
                    options={{ preserveScroll: true }}
                    className={CLASE_FORMULARIO_DEL_PANEL}
                >
                    {({ processing, errors: erroresDelServidor }) => {
                        const errors: Record<string, string | undefined> =
                            erroresDelServidor;

                        return (
                            <>
                                <GrupoDeFormulario titulo="Datos de la convocatoria">
                                    <Campo
                                        id="codigo"
                                        etiqueta="Código"
                                        ayuda="Único en la municipalidad. Por ejemplo: CAS N.° 004-2026-MDS/CS."
                                        error={errors.codigo}
                                    >
                                        {(describedBy) => (
                                            <Input
                                                id="codigo"
                                                name="codigo"
                                                maxLength={60}
                                                autoComplete="off"
                                                required
                                                className="font-mono"
                                                aria-invalid={
                                                    errors.codigo
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy}
                                            />
                                        )}
                                    </Campo>
                                    <Campo
                                        id="objeto"
                                        etiqueta="Objeto de la convocatoria"
                                        ayuda="Qué se contrata y para qué área. Máximo 1 000 caracteres."
                                        error={errors.objeto}
                                    >
                                        {(describedBy) => (
                                            <textarea
                                                id="objeto"
                                                name="objeto"
                                                maxLength={1000}
                                                rows={4}
                                                required
                                                className={CLASE_AREA_DE_TEXTO}
                                                aria-invalid={
                                                    errors.objeto
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy}
                                            />
                                        )}
                                    </Campo>
                                </GrupoDeFormulario>

                                <PieDeFormulario>
                                    <Button variant="outline" asChild>
                                        <Link href={index(slug)}>Cancelar</Link>
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Crear borrador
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
