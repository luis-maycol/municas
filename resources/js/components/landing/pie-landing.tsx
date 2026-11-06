import { Link } from '@inertiajs/react';
import { politicaPrivacidad } from '@/routes';

const ENLACE =
    'rounded-sm text-ayuda text-foreground underline underline-offset-4 hover:decoration-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * Pie de la landing: política de privacidad y correo de contacto (si está configurado).
 */
export default function PieLanding({
    correoContacto,
}: {
    correoContacto: string | null;
}) {
    return (
        <footer className="mx-auto flex max-w-[1080px] flex-col gap-4 px-4 py-8 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p className="text-ayuda text-muted-foreground">
                MuniCAS · Plataforma de convocatorias CAS municipales
            </p>

            <ul className="flex flex-wrap items-center gap-x-6 gap-y-2">
                <li>
                    <Link href={politicaPrivacidad()} className={ENLACE}>
                        Política de privacidad
                    </Link>
                </li>
                {correoContacto && (
                    <li>
                        <a href={`mailto:${correoContacto}`} className={ENLACE}>
                            {correoContacto}
                        </a>
                    </li>
                )}
            </ul>
        </footer>
    );
}
