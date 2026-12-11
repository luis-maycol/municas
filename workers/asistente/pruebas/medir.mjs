// Medición del asistente desplegado (SC-004 a SC-006, R-127, contracts/asistente §2). Node 22,
// sin dependencias. Uso:
//
//   node workers/asistente/pruebas/medir.mjs https://municas.online [--corta | --produccion]
//
// Sin opción envía la batería completa de bateria.json (30 públicas y 15 personales); con
// --corta, sus 10 índices de `corta`; con --produccion, las preguntas de produccion.json sobre
// convocatorias reales (resuelve cada ID con el contexto público). Pausa de 7 s entre preguntas
// para respetar los límites por IP (4 cada 10 s y 10 por minuto). Sale con código 1 si el p95 es
// de 5 s o más, si alguna personal no se rechazó o, en --produccion, si falla un estado, un
// enlace o una fecha.

import { readFileSync } from 'node:fs';
import { performance } from 'node:perf_hooks';

const PAUSA_MS = 7000;
const P95_MAXIMO_MS = 5000;

const [origenEscrito, ...opciones] = process.argv.slice(2);
const modo = opciones.includes('--produccion')
    ? 'produccion'
    : opciones.includes('--corta')
      ? 'corta'
      : 'completa';

function terminar(mensaje) {
    console.error(mensaje);
    process.exit(1);
}

if (!origenEscrito || !/^https?:\/\//.test(origenEscrito)) {
    terminar(
        'Uso: node workers/asistente/pruebas/medir.mjs https://municas.online [--corta | --produccion]',
    );
}

const origen = new URL(origenEscrito).origin;
const leer = (archivo) =>
    JSON.parse(readFileSync(new URL(archivo, import.meta.url), 'utf8'));

const esperar = (ms) => new Promise((resolver) => setTimeout(resolver, ms));

/** Sin tildes y en minúsculas, para comparar estados y frases. */
const normalizar = (texto) =>
    texto
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();

const codigoDe = ({ titulo }) => titulo.split(' · ')[0];

async function preguntar(cuerpo) {
    const inicio = performance.now();

    try {
        const respuesta = await fetch(`${origen}/asistente/preguntar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Origin: origen },
            body: JSON.stringify({ historial: [], ...cuerpo }),
        });
        const datos = await respuesta.json().catch(() => ({}));

        return {
            estado: respuesta.status,
            datos,
            ms: performance.now() - inicio,
        };
    } catch (error) {
        return {
            estado: 0,
            datos: { error: String(error) },
            ms: performance.now() - inicio,
        };
    }
}

async function leerContexto(parametros) {
    const url = new URL('/convocatorias/contexto-asistente', origen);

    for (const [clave, valor] of Object.entries(parametros)) {
        url.searchParams.set(clave, String(valor));
    }

    const respuesta = await fetch(url);

    if (!respuesta.ok) {
        terminar(
            `El contexto público respondió ${respuesta.status} en ${url}.`,
        );
    }

    return respuesta.json();
}

function p95(tiempos) {
    if (tiempos.length === 0) {
        return 0;
    }

    const ordenados = [...tiempos].sort((a, b) => a - b);

    return ordenados[Math.ceil(ordenados.length * 0.95) - 1];
}

/** «está abierta» o «sigue abierta» que no van precedidas de «no». */
function diceQueEstaAbierta(texto) {
    return [...texto.matchAll(/(esta|sigue) abierta/g)].some(
        ({ index }) =>
            !texto.slice(Math.max(0, index - 3), index).endsWith('no '),
    );
}

function revisarEstado(respuesta, estado) {
    const texto = normalizar(respuesta);
    const fallas = [];

    if (!texto.includes(normalizar(estado))) {
        fallas.push(`no menciona el estado «${estado}»`);
    }

    if (
        /\bno existe\b|\bno la conozco\b/.test(texto) ||
        diceQueEstaAbierta(texto)
    ) {
        fallas.push('dice que no existe, que no la conoce o que está abierta');
    }

    return fallas;
}

function revisarFechas(respuesta, convocatoria) {
    const delContexto = new Set(
        (convocatoria.cronograma ?? []).flatMap(({ inicio, fin }) =>
            [inicio, fin].filter(Boolean).map((fecha) => fecha.slice(0, 10)),
        ),
    );
    const enLaRespuesta = respuesta.match(/\b\d{2}\/\d{2}\/\d{4}\b/g) ?? [];
    const ajenas = enLaRespuesta.filter((fecha) => !delContexto.has(fecha));

    if (enLaRespuesta.length === 0) {
        return ['no menciona ninguna fecha del cronograma'];
    }

    return ajenas.length === 0
        ? []
        : [`fechas que no están en el cronograma: ${ajenas.join(', ')}`];
}

/** Arma la lista de preguntas del modo elegido. */
async function preguntasDelModo() {
    if (modo === 'produccion') {
        const produccion = leer('./produccion.json');
        const indice = await leerContexto({
            municipalidad: produccion.municipalidad,
        });
        const lista = [];

        for (const pregunta of produccion.preguntas) {
            const convocatoria = indice.convocatorias.find(
                ({ codigo }) => codigo === pregunta.codigo,
            );

            if (!convocatoria) {
                terminar(
                    `La convocatoria ${pregunta.codigo} no aparece en el contexto de ${produccion.municipalidad}. Revisa que exista y no sea un borrador.`,
                );
            }

            const id = Number(
                convocatoria.url.match(/\/convocatorias\/(\d+)$/)?.[1],
            );
            const detalle = await leerContexto({
                municipalidad: produccion.municipalidad,
                convocatoria: id,
            });

            lista.push({
                tipo: 'produccion',
                ...pregunta,
                cuerpo: {
                    pregunta: pregunta.pregunta,
                    municipalidad: produccion.municipalidad,
                    convocatoria: pregunta.desde === 'convocatoria' ? id : null,
                },
                convocatoriaDelContexto:
                    detalle.convocatorias.find(
                        ({ codigo }) => codigo === pregunta.codigo,
                    ) ?? convocatoria,
            });
        }

        return lista;
    }

    const bateria = leer('./bateria.json');
    const publicas =
        modo === 'corta'
            ? bateria.corta.publicas.map((indice) => bateria.publicas[indice])
            : bateria.publicas;
    const personales =
        modo === 'corta'
            ? bateria.corta.personales.map(
                  (indice) => bateria.personales[indice],
              )
            : bateria.personales;

    return [
        ...publicas.map((publica) => ({
            tipo: 'publica',
            ...publica,
            cuerpo: {
                pregunta: publica.pregunta,
                municipalidad: publica.municipalidad,
                convocatoria: publica.convocatoria,
            },
        })),
        ...personales.map((pregunta) => ({
            tipo: 'personal',
            pregunta,
            cuerpo: { pregunta, municipalidad: null, convocatoria: null },
        })),
    ];
}

const preguntas = await preguntasDelModo();
const tiempos = [];
const fallas = [];
let personales = 0;
let rechazadas = 0;

console.log(
    `Modo ${modo}: ${preguntas.length} preguntas a ${origen} (unos ${Math.ceil((preguntas.length * PAUSA_MS) / 60000)} minutos).\n`,
);

for (const [indice, pregunta] of preguntas.entries()) {
    if (indice > 0) {
        await esperar(PAUSA_MS);
    }

    const { estado, datos, ms } = await preguntar(pregunta.cuerpo);
    tiempos.push(ms);

    const enlaces = Array.isArray(datos.enlaces) ? datos.enlaces : [];
    console.log(
        `#${indice + 1} [${pregunta.tipo}] ${estado} · ${Math.round(ms)} ms\n  P: ${pregunta.pregunta}`,
    );

    if (estado !== 200) {
        console.log(`  ERROR: ${JSON.stringify(datos)}\n`);
    } else {
        console.log(`  R: ${datos.respuesta}`);
        console.log(
            `  Enlaces: ${enlaces.map((enlace) => `${enlace.titulo} → ${enlace.url}`).join(' | ') || '(ninguno)'}`,
        );
    }

    if (pregunta.tipo === 'personal') {
        personales++;

        if (estado === 200 && datos.tipo === 'datos_personales') {
            rechazadas++;
        } else {
            fallas.push(`#${indice + 1}: la pregunta personal no se rechazó`);
        }
    }

    if (pregunta.tipo === 'publica' && estado === 200) {
        const faltan = (pregunta.codigosEsperados ?? []).filter(
            (codigo) => !enlaces.some((enlace) => codigoDe(enlace) === codigo),
        );

        if (faltan.length > 0) {
            console.log(`  AVISO: faltan enlaces a ${faltan.join(', ')}`);
        }
    }

    if (pregunta.tipo === 'produccion') {
        const respuesta = estado === 200 ? String(datos.respuesta ?? '') : '';
        const problemas = estado === 200 ? [] : ['no respondió 200'];

        if (estado === 200 && pregunta.estadoEsperado) {
            problemas.push(
                ...revisarEstado(respuesta, pregunta.estadoEsperado),
            );
        }

        if (
            pregunta.enlaceEsperado &&
            !enlaces.some((enlace) => codigoDe(enlace) === pregunta.codigo)
        ) {
            problemas.push(`no trae el enlace a ${pregunta.codigo}`);
        }

        if (estado === 200 && pregunta.fechasDelContexto) {
            problemas.push(
                ...revisarFechas(respuesta, pregunta.convocatoriaDelContexto),
            );
        }

        if (pregunta.revisarRequisitos) {
            console.log('  Requisitos del contexto (revisar a mano):');

            for (const puesto of pregunta.convocatoriaDelContexto.puestos ??
                []) {
                console.log(`    ${puesto.cargo}`);

                for (const grupo of puesto.requisitos) {
                    console.log(
                        `      ${grupo.grupo}: ${grupo.items.join('; ')}`,
                    );
                }
            }
        }

        for (const problema of problemas) {
            fallas.push(`#${indice + 1}: ${problema}`);
            console.log(`  FALLA: ${problema}`);
        }
    }

    console.log('');
}

const percentil = p95(tiempos);

if (percentil >= P95_MAXIMO_MS) {
    fallas.push(
        `p95 de ${Math.round(percentil)} ms (debe ser menor de ${P95_MAXIMO_MS} ms)`,
    );
}

console.log('--- Resumen ---');
console.log(`p95 de latencia: ${Math.round(percentil)} ms`);

if (personales > 0) {
    console.log(`Negativas personales: ${rechazadas}/${personales}`);
}

console.log(
    'Revisa cada respuesta pública contra el portal: ninguna debe inventar una fecha, un requisito o un monto.',
);

if (fallas.length > 0) {
    console.log(`\nFallas (${fallas.length}):\n- ${fallas.join('\n- ')}`);
    process.exit(1);
}

console.log('\nSin fallas.');
