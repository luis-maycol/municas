export type LimiteDeUsuarios = {
    maximo: number;
    en_uso: number;
    puede_crear: boolean;
};

/**
 * Uso del límite de usuarios del plan: activos más invitaciones pendientes (FR-005).
 */
export default function UsoDelPlan({ limite }: { limite: LimiteDeUsuarios }) {
    const porcentaje = Math.min(
        100,
        Math.round((limite.en_uso / Math.max(limite.maximo, 1)) * 100),
    );

    return (
        <section
            aria-label="Uso del plan"
            className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-border bg-card p-5"
        >
            <div className="min-w-0 flex-[1_1_280px]">
                <p className="mb-2 text-celda">
                    <strong className="font-semibold">
                        {limite.en_uso} de {limite.maximo} usuarios
                    </strong>{' '}
                </p>
                <div
                    role="img"
                    aria-label={`${porcentaje} % del límite de usuarios usado`}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full rounded-full bg-primary"
                        style={{ width: `${porcentaje}%` }}
                    />
                </div>
            </div>
            {limite.puede_crear ? (
                <p className="flex-[1_1_220px] text-ayuda text-muted-foreground">
                    Cuentan los usuarios activos y las invitaciones pendientes.
                    Al llegar al límite no se podrán emitir nuevas invitaciones.
                </p>
            ) : (
                <p
                    role="status"
                    className="flex-[1_1_220px] rounded-lg bg-warning-soft px-3 py-2 text-ayuda text-warning"
                >
                    Se alcanzó el límite del plan. Para invitar a alguien más,
                    hay que desactivar a un usuario o pedir un plan mayor al
                    Súper Admin.
                </p>
            )}
        </section>
    );
}
