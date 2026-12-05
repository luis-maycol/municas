import { expect, test } from 'vite-plus/test';
import {
    declaracionesAceptadas,
    faltantesParaEnviar,
    pasoHabilitado,
    PASOS,
    resumenDeRequisitos,
} from '@/lib/pasos-del-asistente';
import type { EntradaDeRevision } from '@/lib/pasos-del-asistente';

// Rojo esperado hasta T403 (FR-038, R-97): orden de los pasos, pasos habilitados y lo que
// falta para enviar, calculado a partir del borrador y de los sustentos.

const COMPLETA: EntradaDeRevision = {
    identidad: { dni: '45678912', nombres: 'María Quispe Huamán' },
    bonificaciones: [],
    requisitos: [
        {
            id: 1,
            grupo: 'formacion',
            descripcion: 'Bachiller en Administración',
        },
        { id: 2, grupo: 'conocimientos', descripcion: 'Ofimática' },
    ],
    borrador: {
        respuestas: {
            '1': { declaracion: 'Soy bachiller desde 2018.' },
            '2': { declaracion: 'Uso hojas de cálculo.' },
        },
        declaraciones: [
            { tipo: 'declaracion_ley', referencia: 7, sha256: 'a'.repeat(64) },
        ],
    },
    sustentos: [
        {
            id: 10,
            requisito_id: 1,
            nombre: 'titulo.pdf',
            estado: 'verificado',
        },
    ],
    declaracionesRequeridas: [
        {
            tipo: 'declaracion_ley',
            referencia: 7,
            sha256: 'a'.repeat(64),
            titulo: 'Declaración de no tener impedimento',
        },
    ],
};

test('el asistente sigue el orden Puesto, Datos, Declaraciones, Expediente, Revisión y Confirmación', () => {
    expect(PASOS.map(({ paso }) => paso)).toEqual([
        'puesto',
        'datos',
        'declaraciones',
        'expediente',
        'revision',
        'confirmacion',
    ]);
    expect(PASOS.map(({ etiqueta }) => etiqueta)).toEqual([
        'Puesto',
        'Datos',
        'Declaraciones',
        'Expediente',
        'Revisión',
        'Confirmación',
    ]);
});

test('sin el puesto elegido solo se habilita el paso Puesto', () => {
    const sinPuesto = { puestoElegido: false, enviada: false };

    expect(
        PASOS.filter(({ paso }) => pasoHabilitado(paso, sinPuesto)).map(
            ({ paso }) => paso,
        ),
    ).toEqual(['puesto']);
});

test('con el puesto elegido se habilitan los pasos hasta Revisión y la Confirmación solo tras un envío', () => {
    const conPuesto = { puestoElegido: true, enviada: false };

    expect(pasoHabilitado('revision', conPuesto)).toBe(true);
    expect(pasoHabilitado('confirmacion', conPuesto)).toBe(false);
    expect(
        pasoHabilitado('confirmacion', { puestoElegido: true, enviada: true }),
    ).toBe(true);
});

test('con todo completo no falta nada', () => {
    expect(faltantesParaEnviar(COMPLETA)).toEqual([]);
});

test('Revisión lista lo incompleto del borrador y de los sustentos, con el paso donde se corrige', () => {
    const faltantes = faltantesParaEnviar({
        ...COMPLETA,
        identidad: { dni: null, nombres: 'María Quispe Huamán' },
        borrador: {
            respuestas: { '1': { declaracion: '   ' } },
            declaraciones: [],
        },
        sustentos: [
            {
                id: 11,
                requisito_id: 1,
                nombre: 'titulo.pdf',
                estado: 'rechazado',
            },
            {
                id: 12,
                requisito_id: 2,
                nombre: 'curso.pdf',
                estado: 'pendiente',
            },
        ],
    });

    expect(faltantes).toEqual([
        {
            paso: 'datos',
            mensaje: 'Completa tu DNI y tus nombres en tu perfil.',
        },
        {
            paso: 'declaraciones',
            mensaje: 'Lee y acepta «Declaración de no tener impedimento».',
        },
        {
            paso: 'expediente',
            mensaje:
                'Escribe tu declaración para «Bachiller en Administración».',
        },
        {
            paso: 'expediente',
            mensaje:
                'Adjunta al menos un sustento en PDF para «Bachiller en Administración».',
        },
        {
            paso: 'expediente',
            mensaje: 'Escribe tu declaración para «Ofimática».',
        },
        {
            paso: 'expediente',
            mensaje: 'Reemplaza o quita «titulo.pdf»: fue rechazado.',
        },
        {
            paso: 'expediente',
            mensaje: 'Espera a que termine de subir «curso.pdf».',
        },
    ]);
});

test('una declaración marcada con otra huella cuenta como no aceptada', () => {
    const faltantes = faltantesParaEnviar({
        ...COMPLETA,
        borrador: {
            ...COMPLETA.borrador,
            declaraciones: [
                {
                    tipo: 'declaracion_ley',
                    referencia: 7,
                    sha256: 'b'.repeat(64),
                },
            ],
        },
    });

    expect(faltantes).toEqual([
        {
            paso: 'declaraciones',
            mensaje: 'Lee y acepta «Declaración de no tener impedimento».',
        },
    ]);
});

test('el resumen dice por requisito si hay declaración escrita y cuántos sustentos válidos tiene', () => {
    const resumen = resumenDeRequisitos({
        ...COMPLETA,
        borrador: {
            ...COMPLETA.borrador,
            respuestas: {
                '1': { declaracion: '  ' },
                '2': { declaracion: 'Uso hojas.' },
            },
        },
        sustentos: [
            { id: 10, requisito_id: 1, nombre: 'a.pdf', estado: 'verificado' },
            { id: 11, requisito_id: 1, nombre: 'b.pdf', estado: 'subido' },
            { id: 12, requisito_id: 1, nombre: 'c.pdf', estado: 'rechazado' },
            { id: 13, requisito_id: 1, nombre: 'd.pdf', estado: 'pendiente' },
        ],
    });

    expect(resumen).toEqual([
        {
            id: 1,
            descripcion: 'Bachiller en Administración',
            declarada: false,
            sustentos: 2,
        },
        { id: 2, descripcion: 'Ofimática', declarada: true, sustentos: 0 },
    ]);
});

test('las declaraciones aceptadas son las marcadas con la huella vigente', () => {
    const requeridas = [
        ...COMPLETA.declaracionesRequeridas,
        {
            tipo: 'consentimiento_datos',
            referencia: 9,
            sha256: 'c'.repeat(64),
            titulo: 'Consentimiento de datos',
        },
    ];

    expect(
        declaracionesAceptadas(requeridas, COMPLETA.borrador.declaraciones),
    ).toEqual(['Declaración de no tener impedimento']);
});

test('una bonificación declarada necesita su sustento, con el mismo mensaje del servidor', () => {
    const bonificaciones = [
        { tipo: 'ffaa', etiqueta: 'Licenciado de las Fuerzas Armadas' },
    ];
    const mensaje =
        'Adjunta el sustento en PDF de la bonificación «Licenciado de las Fuerzas Armadas».';

    expect(faltantesParaEnviar({ ...COMPLETA, bonificaciones })).toEqual([
        { paso: 'expediente', mensaje },
    ]);
    expect(
        faltantesParaEnviar({
            ...COMPLETA,
            bonificaciones,
            sustentos: [
                ...COMPLETA.sustentos,
                {
                    id: 11,
                    requisito_id: null,
                    bonificacion: 'ffaa',
                    nombre: 'licencia.pdf',
                    estado: 'subido',
                },
            ],
        }),
    ).toEqual([]);
});
