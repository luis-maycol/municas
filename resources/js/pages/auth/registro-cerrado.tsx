import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { home, login } from '@/routes';

/**
 * Registro de postulantes cerrado en producción hasta el acuerdo de tratamiento de datos
 * (spec 003, FR-038a). Mismo diseño de autenticación; el título lo pone el layout.
 */
export default function RegistroCerrado() {
    return (
        <>
            <Head title="Registro de postulantes" />

            <div className="flex flex-col gap-6 text-center">
                <p className="text-cuerpo text-muted-foreground">
                    Todavía no puedes crear tu cuenta de postulante. Cuando el
                    registro esté abierto, podrás postular a las convocatorias
                    de cualquier municipalidad con una sola cuenta.
                </p>

                <div className="flex flex-col items-center gap-3">
                    <TextLink href={home()} className="text-celda">
                        Ir a la página de inicio
                    </TextLink>
                    <TextLink href={login()} className="text-celda">
                        Iniciar sesión
                    </TextLink>
                </div>
            </div>
        </>
    );
}

RegistroCerrado.layout = {
    title: 'El registro de postulantes abrirá pronto',
    description: 'Si eres personal municipal, entras con tu invitación.',
};
