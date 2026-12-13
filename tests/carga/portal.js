/*
 * Prueba de carga del portal público (SC-003, R-79, quickstart P5): 1 000 visitantes virtuales
 * durante el último minuto antes de un cierre, repartidos entre `/convocatorias` con filtros y
 * el detalle de una convocatoria en postulación. Umbrales: p95 < 1 s y 0 % de errores.
 *
 * ADVERTENCIA: no la ejecutes durante el cierre real de una convocatoria: compite con los
 * postulantes por el mismo servidor. Solo en la sesión de pruebas de carga, fuera de pico y
 * desde una máquina fuera del servidor (k6 aprobado el 2026-11-14):
 *
 *     k6 run \
 *         -e BASE_URL=https://<DOMINIO> \
 *         -e SLUG=<identificador corto de la municipalidad> \
 *         -e CONVOCATORIA_ID=<id de una convocatoria en postulación> \
 *         -e PROVINCIA=<código INEI de 4 dígitos, opcional> \
 *         -e CARGO=<texto de un cargo, opcional> \
 *         -e VUS=<visitantes simultáneos, opcional; por defecto 1000> \
 *         -e DURACION=<tiempo con todos los visitantes, opcional; por defecto 1m> \
 *         -e RAMPA=<1 para subir de 0 a VUS en 30 s y bajar en 10 s, opcional> \
 *         tests/carga/portal.js
 *
 * Sin RAMPA, todos los visitantes entran a la vez y se quedan DURACION. Con RAMPA=1, suben en
 * 30 s, se sostienen DURACION y bajan en 10 s.
 *
 * Para comprobar el script sin ejecutarlo: `k6 inspect tests/carga/portal.js`. Para medir con
 * la caché apagada, ver «Caché del portal de convocatorias» en docs/operacion.md.
 */
import { check, sleep } from 'k6';
import http from 'k6/http';

const BASE_URL = (__ENV.BASE_URL || '').replace(/\/+$/, '');
const SLUG = __ENV.SLUG || '';
const CONVOCATORIA_ID = __ENV.CONVOCATORIA_ID || '';
const PROVINCIA = __ENV.PROVINCIA || '';
const CARGO = __ENV.CARGO || '';
const VUS = Number(__ENV.VUS || 1000);
const DURACION = __ENV.DURACION || '1m';
const RAMPA = __ENV.RAMPA === '1';

if (!Number.isInteger(VUS) || VUS < 1) {
    throw new Error('VUS debe ser un número entero mayor que 0.');
}

export const options = {
    scenarios: {
        ultimo_minuto: RAMPA
            ? {
                  executor: 'ramping-vus',
                  startVUs: 0,
                  stages: [
                      { duration: '30s', target: VUS },
                      { duration: DURACION, target: VUS },
                      { duration: '10s', target: 0 },
                  ],
                  gracefulRampDown: '10s',
                  gracefulStop: '10s',
              }
            : {
                  executor: 'constant-vus',
                  vus: VUS,
                  duration: DURACION,
                  gracefulStop: '10s',
              },
    },
    thresholds: {
        http_req_duration: ['p(95)<1000'],
        http_req_failed: ['rate==0'],
    },
};

/**
 * Combinaciones de filtros del catálogo (FR-030); las de provincia y cargo solo si se dieron.
 */
const consultas = [
    '',
    '?estado=en_postulacion',
    ...(PROVINCIA !== ''
        ? [
              `?provincia=${encodeURIComponent(PROVINCIA)}`,
              `?provincia=${encodeURIComponent(PROVINCIA)}&estado=en_postulacion`,
          ]
        : []),
    ...(CARGO !== '' ? [`?cargo=${encodeURIComponent(CARGO)}`] : []),
    ...(SLUG !== '' ? [`?municipalidad=${encodeURIComponent(SLUG)}`] : []),
];

export function setup() {
    if (BASE_URL === '' || SLUG === '' || CONVOCATORIA_ID === '') {
        throw new Error(
            'Faltan variables: BASE_URL, SLUG y CONVOCATORIA_ID son obligatorias.',
        );
    }
}

export default function () {
    if (Math.random() < 0.5) {
        const consulta =
            consultas[Math.floor(Math.random() * consultas.length)];
        const respuesta = http.get(`${BASE_URL}/convocatorias${consulta}`, {
            tags: { pagina: 'catalogo' },
        });

        check(respuesta, { 'catálogo 200': (r) => r.status === 200 });
    } else {
        const respuesta = http.get(
            `${BASE_URL}/${encodeURIComponent(SLUG)}/convocatorias/${encodeURIComponent(CONVOCATORIA_ID)}`,
            { tags: { pagina: 'detalle' } },
        );

        check(respuesta, { 'detalle 200': (r) => r.status === 200 });
    }

    // Un visitante lee entre 1 y 3 s antes de la siguiente página.
    sleep(1 + Math.random() * 2);
}
