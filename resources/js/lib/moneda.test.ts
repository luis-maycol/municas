import { expect, test } from 'vite-plus/test';
import { formatearSoles, formatearSolesCorto } from '@/lib/moneda';

test('formatea céntimos con coma para miles y punto decimal, como el SIAF', () => {
    expect(formatearSoles(290000)).toBe('S/ 2,900.00');
    expect(formatearSoles(168050)).toBe('S/ 1,680.50');
    expect(formatearSoles(5)).toBe('S/ 0.05');
    expect(formatearSoles(119000000)).toBe('S/ 1,190,000.00');
});

test('la variante corta omite «.00» solo cuando los céntimos son cero', () => {
    expect(formatearSolesCorto(290000)).toBe('S/ 2,900');
    expect(formatearSolesCorto(168050)).toBe('S/ 1,680.50');
});
