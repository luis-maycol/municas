import { Alert, AlertDescription } from '@/components/ui/alert';

type Props = {
    registradas: number;
    tope: number;
    plural: string;
};

/**
 * Cuántos registros lleva el postulante frente al tope (FR-013). Con el tope alcanzado se
 * avisa en texto, no solo deshabilitando el botón.
 */
export default function ContadorDelTope({ registradas, tope, plural }: Props) {
    if (registradas >= tope) {
        return (
            <Alert variant="warning">
                <AlertDescription>
                    Ya registraste {tope} {plural}, el máximo permitido. Elimina
                    una desde tu perfil para agregar otra.
                </AlertDescription>
            </Alert>
        );
    }

    return (
        <p className="text-ayuda text-muted-foreground">
            Llevas {registradas} de {tope} {plural} registradas.
        </p>
    );
}
