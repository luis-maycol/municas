import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { textoDeAvance } from '@/components/evaluacion/avance-por-etapa';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as seleccion } from '@/routes/seleccion';
import { index, show } from '@/routes/seleccion/curricular';
import { index as panel } from '@/routes/seleccion/evaluacion';
import type { PropsDeLaListaCurricular as Props } from '@/types/evaluacion';

const ESTADOS = [
    { valor: 'sin_evaluar', etiqueta: 'Sin evaluar' },
    { valor: 'en_curso', etiqueta: 'En curso' },
    { valor: 'apta', etiqueta: 'Apta' },
    { valor: 'no_apta', etiqueta: 'No apta' },
] as const;

/**
 * Lista de la evaluación curricular (FR-002, FR-004, FR-008): las postulaciones enviadas (sin las
 * retiradas) con su avance y estado, filtrables por puesto, estado y texto. Tarjetas en una
 * columna, que sirven igual en el celular y en el escritorio.
 */
export default function ListaCurricular({
    convocatoria,
    puestos,
    avance,
    postulaciones,
    filtros,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const hayFiltros =
        filtros.puesto !== null ||
        filtros.estado !== null ||
        filtros.buscar !== '';

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: panel(argumentos) },
            { title: 'Evaluación curricular', href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Evaluación curricular · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">
                        Evaluación curricular
                    </h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <p role="status" className="font-semibold">
                        {textoDeAvance(avance.evaluadas, avance.total)}
                    </p>
                </header>

                <Form
                    key={`${filtros.puesto}-${filtros.estado}-${filtros.buscar}`}
                    {...index.form(argumentos)}
                    options={{ preserveScroll: true }}
                    transform={(datos) =>
                        Object.fromEntries(
                            Object.entries(datos).filter(
                                ([, valor]) => valor !== '',
                            ),
                        )
                    }
                    className="grid gap-4 rounded-xl border border-border bg-card p-5 md:grid-cols-[repeat(3,minmax(0,1fr))_auto] md:items-end"
                    aria-label="Filtrar postulaciones"
                >
                    <Campo id="filtro-puesto" etiqueta="Puesto">
                        {() => (
                            <select
                                id="filtro-puesto"
                                name="puesto"
                                defaultValue={filtros.puesto ?? ''}
                                className={CLASE_SELECT}
                            >
                                <option value="">Todos</option>
                                {puestos.map((puesto) => (
                                    <option key={puesto.id} value={puesto.id}>
                                        {puesto.cargo}
                                    </option>
                                ))}
                            </select>
                        )}
                    </Campo>
                    <Campo id="filtro-estado" etiqueta="Estado">
                        {() => (
                            <select
                                id="filtro-estado"
                                name="estado"
                                defaultValue={filtros.estado ?? ''}
                                className={CLASE_SELECT}
                            >
                                <option value="">Todos</option>
                                {ESTADOS.map((estado) => (
                                    <option
                                        key={estado.valor}
                                        value={estado.valor}
                                    >
                                        {estado.etiqueta}
                                    </option>
                                ))}
                            </select>
                        )}
                    </Campo>
                    <Campo
                        id="filtro-buscar"
                        etiqueta="Buscar por DNI o nombre"
                    >
                        {() => (
                            <Input
                                id="filtro-buscar"
                                name="buscar"
                                type="search"
                                maxLength={100}
                                defaultValue={filtros.buscar}
                            />
                        )}
                    </Campo>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" className="h-11">
                            Buscar
                        </Button>
                        {hayFiltros && (
                            <Button asChild variant="outline" className="h-11">
                                <Link href={index(argumentos)}>
                                    Quitar filtros
                                </Link>
                            </Button>
                        )}
                    </div>
                </Form>

                <p role="status" className="text-ayuda font-semibold">
                    {postulaciones.total === 1
                        ? '1 resultado'
                        : `${postulaciones.total} resultados`}
                    {postulaciones.last_page > 1 &&
                        ` · página ${postulaciones.current_page} de ${postulaciones.last_page}`}
                </p>

                {postulaciones.data.length === 0 ? (
                    <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                        {hayFiltros
                            ? 'Ninguna postulación coincide con los filtros.'
                            : 'No hay postulaciones enviadas para evaluar.'}
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {postulaciones.data.map((fila) => (
                            <li
                                key={fila.id}
                                className="grid min-w-0 gap-1 rounded-xl border border-border bg-card p-4"
                            >
                                <Link
                                    href={show({
                                        ...argumentos,
                                        postulacion: fila.id,
                                    })}
                                    className="w-fit rounded-sm font-mono font-semibold text-primary underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                >
                                    <span className="sr-only">
                                        Evaluar la postulación{' '}
                                    </span>
                                    {fila.codigo}
                                </Link>
                                <p className="font-semibold break-words">
                                    {fila.nombres}
                                </p>
                                <p className="text-ayuda text-muted-foreground">
                                    {fila.puesto}
                                </p>
                                <p className="text-ayuda">
                                    <span className="font-semibold">
                                        {fila.estado_etiqueta}
                                    </span>{' '}
                                    · {fila.marcas_hechas} de{' '}
                                    {fila.marcas_total} requisitos marcados
                                </p>
                                {fila.reclamo_fundado && (
                                    <p className="text-ayuda font-semibold">
                                        {fila.reclamo_fundado.numero} fundado:
                                        se puede corregir esta evaluación.
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {(postulaciones.prev_page_url ||
                    postulaciones.next_page_url) && (
                    <nav
                        aria-label="Paginación"
                        className="flex justify-between gap-2"
                    >
                        {postulaciones.prev_page_url ? (
                            <Button variant="outline" asChild>
                                <Link href={postulaciones.prev_page_url}>
                                    Anterior
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {postulaciones.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={postulaciones.next_page_url}>
                                    Siguiente
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
