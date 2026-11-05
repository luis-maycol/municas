import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type Props = {
    routes?: {
        options: UrlMethodPair;
        submit: UrlMethodPair;
    };
    label?: string;
    loadingLabel?: string;
    separator?: string;
    /**
     * Fondo sobre el que se dibuja el separador: `pagina` (por defecto, confirmar
     * contraseña) o `tarjeta` (dentro de la tarjeta blanca del inicio de sesión).
     */
    fondo?: 'pagina' | 'tarjeta';
};

export default function PasskeyVerify({
    routes,
    label,
    loadingLabel,
    separator,
    fondo = 'pagina',
}: Props = {}) {
    const { verify, isLoading, error, isSupported } = usePasskeyVerify({
        ...(routes && {
            routes: {
                options: routes.options.url,
                submit: routes.submit.url,
            },
        }),
        onSuccess: (response) => {
            router.visit(response.redirect ?? '/dashboard');
        },
    });

    if (!isSupported) {
        return null;
    }

    return (
        <>
            <div className="grid gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className={cn(
                        'w-full',
                        fondo === 'tarjeta' &&
                            'h-auto min-h-12 py-2.5 whitespace-normal',
                    )}
                    onClick={verify}
                    disabled={isLoading}
                >
                    {isLoading ? <Spinner /> : <KeyRound className="h-4 w-4" />}
                    {isLoading
                        ? (loadingLabel ?? 'Verificando...')
                        : (label ?? 'Iniciar sesión con llave de acceso')}
                </Button>
                {error && (
                    <InputError message={error} className="text-center" />
                )}
            </div>

            <div className="relative my-6">
                <div className="absolute inset-0 flex items-center">
                    <Separator className="w-full" />
                </div>
                <div className="relative flex justify-center text-ayuda uppercase">
                    <span
                        className={cn(
                            fondo === 'tarjeta' ? 'bg-card' : 'bg-background',
                            'px-2 text-muted-foreground',
                        )}
                    >
                        {separator ?? 'O continuar con el correo'}
                    </span>
                </div>
            </div>
        </>
    );
}
