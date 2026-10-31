import { expect, test } from 'vite-plus/test';
import { valorLegible } from '@/lib/auditoria';

test('los booleanos se leen como Sí y No', () => {
    expect(valorLegible(true)).toBe('Sí');
    expect(valorLegible(false)).toBe('No');
});

test('los demás valores se muestran como antes', () => {
    expect(valorLegible(null)).toBe('—');
    expect(valorLegible(undefined)).toBe('—');
    expect(valorLegible('S/ 1,200.00')).toBe('S/ 1,200.00');
    expect(valorLegible(15)).toBe('15');
    expect(valorLegible(['a'])).toBe('["a"]');
});
