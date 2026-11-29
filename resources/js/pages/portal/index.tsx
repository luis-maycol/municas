import { Head } from '@inertiajs/react';
import Filtros from '@/components/portal/filtros';
import Resultados from '@/components/portal/resultados';
import portal from '@/routes/portal';
import type {
    FiltrosDelPortal,
    OpcionesDelPortal,
    PaginaDeConvocatorias,
} from '@/types/portal';

type Props = {
    convocatorias: PaginaDeConvocatorias;
    filtros: FiltrosDelPortal;
    opciones: OpcionesDelPortal;
    hora_servidor: string;
};

/**
 * Catálogo público de convocatorias (`/convocatorias`, US3, FR-029, FR-030): filtros, tarjetas
 * apiladas en celular y tabla desde 1024 px, de 20 en 20. Sin sesión y con tuteo.
 */
export default function PortalIndex({
    convocatorias,
    filtros,
    opciones,
}: Props) {
    return (
        <>
            <Head title="Convocatorias CAS" />

            <header className="mb-6 grid gap-2">
                <h1 className="text-titulo-pagina font-bold tracking-tight">
                    Convocatorias CAS de las municipalidades
                </h1>
                <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                    Encuentra las convocatorias de las municipalidades que usan
                    MuniCAS. Filtra por provincia, estado o cargo y abre cada
                    una para ver sus puestos, requisitos, cronograma y bases.
                </p>
            </header>

            <Filtros
                filtros={filtros}
                opciones={opciones}
                accion={portal.index.form()}
                limpiar={portal.index()}
            />

            <Resultados
                convocatorias={convocatorias}
                filtros={filtros}
                rutaDe={(opciones) => portal.index(opciones)}
            />
        </>
    );
}
