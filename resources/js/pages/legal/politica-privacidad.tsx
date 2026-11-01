import { Head } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Props = {
    version: string;
};

/**
 * Política de privacidad que el ciudadano acepta al registrarse (FR-010f). El texto es
 * provisional: el definitivo lo entrega el área legal (Assumptions de la spec).
 */
export default function PoliticaPrivacidad({ version }: Props) {
    return (
        <>
            <Head title="Política de privacidad" />

            <article className="rounded-xl border border-border bg-card p-6 sm:p-8">
                <header className="mb-6">
                    <h1 className="text-titulo-pagina font-bold tracking-tight">
                        Política de privacidad
                    </h1>
                    <p className="mt-2 text-cuerpo text-muted-foreground">
                        Versión{' '}
                        <span className="font-mono text-foreground">
                            {version}
                        </span>
                    </p>
                </header>

                <Alert variant="warning" role="note" className="mb-8">
                    <AlertTitle>Texto provisional</AlertTitle>
                    <AlertDescription>
                        <p>
                            Esta versión es de prueba y será reemplazada por el
                            texto que apruebe el área legal.
                        </p>
                    </AlertDescription>
                </Alert>

                <div className="max-w-[72ch] space-y-8 text-cuerpo leading-relaxed text-foreground">
                    <section aria-labelledby="finalidad">
                        <h2
                            id="finalidad"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Para qué usamos tus datos
                        </h2>
                        <p>
                            Usamos tus datos personales para crear tu cuenta de
                            postulante y gestionar tus postulaciones a
                            convocatorias CAS de las municipalidades que usan
                            MuniCAS, conforme a la Ley N.° 29733, Ley de
                            Protección de Datos Personales.
                        </p>
                    </section>

                    <section aria-labelledby="datos">
                        <h2
                            id="datos"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Qué datos registramos
                        </h2>
                        <ul className="list-disc space-y-1 pl-5">
                            <li>
                                DNI, nombres y apellidos y fecha de nacimiento.
                            </li>
                            <li>Correo electrónico y número de celular.</li>
                            <li>
                                La formación y la experiencia que tú agregues a
                                tu perfil.
                            </li>
                            <li>
                                La fecha en que aceptaste esta política y su
                                versión.
                            </li>
                        </ul>
                    </section>

                    <section aria-labelledby="acceso">
                        <h2
                            id="acceso"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Quién puede verlos
                        </h2>
                        <p>
                            Solo el personal de la municipalidad a cuya
                            convocatoria postulas puede ver los datos de esa
                            postulación. En las publicaciones tu DNI aparece
                            parcialmente oculto.
                        </p>
                    </section>

                    <section aria-labelledby="derechos">
                        <h2
                            id="derechos"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Tus derechos
                        </h2>
                        <p>
                            Desde tu perfil puedes actualizar tu correo y tu
                            celular, pedir la corrección de tu DNI, nombres o
                            fecha de nacimiento y solicitar la eliminación de tu
                            cuenta. Los datos de los procesos en los que ya
                            postulaste se conservan por transparencia del
                            concurso.
                        </p>
                    </section>

                    <section aria-labelledby="conservacion">
                        <h2
                            id="conservacion"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Cuánto tiempo los conservamos
                        </h2>
                        <p>
                            [Plazo de conservación por definir con el área
                            legal.]
                        </p>
                    </section>
                </div>
            </article>
        </>
    );
}
