import FormularioDemo from '@/components/landing/formulario-demo';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';

type Props = {
    correoContacto: string;
    marca: string;
    politicaVersion: string;
    conservacionMeses: number;
};

/**
 * Llamada final con la sección `#demo` (FR-011, FR-017): el formulario de solicitud de demo.
 * La página solo la muestra si hay `MUNICAS_CORREO_CONTACTO`, que es el correo para pedir que
 * se borren los datos antes de tiempo (FR-022b).
 */
export default function LlamadaFinal({
    correoContacto,
    marca,
    politicaVersion,
    conservacionMeses,
}: Props) {
    return (
        <section
            id="demo"
            aria-labelledby="titulo-demo"
            className="scroll-mt-24 px-4 py-12 sm:px-6"
        >
            <div className="mx-auto flex max-w-[1080px] flex-col items-center gap-4 rounded-[28px] bg-primary px-4 py-12 text-center text-primary-foreground sm:px-12 sm:py-14">
                <TituloDeSeccion id="titulo-demo">
                    Tu próxima convocatoria CAS, <Acento>sin papel</Acento>
                </TituloDeSeccion>
                <p className="max-w-[52ch] text-cuerpo text-primary-soft">
                    Te mostramos el sistema con datos de prueba y resolvemos tus
                    dudas sobre la contratación. Déjanos tus datos y te
                    escribimos para agendarla.
                </p>

                <div className="mt-4 w-full max-w-[720px]">
                    <FormularioDemo
                        marca={marca}
                        politicaVersion={politicaVersion}
                        conservacionMeses={conservacionMeses}
                        correoContacto={correoContacto}
                    />
                </div>
            </div>
        </section>
    );
}
