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

/**
 * Logotipo de MuniCAS (docs/design.md): el símbolo es un SVG y el nombre se
 * escribe en HTML con Public Sans 800, «Muni» y «CAS» en los colores de marca.
 *
 * - `completo`: símbolo + nombre. El símbolo es decorativo (alt vacío) y el
 *   nombre lo lee el lector de pantalla como una sola palabra.
 * - `simbolo`: solo el símbolo, con «MuniCAS» como texto alternativo.
 *
 * `claseTexto` permite ocultar el nombre solo a la vista (por ejemplo, con el
 * menú lateral contraído) sin perder el nombre accesible.
 */
export default function LogoMuniCAS({
    variante = 'completo',
    tamano = 'cabecera',
    className,
    claseSimbolo,
    claseTexto,
}: {
    variante?: Variante;
    tamano?: Tamano;
    className?: string;
    claseSimbolo?: string;
    claseTexto?: string;
}) {
    const medidas = TAMANOS[tamano];
    const esCompleto = variante === 'completo';

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-2 leading-none',
                className,
            )}
        >
            <img
                src={simboloMuniCAS}
                alt={esCompleto ? '' : 'MuniCAS'}
                width={120}
                height={100}
                className={cn('w-auto shrink-0', medidas.simbolo, claseSimbolo)}
            />

            {esCompleto && (
                <span
                    className={cn(
                        'font-sans font-extrabold tracking-[-0.02em] whitespace-nowrap',
                        medidas.texto,
                        claseTexto,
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
