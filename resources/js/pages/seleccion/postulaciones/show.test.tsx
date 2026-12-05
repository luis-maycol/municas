import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import ExpedienteDeSeleccion from '@/pages/seleccion/postulaciones/show';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { municipalidadSlug: 'huamanga' } }),
}));

const SUSTENTO = {
    nombre: 'titulo.pdf',
    tamano: 2048,
    estado: 'verificado' as const,
    estado_etiqueta: 'Verificado',
    paginas: 1,
    motivo: null,
    disponible: true,
};

const html = renderToStaticMarkup(
    <ExpedienteDeSeleccion
        convocatoria={{ id: 9, codigo: 'CAS 006-2026' }}
        postulacion={{ id: 41, codigo: 'ABCDE-12345' }}
        expediente={{
            numero: 2,
            enviada_en: '2026-12-15T04:59:58.000000Z',
            huella: 'a'.repeat(64),
            sello: 'sello-1',
            constancia_lista: true,
            puesto: 'Chofer',
            identidad: {
                dni: '04567891',
                nombres: 'Ana Quispe',
                fecha_nacimiento: '1995-03-02',
            },
            requisitos: [
                {
                    id: 1,
                    grupo_etiqueta: 'Formación',
                    texto: 'Licencia A-I',
                    declaracion: 'Cuento con la licencia.',
                    formaciones: [],
                    experiencias: [],
                    sustentos: [{ ...SUSTENTO, id: 5 }],
                },
            ],
            bonificaciones: [
                {
                    tipo: 'ffaa',
                    etiqueta: 'Licenciado de las Fuerzas Armadas',
                    sustentos: [{ ...SUSTENTO, id: 6, nombre: 'libreta.pdf' }],
                },
            ],
            aceptaciones: [
                {
                    titulo: 'Declaración de no tener impedimentos',
                    aceptada_en: '2026-12-15T04:59:58.000000Z',
                    version: '1.0',
                    sha256: 'b'.repeat(64),
                },
                {
                    titulo: 'Anexo 1',
                    aceptada_en: '2026-12-15T04:59:58.000000Z',
                    version: null,
                    sha256: 'c'.repeat(64),
                },
            ],
        }}
    />,
);

test('muestra la identidad, el requisito y las bonificaciones sin ningún formulario', () => {
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('04567891');
    expect(html).toContain('Cuento con la licencia.');
    expect(html).toContain('Licenciado de las Fuerzas Armadas');
    expect(html).not.toContain('<form');
    expect(html).not.toContain('<input');
});

test('cada sustento se abre en otra pestaña por la ruta de selección', () => {
    const base =
        '/huamanga/seleccion/convocatorias/9/postulaciones/41/sustentos';

    expect(html).toContain(`href="${base}/5"`);
    expect(html).toContain(`href="${base}/6"`);
    expect(html).toContain('target="_blank"');
    expect(html).toContain('titulo.pdf (se abre en otra pestaña)');
});

test('las aceptaciones llevan su versión y su huella', () => {
    expect(html).toContain('Versión 1.0');
    expect(html).toContain('Formato de la convocatoria');
    expect(html).toContain('b'.repeat(64));
    expect(html).toContain('c'.repeat(64));
});

test('con los datos suprimidos lo avisa y no muestra fecha de nacimiento (FR-040)', () => {
    const suprimido = renderToStaticMarkup(
        <ExpedienteDeSeleccion
            convocatoria={{ id: 9, codigo: 'CAS 006-2026' }}
            postulacion={{ id: 41, codigo: 'ABCDE-12345' }}
            expediente={{
                numero: 1,
                enviada_en: '2026-12-15T04:59:58.000000Z',
                huella: 'a'.repeat(64),
                sello: 'sello-1',
                constancia_lista: false,
                puesto: 'Chofer',
                datos_suprimidos: true,
                identidad: {
                    dni: '',
                    nombres: 'Datos eliminados',
                    fecha_nacimiento: '',
                },
                requisitos: [],
                bonificaciones: [],
                aceptaciones: [],
            }}
        />,
    );

    expect(suprimido).toContain('Datos eliminados');
    expect(suprimido).toContain('se cumplió el plazo de conservación');
    expect(suprimido).not.toContain('Fecha de nacimiento');
});
