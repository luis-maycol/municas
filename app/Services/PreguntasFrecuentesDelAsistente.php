<?php

namespace App\Services;

/**
 * Texto fijo y versionado que el asistente virtual recibe junto al contexto público (FR-016,
 * FR-017, R-122): las preguntas frecuentes de la plataforma y las bonificaciones de ley. Tutea,
 * como el portal (FR-035 de la 004), porque el asistente lo repite tal cual al ciudadano.
 *
 * @phpstan-type PreguntaFrecuente array{pregunta: string, respuesta: string}
 * @phpstan-type BonificacionDeLey array{nombre: string, porcentaje: int, norma: string}
 */
class PreguntasFrecuentesDelAsistente
{
    /**
     * @var list<PreguntaFrecuente>
     */
    public const array PREGUNTAS = [
        [
            'pregunta' => '¿Cómo creo mi cuenta?',
            'respuesta' => 'Entra a «Crear cuenta» en MuniCAS y registra tu DNI, tus nombres, tu fecha de nacimiento, tu correo, tu celular y una contraseña. Luego confirma tu correo con el enlace que te llega. Con una sola cuenta postulas a convocatorias de cualquier municipalidad.',
        ],
        [
            'pregunta' => '¿Cómo postulo a una convocatoria?',
            'respuesta' => 'Inicia sesión, abre la convocatoria en el portal y pulsa «Postular». El asistente de postulación te guía por seis pasos: Puesto, Datos, Declaraciones, Expediente, Revisión y Confirmación. Al confirmar recibes tu constancia.',
        ],
        [
            'pregunta' => '¿Cómo subo mi expediente?',
            'respuesta' => 'En el paso «Expediente» subes tus sustentos en PDF desde tu celular o computadora. El expediente completo puede pesar hasta 50 MB.',
        ],
        [
            'pregunta' => '¿Hasta qué hora puedo postular el último día?',
            'respuesta' => 'La postulación cierra en la fecha y hora que indica el cronograma de cada convocatoria, en hora de Lima. Vale la hora del servidor de MuniCAS, no la de tu celular, así que no esperes al último minuto.',
        ],
        [
            'pregunta' => '¿Puedo postular a más de un puesto de la misma convocatoria?',
            'respuesta' => 'No. En cada convocatoria postulas a un solo puesto.',
        ],
        [
            'pregunta' => '¿Qué es la constancia de postulación?',
            'respuesta' => 'Es el documento que MuniCAS emite al confirmar tu postulación. Lleva un código y un código QR para verificar que tu postulación se registró dentro del plazo.',
        ],
        [
            'pregunta' => '¿Dónde veo mis resultados?',
            'respuesta' => 'Inicia sesión y entra a «Mis postulaciones». Ahí ves los resultados publicados de cada convocatoria a la que postulaste.',
        ],
        [
            'pregunta' => '¿Cómo y cuándo presento un reclamo?',
            'respuesta' => 'Solo dentro del plazo de reclamos que indica cada publicación de resultados. Inicia sesión, entra a «Mis postulaciones», abre tus resultados y escribe tu reclamo, de hasta 3 000 caracteres. La municipalidad te responde en MuniCAS.',
        ],
        [
            'pregunta' => '¿A quién contacto si tengo una duda sobre una convocatoria?',
            'respuesta' => 'A la oficina de Recursos Humanos de la municipalidad que publica la convocatoria. La información oficial está en el detalle de cada convocatoria y en sus bases.',
        ],
    ];

    /**
     * @var list<BonificacionDeLey>
     */
    public const array BONIFICACIONES_DE_LEY = [
        ['nombre' => 'Persona con discapacidad', 'porcentaje' => 15, 'norma' => 'Ley 29973'],
        ['nombre' => 'Licenciado de las Fuerzas Armadas', 'porcentaje' => 10, 'norma' => 'Ley 29248'],
    ];
}
