import { Globe } from 'lucide-react';

export const TEXTO_DOCUMENTO_PUBLICO =
    'Este documento será público en el portal. No incluyas datos personales.';

/**
 * Aviso de los formularios que suben un documento que se publica con un comunicado (sustento
 * de prórroga o de cancelación, adjunto de un comunicado): cualquiera puede descargarlo desde
 * el portal (FR-016), así que no debe llevar datos personales.
 */
export default function AvisoDocumentoPublico() {
    return (
        <p
            role="note"
            className="flex gap-2 rounded-lg border border-warning bg-warning-soft p-3 text-ayuda font-medium text-warning"
        >
            <Globe aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <span>{TEXTO_DOCUMENTO_PUBLICO}</span>
        </p>
    );
}
