import { Form, Link } from '@inertiajs/react';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { FiltrosDelPortal, OpcionesDelPortal } from '@/types/portal';
import type { RouteDefinition, RouteFormDefinition } from '@/wayfinder';

/**
 * Filtros del catálogo (FR-030): formulario `GET` con etiquetas visibles hacia `accion` (el
 * portal o la página de una municipalidad); los filtros quedan en la dirección para poder
 * compartirla. Sin `municipalidades` (página de una municipalidad, US7) no se ofrece ese filtro.
 */
export default function Filtros({
    filtros,
    opciones,
    accion,
    limpiar,
}: {
    filtros: FiltrosDelPortal;
    opciones: OpcionesDelPortal;
    accion: RouteFormDefinition<'get'>;
    limpiar: RouteDefinition<'get'>;
}) {
    const hayFiltros = Object.values(filtros).some((valor) => valor !== null);

    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            transform={(datos) =>
                Object.fromEntries(
                    Object.entries(datos).filter(([, valor]) => valor !== ''),
                )
            }
            className="grid gap-4 rounded-xl border border-border bg-card p-5 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto] lg:items-end"
            aria-label="Filtrar convocatorias"
        >
            {opciones.municipalidades.length > 0 && (
                <Campo id="filtro-municipalidad" etiqueta="Municipalidad">
                    {() => (
                        <select
                            id="filtro-municipalidad"
                            name="municipalidad"
                            defaultValue={filtros.municipalidad ?? ''}
                            className={CLASE_SELECT}
                        >
                            <option value="">Todas</option>
                            {opciones.municipalidades.map((municipalidad) => (
                                <option
                                    key={municipalidad.slug}
                                    value={municipalidad.slug}
                                >
                                    {municipalidad.razon_social}
                                </option>
                            ))}
                        </select>
                    )}
                </Campo>
            )}

            <Campo id="filtro-provincia" etiqueta="Provincia">
                {() => (
                    <select
                        id="filtro-provincia"
                        name="provincia"
                        defaultValue={filtros.provincia ?? ''}
                        className={CLASE_SELECT}
                    >
                        <option value="">Todas</option>
                        {opciones.provincias.map((provincia) => (
                            <option
                                key={provincia.codigo}
                                value={provincia.codigo}
                            >
                                {provincia.nombre}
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
                        {opciones.estados.map((estado) => (
                            <option key={estado.valor} value={estado.valor}>
                                {estado.etiqueta}
                            </option>
                        ))}
                    </select>
                )}
            </Campo>

            <Campo
                id="filtro-cargo"
                etiqueta="Cargo"
                ayuda="Por ejemplo, asistente o chofer."
            >
                {(describedBy) => (
                    <Input
                        id="filtro-cargo"
                        name="cargo"
                        type="search"
                        maxLength={100}
                        defaultValue={filtros.cargo ?? ''}
                        aria-describedby={describedBy}
                    />
                )}
            </Campo>

            <div className="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-1 lg:mb-7">
                <Button type="submit" className="h-11">
                    Filtrar
                </Button>
                {hayFiltros && (
                    <Button asChild variant="outline" className="h-11">
                        <Link href={limpiar}>Quitar filtros</Link>
                    </Button>
                )}
            </div>
        </Form>
    );
}
