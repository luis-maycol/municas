import { Mail } from 'lucide-react';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';
import { Button } from '@/components/ui/button';

/**
 * Llamada final con la sección `#demo` (FR-011). Mientras no exista el formulario (T186),
 * la demo se pide por correo: la página solo la muestra si hay `MUNICAS_CORREO_CONTACTO`.
 */
export default function LlamadaFinal({
    correoContacto,
}: {
    correoContacto: string;
}) {
    const mailto = `mailto:${correoContacto}?subject=${encodeURIComponent('Demostración de MuniCAS')}`;

    return (
        <section
            id="demo"
            aria-labelledby="titulo-demo"
            className="scroll-mt-24 px-4 py-12 sm:px-6"
        >
            <div className="mx-auto flex max-w-[1080px] flex-col items-center gap-4 rounded-[28px] bg-primary px-6 py-14 text-center text-primary-foreground sm:px-12">
                <TituloDeSeccion id="titulo-demo">
                    Tu próxima convocatoria CAS, <Acento>sin papel</Acento>
                </TituloDeSeccion>
                <p className="max-w-[52ch] text-cuerpo text-primary-soft">
                    Te mostramos el sistema con datos de prueba y resolvemos tus
                    dudas sobre la contratación.
                </p>

                <div className="mt-2 flex flex-col items-center gap-3 sm:flex-row">
                    <Button
                        asChild
                        variant="outline"
                        className="h-11 rounded-full border-transparent bg-card px-6 text-foreground hover:bg-muted"
                    >
                        <a href={mailto}>
                            <Mail aria-hidden="true" />
                            Agendar demostración
                        </a>
                    </Button>
                    <a
                        href={`mailto:${correoContacto}`}
                        className="inline-flex min-h-11 items-center rounded-full px-4 text-cuerpo font-semibold break-all text-primary-foreground underline underline-offset-4 hover:decoration-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        {correoContacto}
                    </a>
                </div>
            </div>
        </section>
    );
}
