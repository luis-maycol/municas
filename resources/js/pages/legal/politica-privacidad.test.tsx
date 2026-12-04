import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import PoliticaPrivacidad from '@/pages/legal/politica-privacidad';

vi.mock('@inertiajs/react', () => ({ Head: () => null }));

const texto = renderToStaticMarkup(
    <PoliticaPrivacidad
        version="2026-12"
        conservacion_meses={12}
        correo_contacto="contacto@municas.pe"
    />,
).replace(/\s+/g, ' ');

test('explica qué pasa al eliminar la cuenta (FR-039, FR-040)', () => {
    expect(texto).toContain('se eliminan de la aplicación');
    expect(texto).toContain('se conservan bloqueadas');
    expect(texto).toContain('máximo de 30 días');
});

test('la sección de demos también dice cuándo vencen los respaldos', () => {
    const demos = texto.slice(texto.indexOf('Si pides una demostración'));

    expect(demos).toContain('copias de respaldo cifradas');
    expect(demos).toContain('máximo de 30 días');
});
