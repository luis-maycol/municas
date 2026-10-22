import { Badge } from '@/components/ui/badge';

const VARIANTES = {
    activa: 'secondary',
    suspendida: 'outline',
    de_baja: 'destructive',
} as const;

export default function EstadoMunicipalidad({
    estado,
    etiqueta,
}: {
    estado: string;
    etiqueta: string;
}) {
    const variante =
        estado in VARIANTES
            ? VARIANTES[estado as keyof typeof VARIANTES]
            : 'outline';

    return (
        <Badge variant={variante} className="h-6 rounded-full px-2.5">
            {etiqueta}
        </Badge>
    );
}
