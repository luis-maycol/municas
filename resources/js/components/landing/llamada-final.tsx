import { Mail } from 'lucide-react';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';
import { Button } from '@/components/ui/button';

/**
 * Llamada final con la sección `#demo` (FR-011): por ahora ofrece el correo de contacto;
 * el formulario de solicitud llega con T186.
 */
export default function LlamadaFinal({
    correoContacto,
}: {
    correoContacto: string | null;
}) {
    return (
        <section
            id="demo"
            aria-labelledby="titulo-demo"
            className="scroll-mt-24 px-4 py-12 sm:px-6"
        >
            <div className="mx-auto flex max-w-[1080px] flex-col items-center gap-4 rounded-[28px] bg-landing-contraste px-6 py-14 text-center text-primary-foreground sm:px-12">
                <TituloDeSeccion id="titulo-demo">
                    Tu próxima convocatoria CAS, <Acento>sin papel</Acento>
                </TituloDeSeccion>
                <p className="max-w-[52ch] text-cuerpo text-landing-lienzo">
                    Te mostramos el sistema con datos de prueba y resolvemos tus
                    dudas sobre la contratación.
                </p>

                {correoContacto ? (
                    <Button
                        asChild
                        variant="outline"
                        className="mt-2 h-11 rounded-full border-transparent bg-card px-6 text-foreground hover:bg-muted"
                    >
                        <a
                            href={`mailto:${correoContacto}?subject=${encodeURIComponent('Demostración de MuniCAS')}`}
                        >
                            <Mail aria-hidden="true" />
                            Escríbenos a {correoContacto}
                        </a>
                    </Button>
                ) : (
                    <p className="text-cuerpo font-semibold">
                        Muy pronto podrás pedir tu demostración desde aquí.
                    </p>
                )}
            </div>
        </section>
    );
}
