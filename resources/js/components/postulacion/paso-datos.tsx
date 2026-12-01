import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatearDiaDeCalendario } from '@/lib/fecha';
import { show } from '@/routes/postulacion';
import { show as perfil } from '@/routes/postulante/perfil';
import type {
    PerfilDelAsistente,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

/**
 * Paso «Datos» (FR-036): la identidad del postulante, de solo lectura. Se copia en cada versión
 * tal como está al enviar; si algo está mal, se pide la corrección desde el perfil.
 */
export default function PasoDatos({
    ruta,
    perfil: identidad,
}: {
    ruta: RutaDeLaConvocatoria;
    perfil: PerfilDelAsistente;
}) {
    const datos = [
        { etiqueta: 'DNI', valor: identidad.dni ?? 'Sin registrar' },
        {
            etiqueta: 'Nombres y apellidos',
            valor: identidad.nombres ?? 'Sin registrar',
        },
        {
            etiqueta: 'Fecha de nacimiento',
            valor: formatearDiaDeCalendario(identidad.fecha_nacimiento),
        },
    ];

    return (
        <div className="grid gap-5">
            <dl className="grid gap-4 rounded-xl border border-border bg-card p-5 sm:grid-cols-3">
                {datos.map(({ etiqueta, valor }) => (
                    <div key={etiqueta} className="grid gap-0.5">
                        <dt className="text-ayuda text-muted-foreground">
                            {etiqueta}
                        </dt>
                        <dd className="text-cuerpo font-semibold">{valor}</dd>
                    </div>
                ))}
            </dl>
            <p className="text-cuerpo text-muted-foreground">
                Estos datos se copian en tu postulación al enviarla. Si alguno
                está mal, pide la corrección desde{' '}
                <Link
                    href={perfil()}
                    className="font-semibold text-primary underline underline-offset-4"
                >
                    tu perfil
                </Link>
                .
            </p>
            <div>
                <Button asChild>
                    <Link
                        href={show(ruta, { query: { paso: 'declaraciones' } })}
                    >
                        Continuar
                    </Link>
                </Button>
            </div>
        </div>
    );
}
