import { expect, test } from 'vite-plus/test';
import { HuellaNoDisponible, huellaDeArchivo } from '@/lib/huella-de-archivo';

// Rojo esperado hasta T413 (R-86): el navegador calcula el SHA-256 del sustento antes de
// subirlo y lo declara al iniciar la subida.

test('calcula el SHA-256 hexadecimal de un contenido conocido', async () => {
    const archivo = new Blob(['abc'], { type: 'application/pdf' });

    await expect(huellaDeArchivo(archivo)).resolves.toBe(
        'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
    );
});

test('sin crypto.subtle explica que el navegador no puede calcular la huella', async () => {
    const archivo = new Blob(['abc']);

    await expect(huellaDeArchivo(archivo, null)).rejects.toBeInstanceOf(
        HuellaNoDisponible,
    );
    await expect(huellaDeArchivo(archivo, null)).rejects.toThrow(
        'Tu navegador no puede calcular la huella del archivo. Usa un navegador actualizado y entra por https.',
    );
});
