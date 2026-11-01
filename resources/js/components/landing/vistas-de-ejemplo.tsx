import type { ReactNode } from 'react';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';

/**
 * Etiqueta visible de las vistas del producto (FR-013): son datos de ejemplo, no clientes.
 */
function EtiquetaDeEjemplo() {
    return (
        <p className="text-ayuda font-semibold text-landing-lienzo">
            Datos de ejemplo
        </p>
    );
}

/**
 * Marco oscuro de una vista del producto: lo decorativo va con `aria-hidden` y el lector de
 * pantalla recibe un resumen en texto (R-28).
 */
function VistaDeEjemplo({
    resumen,
    children,
}: {
    resumen: string;
    children: ReactNode;
}) {
    return (
        <figure className="flex flex-col gap-3 rounded-[18px] bg-landing-contraste p-4 text-primary-foreground sm:p-5">
            <EtiquetaDeEjemplo />
            <div aria-hidden="true" className="flex flex-col gap-2">
                {children}
            </div>
            <figcaption className="sr-only">{resumen}</figcaption>
        </figure>
    );
}

function FilaDeEjemplo({
    principal,
    detalle,
    estado,
}: {
    principal: string;
    detalle: string;
    estado: string;
}) {
    return (
        <div className="flex items-center justify-between gap-3 rounded-lg bg-card px-3 py-2.5 text-ayuda text-foreground">
            <span className="min-w-0 truncate">
                <span className="font-semibold">{principal}</span> · {detalle}
            </span>
            <span className="shrink-0 text-muted-foreground">{estado}</span>
        </div>
    );
}

function Bloque({
    rotulo,
    titulo,
    texto,
    vista,
    invertido = false,
}: {
    rotulo: string;
    titulo: string;
    texto: string;
    vista: ReactNode;
    invertido?: boolean;
}) {
    return (
        <article className="grid items-center gap-6 rounded-[22px] bg-card p-5 text-foreground sm:p-8 md:grid-cols-2 md:gap-10 [&>*]:min-w-0">
            <div className={invertido ? 'md:order-2' : undefined}>
                <p className="font-acento text-cuerpo text-muted-foreground italic">
                    {rotulo}
                </p>
                <h3 className="mt-2 text-titulo-pagina font-bold tracking-[-0.02em]">
                    {titulo}
                </h3>
                <p className="mt-3 max-w-[60ch] text-cuerpo text-muted-foreground">
                    {texto}
                </p>
            </div>
            <div className={invertido ? 'md:order-1' : undefined}>{vista}</div>
        </article>
    );
}

/**
 * Sección «Producto» (FR-011, FR-013, FR-016): banda de contraste en verde petróleo con tres
 * vistas de la aplicación dibujadas con componentes y datos fijos de ejemplo.
 */
export default function VistasDeEjemplo() {
    return (
        <section
            id="producto"
            aria-labelledby="titulo-producto"
            className="scroll-mt-24 bg-landing-contraste px-4 py-16 text-primary-foreground sm:px-6 sm:py-20"
        >
            <div className="mx-auto flex max-w-[1080px] flex-col gap-6">
                <header className="mx-auto max-w-[760px] text-center">
                    <p className="mx-auto w-fit rounded-full bg-card px-3 py-1 font-acento text-ayuda text-foreground italic">
                        Todo el proceso
                    </p>
                    <TituloDeSeccion id="titulo-producto" className="mt-4">
                        Un solo lugar para <Acento>quien convoca</Acento> y para{' '}
                        <Acento>quien postula</Acento>
                    </TituloDeSeccion>
                    <p className="mx-auto mt-4 max-w-[60ch] text-cuerpo text-landing-lienzo">
                        Cada municipalidad trabaja en su propio espacio. El
                        ciudadano reutiliza sus datos en todas.
                    </p>
                </header>

                <Bloque
                    rotulo="Para Recursos Humanos"
                    titulo="Publica, recibe y evalúa sin papel"
                    texto="Invita a tu equipo con roles, publica la convocatoria con sus bases y recibe cada expediente en línea, con fecha y hora de la base de datos. Cada acción queda en la auditoría."
                    vista={
                        <VistaDeEjemplo resumen="Ejemplo de la pantalla de usuarios de una municipalidad: 9 de 15 usuarios del plan Estándar, con dos cuentas activas de Recursos Humanos y de evaluación, y una invitación pendiente.">
                            <div className="flex flex-wrap items-center justify-between gap-2 text-ayuda">
                                <span>Usuarios · Municipalidad de ejemplo</span>
                                <span className="rounded-full bg-card px-3 py-1 font-semibold text-foreground">
                                    Invitar usuario
                                </span>
                            </div>
                            <div className="rounded-lg bg-card px-3 py-2.5 text-ayuda text-foreground">
                                <div className="flex justify-between gap-3">
                                    <span className="font-semibold">
                                        9 de 15 usuarios
                                    </span>
                                    <span className="text-muted-foreground">
                                        Plan Estándar
                                    </span>
                                </div>
                                <div className="mt-2 h-2 rounded-full bg-muted">
                                    <div className="h-2 w-3/5 rounded-full bg-landing-contraste" />
                                </div>
                            </div>
                            <FilaDeEjemplo
                                principal="Ana Torres"
                                detalle="Recursos Humanos"
                                estado="Activo"
                            />
                            <FilaDeEjemplo
                                principal="Luis Quispe"
                                detalle="Evaluador"
                                estado="Activo"
                            />
                            <FilaDeEjemplo
                                principal="evaluador@ejemplo.pe"
                                detalle="Evaluador"
                                estado="Pendiente"
                            />
                        </VistaDeEjemplo>
                    }
                />

                <Bloque
                    invertido
                    rotulo="Para el ciudadano"
                    titulo="Una cuenta para todas las municipalidades"
                    texto="Registra tu DNI, tu formación y tu experiencia una sola vez. Postula desde el celular, sigue cada etapa y recibe avisos por correo. Tus datos personales están protegidos y puedes pedir su corrección o eliminación."
                    vista={
                        <VistaDeEjemplo resumen="Ejemplo del perfil de un postulante con su DNI enmascarado, el correo verificado, su formación universitaria y su experiencia en el sector público.">
                            <div className="flex items-center gap-3 rounded-lg bg-card px-3 py-2.5 text-ayuda text-foreground">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-landing-contraste font-semibold text-primary-foreground">
                                    MH
                                </span>
                                <span className="min-w-0">
                                    <span className="block font-semibold">
                                        María Huamán
                                    </span>
                                    <span className="text-muted-foreground">
                                        DNI ****5678 · correo verificado
                                    </span>
                                </span>
                            </div>
                            <div className="rounded-lg bg-card px-3 py-2.5 text-ayuda text-foreground">
                                <span className="block font-semibold">
                                    Formación
                                </span>
                                Universitario · Administración
                            </div>
                            <div className="rounded-lg bg-card px-3 py-2.5 text-ayuda text-foreground">
                                <span className="block font-semibold">
                                    Experiencia
                                </span>
                                Asistente administrativo · Sector público
                            </div>
                        </VistaDeEjemplo>
                    }
                />

                <Bloque
                    rotulo="Seguridad y control"
                    titulo="Lo que una auditoría va a preguntar, ya está registrado"
                    texto="Doble factor obligatorio para el personal, bloqueo ante intentos repetidos, sesiones que vencen por inactividad y un registro de solo lectura con quién hizo qué y cuándo. Ninguna municipalidad puede ver datos de otra."
                    vista={
                        <VistaDeEjemplo resumen="Ejemplo del registro de auditoría con tres acciones recientes: una invitación emitida, un doble factor restablecido y un usuario desactivado.">
                            <p className="text-ayuda">Auditoría</p>
                            <FilaDeEjemplo
                                principal="Invitación emitida"
                                detalle="RRHH"
                                estado="hoy 09:12"
                            />
                            <FilaDeEjemplo
                                principal="Doble factor restablecido"
                                detalle="Administración"
                                estado="ayer 16:40"
                            />
                            <FilaDeEjemplo
                                principal="Usuario desactivado"
                                detalle="RRHH"
                                estado="ayer 11:05"
                            />
                        </VistaDeEjemplo>
                    }
                />
            </div>
        </section>
    );
}
