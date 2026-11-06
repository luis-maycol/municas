import emblemaMuniCAS from '../../images/logo-municas-simbolo.svg';
import { cn } from '@/lib/utils';

type Variante = 'completo' | 'simbolo' | 'sobre-oscuro';

type Tamano = 'menu' | 'cabecera' | 'grande';

/**
 * Lado del símbolo en píxeles, su clase de Tailwind y el tamaño del nombre
 * para cada uso del logo. Menú lateral: 36 px; registro, páginas públicas y
 * área del postulante: 40 px; login y portada: 64 px.
 */
const TAMANOS: Record<
    Tamano,
    { lado: number; simbolo: string; texto: string }
> = {
    menu: { lado: 36, simbolo: 'size-9', texto: 'text-[20px]' },
    cabecera: { lado: 40, simbolo: 'size-10', texto: 'text-[24px]' },
    grande: { lado: 64, simbolo: 'size-16', texto: 'text-[36px]' },
};

/** Desde este lado (en px) el emblema completo se lee; por debajo, no. */
export const LADO_MINIMO_DEL_EMBLEMA = 48;

/** Versión simplificada del símbolo (círculo + «M») para menos de 48 px. */
const SIMBOLO_SIMPLIFICADO = { src: '/favicon.svg', lado: 64 };

const EMBLEMA = { src: emblemaMuniCAS, lado: 690 };

/**
 * Logotipo de MuniCAS (docs/design.md). Regla única: si el símbolo mide menos
 * de 48 px se dibuja `favicon.svg` (versión simplificada); desde 48 px, el
 * emblema circular completo. El nombre se escribe en HTML con Public Sans
 * 800, «Muni» y «CAS» en los colores de marca.
 *
 * - `completo`: símbolo + nombre. El símbolo es decorativo (alt vacío) y el
 *   nombre lo lee el lector de pantalla como una sola palabra.
 * - `simbolo`: solo el símbolo, con «MuniCAS» como texto alternativo.
 * - `sobre-oscuro`: para el panel de marca verde del inicio de sesión. Centrado, sin recuadro:
 *   emblema de 88 px en un círculo blanco de 104 px con doble aro dorado y el nombre de 40 px
 *   debajo, «Muni» en blanco y «CAS» en dorado claro; en celular, 64 px en 76 px y 30 px.
 *   Ignora `tamano`: siempre usa el emblema completo (≥ 48 px).
 *
 * `contraibleEnElMenu`: con el menú lateral contraído el símbolo baja a
 * 32 px y el nombre se oculta solo a la vista, sin perder el nombre accesible.
 */
export default function LogoMuniCAS({
    variante = 'completo',
    tamano = 'cabecera',
    contraibleEnElMenu = false,
    className,
}: {
    variante?: Variante;
    tamano?: Tamano;
    contraibleEnElMenu?: boolean;
    className?: string;
}) {
    if (variante === 'sobre-oscuro') {
        return <LogoSobreOscuro className={className} />;
    }

    const medidas = TAMANOS[tamano];
    const esCompleto = variante === 'completo';
    const simbolo =
        medidas.lado < LADO_MINIMO_DEL_EMBLEMA ? SIMBOLO_SIMPLIFICADO : EMBLEMA;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-2 leading-none',
                className,
            )}
        >
            <img
                src={simbolo.src}
                alt={esCompleto ? '' : 'MuniCAS'}
                width={simbolo.lado}
                height={simbolo.lado}
                className={cn(
                    'shrink-0',
                    medidas.simbolo,
                    contraibleEnElMenu &&
                        'group-data-[collapsible=icon]:size-8',
                )}
            />

            {esCompleto && (
                <span
                    className={cn(
                        'font-sans font-extrabold tracking-[-0.02em] whitespace-nowrap',
                        medidas.texto,
                        contraibleEnElMenu &&
                            'group-data-[collapsible=icon]:sr-only',
                    )}
                >
                    <span className="sr-only">MuniCAS</span>
                    <span aria-hidden="true">
                        <span className="text-logo-muni">Muni</span>
                        <span className="text-logo-cas">CAS</span>
                    </span>
                </span>
            )}
        </span>
    );
}

function LogoSobreOscuro({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex flex-col items-center gap-3 leading-none lg:gap-4',
                className,
            )}
        >
            <span className="grid size-[76px] shrink-0 place-items-center rounded-full bg-card shadow-aro-dorado lg:size-[104px]">
                <img
                    src={EMBLEMA.src}
                    alt=""
                    width={EMBLEMA.lado}
                    height={EMBLEMA.lado}
                    className="size-16 lg:size-[88px]"
                />
            </span>
            <span className="font-sans text-[30px] font-extrabold tracking-[-0.025em] whitespace-nowrap lg:text-[40px]">
                <span className="sr-only">MuniCAS</span>
                <span aria-hidden="true">
                    <span className="text-primary-foreground">Muni</span>
                    <span className="text-logo-dorado-claro">CAS</span>
                </span>
            </span>
        </span>
    );
}
