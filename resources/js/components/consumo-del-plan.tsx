export type MetricasDeUso = {
    usuarios: number;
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
}: {
    etiqueta: string;
    usado: number;
    maximo: number;
    texto: string;
}) {
    const porcentaje = Math.min(
        100,
        Math.round((usado / Math.max(maximo, 1)) * 100),
    );

    return (
        <div className="grid gap-1.5">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                <dt className="text-muted-foreground">{etiqueta}</dt>
                <dd className="font-semibold">
                    {texto}{' '}
                    <span className="font-normal text-muted-foreground">
                        ({porcentaje} %)
                    </span>
                </dd>
            </div>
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
        <dl className="grid gap-4">
            <BarraDeConsumo
                etiqueta="Usuarios activos"
                usado={metricas.usuarios}
                maximo={metricas.plan.max_usuarios}
                texto={`${metricas.usuarios} de ${metricas.plan.max_usuarios}`}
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
        </dl>
    );
}
