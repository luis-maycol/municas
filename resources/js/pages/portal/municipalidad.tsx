import { Head } from '@inertiajs/react';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import BotonAsistente from '@/components/portal/asistente/boton-asistente';
import AvisoMunicipalidad from '@/components/portal/aviso-municipalidad';
import Filtros from '@/components/portal/filtros';
import Resultados from '@/components/portal/resultados';
import portal from '@/routes/portal';
import type {
    AsistenteDelPortal,
    FiltrosDelPortal,
    MunicipalidadPublica,
    OpcionesDelPortal,
    PaginaDeConvocatorias,
    ProvinciaPublica,
} from '@/types/portal';

type Props = {
    municipalidad: MunicipalidadPublica & {
        provincia: ProvinciaPublica | null;
    };
    convocatorias: PaginaDeConvocatorias;
    filtros: FiltrosDelPortal;
    opciones: OpcionesDelPortal;
    hora_servidor: string;
    asistente: AsistenteDelPortal;
};

/**
 * Página pública de una municipalidad (`/{identificador}`, US7, FR-033): su logo, su razón
 * social y su provincia, el aviso si está suspendida o de baja, y sus convocatorias con los
 * filtros del portal salvo el de municipalidad. Pensada para enlazarla desde su web y sus
 * redes. Sin sesión y con tuteo.
 */
export default function PortalMunicipalidad({
    municipalidad,
    convocatorias,
    filtros,
    opciones,
    asistente,
}: Props) {
    const ruta = (consulta?: Parameters<typeof portal.municipalidad>[1]) =>
        portal.municipalidad(municipalidad.slug, consulta);

    return (
        <>
            <Head title={municipalidad.razon_social} />

            <header className="mb-6 grid gap-4">
                <div className="flex items-center gap-4">
                    <LogoMunicipalidad
                        razonSocial={municipalidad.razon_social}
                        src={municipalidad.logo_url}
                        width={64}
                        height={64}
                        className="size-16"
                    />
                    <div className="min-w-0">
                        <h1 className="text-titulo-pagina font-bold tracking-tight">
                            {municipalidad.razon_social}
                        </h1>
                        <p className="text-cuerpo text-muted-foreground">
                            {municipalidad.provincia
                                ? `Provincia de ${municipalidad.provincia.nombre}`
                                : 'Provincia no registrada'}
                        </p>
                    </div>
                </div>
                <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                    Estas son las convocatorias CAS de la municipalidad. Abre
                    cada una para ver sus puestos, requisitos, cronograma y
                    bases.
                </p>
                <AvisoMunicipalidad municipalidad={municipalidad} />
            </header>

            <Filtros
                filtros={filtros}
                opciones={opciones}
                accion={portal.municipalidad.form(municipalidad.slug)}
                limpiar={portal.municipalidad(municipalidad.slug)}
            />

            <Resultados
                convocatorias={convocatorias}
                filtros={filtros}
                rutaDe={ruta}
            />

            <BotonAsistente asistente={asistente} />
        </>
    );
}
