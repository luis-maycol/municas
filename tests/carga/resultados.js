/*
 * Prueba de carga de la página pública de resultados (T571, SC-008, R-107): 500 visitantes
 * virtuales sin sesión que, tras una publicación, abren los resultados de una convocatoria
 * (alternando la etapa curricular y la de finales) y, en menor medida, su detalle. Umbrales:
 * p95 < 1 s y 0 % de errores.
 *
 * ADVERTENCIA: no la ejecutes durante el cierre real de una convocatoria ni en horas de uso:
 * compite con los postulantes por el mismo servidor. Solo en la sesión de pruebas de carga,
 * fuera de pico y desde una máquina fuera del servidor (k6 aprobado el 2026-11-14):
 *
 *     k6 run \
 *         -e BASE_URL=https://<DOMINIO> \
 *         -e SLUG=<identificador corto de la municipalidad> \
 *         -e CONVOCATORIA_ID=<id de una convocatoria con resultados publicados> \
 *         -e VUS=<visitantes simultáneos, opcional; por defecto 500> \
 *         -e DURACION=<tiempo con todos los visitantes, opcional; por defecto 1m> \
 *         -e RAMPA=<1 para subir de 0 a VUS en 30 s y bajar en 10 s, opcional> \
 *         tests/carga/resultados.js
 *
 * Sin RAMPA, todos los visitantes entran a la vez y se quedan DURACION. Con RAMPA=1, suben en
 * 30 s, se sostienen DURACION y bajan en 10 s.
 *
 * Datos: una convocatoria de prueba, con postulantes ficticios, con unas 1 000 filas publicadas
 * entre la etapa curricular y la de finales. Si una de las dos no está publicada, la página
 * muestra la última que sí lo está: responde 200, pero se mide una sola etapa.
 *
 * Límite por IP: la página de resultados acepta 60 peticiones por minuto de cada IP. Desde una
 * sola máquina todos los visitantes comparten IP, así que antes de la prueba hay que ampliar
 * MUNICAS_LIMITE_RESULTADOS en el servidor y, al terminar, restaurarlo a 60: sigue la sección
 * «Sesión de pruebas de carga» de docs/operacion.md. Si no, responde 429 y la prueba falla por
 * el límite, no por el rendimiento: el resumen lo muestra en el check «resultados sin límite por
 * IP (429)».
 *
 * Para comprobar el script sin ejecutarlo: `k6 inspect tests/carga/resultados.js`.
 */
import { check, sleep } from 'k6';
import http from 'k6/http';

const BASE_URL = (__ENV.BASE_URL || '').replace(/\/+$/, '');
const SLUG = __ENV.SLUG || '';
const CONVOCATORIA_ID = __ENV.CONVOCATORIA_ID || '';
const VUS = Number(__ENV.VUS || 500);
const DURACION = __ENV.DURACION || '1m';
const RAMPA = __ENV.RAMPA === '1';

if (!Number.isInteger(VUS) || VUS < 1) {
    throw new Error('VUS debe ser un número entero mayor que 0.');
}

export const options = {
    scenarios: {
        publicacion_de_resultados: RAMPA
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
        // SC-008 es de la página de resultados: que el detalle, más liviano, no la disimule.
        'http_req_duration{pagina:resultados}': ['p(95)<1000'],
        http_req_failed: ['rate==0'],
    },
};

const etapas = ['curricular', 'finales'];

export function setup() {
    if (BASE_URL === '' || SLUG === '' || CONVOCATORIA_ID === '') {
        throw new Error(
            'Faltan variables: BASE_URL, SLUG y CONVOCATORIA_ID son obligatorias.',
        );
    }
}

export default function () {
    const detalle = `${BASE_URL}/${encodeURIComponent(SLUG)}/convocatorias/${encodeURIComponent(CONVOCATORIA_ID)}`;

    // Cuatro de cada cinco visitas van a los resultados, que es lo que mide SC-008.
    if (Math.random() < 0.8) {
        // Con __VU, la mitad de los visitantes empieza por cada etapa.
        const etapa = etapas[(__VU + __ITER) % etapas.length];
        const respuesta = http.get(`${detalle}/resultados?etapa=${etapa}`, {
            tags: { pagina: 'resultados', etapa },
        });

        check(respuesta, {
            'resultados 200': (r) => r.status === 200,
            'resultados sin límite por IP (429)': (r) => r.status !== 429,
        });
    } else {
        const respuesta = http.get(detalle, { tags: { pagina: 'detalle' } });

        check(respuesta, { 'detalle 200': (r) => r.status === 200 });
    }

    // Un visitante lee entre 1 y 3 s antes de la siguiente página.
    sleep(1 + Math.random() * 2);
}
