import { Head } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Props = {
    version: string;
    conservacion_meses: number;
    correo_contacto: string | null;
};

/**
 * Política de privacidad que el ciudadano acepta al registrarse (FR-010f) y quien pide una
 * demo desde la landing (FR-017, FR-022b). El texto es provisional: el definitivo lo entrega
 * el área legal (Assumptions de la spec).
 */
export default function PoliticaPrivacidad({
    version,
    conservacion_meses,
    correo_contacto,
}: Props) {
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
                            cuenta.
                        </p>
                        <p className="mt-3">
                            Cuando aprobamos la eliminación, los datos de tu
                            perfil y tus borradores sin enviar se eliminan de la
                            aplicación. Las postulaciones que ya enviaste, con
                            sus declaraciones y documentos, se conservan
                            bloqueadas: solo las ven quienes las necesitan para
                            el concurso y la auditoría. La constancia sigue
                            pudiendo verificarse, sin datos personales.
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
                            Las postulaciones enviadas de una cuenta eliminada
                            se conservan por el plazo del proceso, contado desde
                            el cierre de la postulación, y luego se eliminan sus
                            datos personales y documentos.
                        </p>
                        <p className="mt-3">
                            Las copias de respaldo cifradas de lo que eliminamos
                            de la aplicación se eliminan automáticamente en un
                            máximo de 30 días. Solo se usan para recuperar el
                            servicio ante una pérdida.
                        </p>
                        <p className="mt-3">
                            [Duración de los demás plazos por definir con el
                            área legal.]
                        </p>
                    </section>

                    <section aria-labelledby="demo">
                        <h2
                            id="demo"
                            className="mb-2 text-titulo-tarjeta font-semibold"
                        >
                            Si pides una demostración
                        </h2>
                        <p>
                            Cuando una municipalidad pide una demostración desde
                            la página principal de MuniCAS, guardamos el nombre,
                            el cargo, la municipalidad, el correo, el celular
                            (si lo indicas) y el mensaje, junto con la fecha y
                            la versión de esta política que aceptaste. Los
                            usamos solo para responder a la solicitud y
                            coordinar la demostración; no enviamos publicidad ni
                            los compartimos con terceros.
                        </p>
                        <p className="mt-3">
                            Conservamos los datos de contacto{' '}
                            {conservacion_meses} meses desde que recibimos la
                            solicitud. Pasado ese plazo se anonimizan
                            automáticamente: se borran el nombre, el cargo, el
                            correo, el celular y el mensaje, y solo queda el
                            nombre de la municipalidad y las fechas. Las copias
                            de respaldo cifradas con los datos anteriores se
                            eliminan automáticamente en un máximo de 30 días.
                        </p>
                        {correo_contacto && (
                            <p className="mt-3">
                                Si quieres que los borremos antes, escríbenos a{' '}
                                <a
                                    href={`mailto:${correo_contacto}`}
                                    className="font-semibold break-all text-primary underline underline-offset-4 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    {correo_contacto}
                                </a>
                                .
                            </p>
                        )}
                    </section>
                </div>
            </article>
        </>
    );
}
