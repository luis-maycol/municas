import simboloMuniCAS from '../../images/logo-municas-simbolo.svg';
import { cn } from '@/lib/utils';

type Variante = 'completo' | 'simbolo';

type Tamano = 'menu' | 'cabecera' | 'grande';

/** Alto del símbolo y tamaño del texto para cada uso del logo. */
const TAMANOS: Record<Tamano, { simbolo: string; texto: string }> = {
    menu: { simbolo: 'h-9', texto: 'text-[20px]' },
    cabecera: { simbolo: 'h-10', texto: 'text-[24px]' },
    grande: { simbolo: 'h-16', texto: 'text-[36px]' },
};

/** Versión simplificada del símbolo (círculo + «M») para menos de 40 px. */
const SIMBOLO_COMPACTO = '/favicon.svg';

/**
 * Logotipo de MuniCAS (docs/design.md): el emblema circular es un SVG y el
 * nombre se escribe en HTML con Public Sans 800, «Muni» y «CAS» en los colores
 * de marca.
 *
 * - `completo`: emblema + nombre. El emblema es decorativo (alt vacío) y el
 *   nombre lo lee el lector de pantalla como una sola palabra.
 * - `simbolo`: solo el emblema, con «MuniCAS» como texto alternativo.
 *
 * `compactoAlContraerElMenu`: dentro del menú lateral contraído, el emblema
 * (ilegible a 32 px) cede su lugar al símbolo simplificado de `favicon.svg` y
 * el nombre se oculta solo a la vista, sin perder el nombre accesible.
 */
export default function LogoMuniCAS({
    variante = 'completo',
    tamano = 'cabecera',
    compactoAlContraerElMenu = false,
    className,
}: {
    variante?: Variante;
    tamano?: Tamano;
    compactoAlContraerElMenu?: boolean;
    className?: string;
}) {
    const medidas = TAMANOS[tamano];
    const esCompleto = variante === 'completo';
    const textoAlternativo = esCompleto ? '' : 'MuniCAS';

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-2 leading-none',
                className,
            )}
        >
            <img
                src={simboloMuniCAS}
                alt={textoAlternativo}
                width={690}
                height={690}
                className={cn(
                    'w-auto shrink-0',
                    medidas.simbolo,
                    compactoAlContraerElMenu &&
                        'group-data-[collapsible=icon]:hidden',
                )}
            />

            {compactoAlContraerElMenu && (
                <img
                    src={SIMBOLO_COMPACTO}
                    alt={textoAlternativo}
                    width={64}
                    height={64}
                    className="hidden size-8 shrink-0 group-data-[collapsible=icon]:block"
                />
            )}

            {esCompleto && (
                <span
                    className={cn(
                        'font-sans font-extrabold tracking-[-0.02em] whitespace-nowrap',
                        medidas.texto,
                        compactoAlContraerElMenu &&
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
