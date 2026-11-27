import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';

// Rojo esperado hasta T321: resources/js/lib/subida-directa.ts (R-67).

/**
 * XMLHttpRequest falso: guarda lo que se envía y deja disparar los eventos a mano.
 */
class XhrFalso {
    static ultima: XhrFalso | null = null;

    metodo = '';
    url = '';
    cabeceras: Record<string, string> = {};
    cuerpo: unknown = null;
    status = 0;
    abortada = false;
    upload: { onprogress: ((evento: ProgressEvent) => void) | null } = {
        onprogress: null,
    };
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    onabort: (() => void) | null = null;

    constructor() {
        XhrFalso.ultima = this;
    }

    open(metodo: string, url: string) {
        this.metodo = metodo;
        this.url = url;
    }

    setRequestHeader(nombre: string, valor: string) {
        this.cabeceras[nombre] = valor;
    }

    send(cuerpo: unknown) {
        this.cuerpo = cuerpo;
    }

    abort() {
        this.abortada = true;
        this.onabort?.();
    }

    avanzar(cargado: number, total: number) {
        this.upload.onprogress?.({
            lengthComputable: true,
            loaded: cargado,
            total,
        } as ProgressEvent);
    }

    responder(status: number) {
        this.status = status;
        this.onload?.();
    }
}

function xhr(): XhrFalso {
    if (XhrFalso.ultima === null) {
        throw new Error('No se creó ninguna petición.');
    }

    return XhrFalso.ultima;
}

const destino = {
    url: 'https://almacen.example/tenants/1/convocatorias/2/abc.pdf?firma=1',
    headers: { 'Content-Type': 'application/pdf' },
};

beforeEach(() => {
    XhrFalso.ultima = null;
    vi.stubGlobal('XMLHttpRequest', XhrFalso);
});

afterEach(() => {
    vi.unstubAllGlobals();
});

test('hace un PUT a la URL recibida con las cabeceras del servidor y el archivo', async () => {
    const archivo = new Blob(['%PDF-1.7'], { type: 'application/pdf' });
    const subida = subirDirecto(archivo, destino);

    expect(xhr().metodo).toBe('PUT');
    expect(xhr().url).toBe(destino.url);
    expect(xhr().cabeceras).toEqual({ 'Content-Type': 'application/pdf' });
    expect(xhr().cuerpo).toBe(archivo);

    xhr().responder(200);

    await expect(subida.promesa).resolves.toBeUndefined();
});

test('informa el avance en porcentaje entero', async () => {
    const avances: number[] = [];
    const subida = subirDirecto(new Blob(['x']), destino, {
        alAvanzar: (porcentaje) => avances.push(porcentaje),
    });

    xhr().avanzar(0, 400);
    xhr().avanzar(101, 400);
    xhr().avanzar(400, 400);
    xhr().responder(200);
    await subida.promesa;

    expect(avances).toEqual([0, 25, 100]);
});

test('un error de red se puede reintentar a mano', async () => {
    const subida = subirDirecto(new Blob(['x']), destino);

    xhr().onerror?.();

    const error = await subida.promesa.catch((motivo: unknown) => motivo);

    expect(error).toBeInstanceOf(ErrorDeSubida);
    expect((error as ErrorDeSubida).motivo).toBe('red');
    expect((error as ErrorDeSubida).reintentable).toBe(true);
    expect((error as ErrorDeSubida).message).toContain('conexión');
});

test('una respuesta que no es 2xx (URL vencida) también se puede reintentar', async () => {
    const subida = subirDirecto(new Blob(['x']), destino);

    xhr().responder(403);

    const error = (await subida.promesa.catch(
        (motivo: unknown) => motivo,
    )) as ErrorDeSubida;

    expect(error.motivo).toBe('rechazada');
    expect(error.reintentable).toBe(true);
});

test('cancelar aborta la petición y no se reintenta', async () => {
    const subida = subirDirecto(new Blob(['x']), destino);

    subida.cancelar();

    const error = (await subida.promesa.catch(
        (motivo: unknown) => motivo,
    )) as ErrorDeSubida;

    expect(xhr().abortada).toBe(true);
    expect(error.motivo).toBe('cancelada');
    expect(error.reintentable).toBe(false);
});
