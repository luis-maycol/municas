export type MetricasDeUso = {
    usuarios: number;
    usuarios_activos: number;
    invitaciones_pendientes: number;
    convocatorias_activas: number;
    almacenamiento_bytes: number;
    plan: {
        nombre: string;
        max_usuarios: number;
        max_convocatorias_activas: number;
        max_almacenamiento_mb: number;
    };
};

const BYTES_POR_MB = 1024 * 1024;

const formatoDeMegas = new Intl.NumberFormat('es-PE', {
    maximumFractionDigits: 1,
});

function BarraDeConsumo({
    etiqueta,
    usado,
    maximo,
    texto,
    ayuda,
}: {
    etiqueta: string;
    usado: number;
    maximo: number;
    texto: string;
    ayuda?: string;
}) {
    const porcentaje = Math.min(
        100,
        Math.round((usado / Math.max(maximo, 1)) * 100),
    );

    return (
        <div className="grid gap-1.5">
            <p className="flex flex-wrap items-baseline justify-between gap-x-3 text-celda">
                <span className="text-muted-foreground">{etiqueta}</span>
                <span className="font-semibold">
                    {texto}{' '}
                    <span className="font-normal text-muted-foreground">
                        ({porcentaje} %)
                    </span>
                </span>
            </p>
            <div
                role="img"
                aria-label={`${etiqueta}: ${porcentaje} % del límite del plan`}
                className="h-2 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary"
                    style={{ width: `${porcentaje}%` }}
                />
            </div>
            {ayuda && (
                <p className="text-ayuda text-muted-foreground">{ayuda}</p>
            )}
        </div>
    );
}

/**
 * Consumo de una municipalidad frente a su plan (FR-016): cada barra lleva la cifra en texto,
 * no solo el color. Solo agregados; nunca datos de postulantes ni de expedientes.
 */
export default function ConsumoDelPlan({
    metricas,
}: {
    metricas: MetricasDeUso;
}) {
    const megasUsados = metricas.almacenamiento_bytes / BYTES_POR_MB;

    return (
        <div className="grid gap-4">
            <BarraDeConsumo
                etiqueta="Usuarios"
                usado={metricas.usuarios}
                maximo={metricas.plan.max_usuarios}
                texto={`${metricas.usuarios} de ${metricas.plan.max_usuarios}`}
                ayuda={`${metricas.usuarios_activos} ${metricas.usuarios_activos === 1 ? 'activo' : 'activos'} y ${metricas.invitaciones_pendientes} ${metricas.invitaciones_pendientes === 1 ? 'invitación pendiente' : 'invitaciones pendientes'}, como cuenta el límite del plan.`}
            />
            <BarraDeConsumo
                etiqueta="Convocatorias activas"
                usado={metricas.convocatorias_activas}
                maximo={metricas.plan.max_convocatorias_activas}
                texto={`${metricas.convocatorias_activas} de ${metricas.plan.max_convocatorias_activas}`}
            />
            <BarraDeConsumo
                etiqueta="Almacenamiento"
                usado={megasUsados}
                maximo={metricas.plan.max_almacenamiento_mb}
                texto={`${formatoDeMegas.format(megasUsados)} MB de ${formatoDeMegas.format(metricas.plan.max_almacenamiento_mb)} MB`}
            />
        </div>
    );
}
