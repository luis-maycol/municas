# Visita a la municipalidad: proceso CAS actual

Notas de la entrevista con el área de Recursos Humanos de una municipalidad, el 20 de noviembre de 2026, para validar el flujo real de una convocatoria CAS (D. Leg. 1057) antes de las specs 004 a 007.

- La entrevistada no se identifica: aquí solo va lo que se dijo sobre el proceso.
- La entidad no entrega bases ni actas a externos, así que este documento no incluye documentos suyos. Para los modelos, recomiendan los de SERVIR.

## 1. Flujo de una convocatoria

1. **Área usuaria**.
2. **Gerencia municipal**. En esta municipalidad no hay jefe de administración, así que el pedido no pasa por esa instancia.
3. **Recursos Humanos**.
4. **Certificación presupuestal**.
5. **Comité de selección**: tres miembros (presidente, secretario y vocal), aprobado por resolución de gerencia municipal. Si las plazas son de un área técnica, se suma un representante de esa área.
6. **Bases**: las aprueba la gerencia municipal.
7. **Publicación en Talento Perú**: entre 10 y 15 días antes del inicio.

Además de Talento Perú, la convocatoria se publica en la web de la entidad y en Facebook, con el cronograma de cada proceso.

## 2. Etapas de evaluación

| Etapa                 | Qué se evalúa                                                                     | Observación                                                                  |
| --------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Evaluación curricular | Cumplimiento de los requisitos mínimos del puesto                                 | La etapa que más trabajo cuesta                                              |
| Entrevista personal   | Experiencia, conocimiento del puesto, cultura general y razonamiento              |                                                                              |
| Resultados finales    | Puntaje final con las bonificaciones por discapacidad y por licenciado de FF. AA. | La entidad debe cumplir una cuota mínima de 5 % de personal con discapacidad |

## 3. Reclamos

- Se presentan el día siguiente a la publicación del resultado, de 8:00 a 12:00.
- El comité los resuelve la misma tarde.

## 4. Volumen

- 5 convocatorias el año anterior y 3 en lo que va de este año.
- 28 plazas CAS en la entidad.
- Una plaza puede volver a convocarse si el jefe inmediato no da su conformidad con la persona seleccionada.

## 5. Documentos y firmas

- Hoy todo el proceso es físico.
- El comité firma las actas a mano y se archivan escaneadas.
- La entidad desconfía de la validez de las firmas en un proceso virtual.

## 6. Decisiones para las specs 004 a 007

- **Actas**: el sistema genera las actas en PDF y se sube el escaneo firmado a mano, con su huella SHA-256 y registro en auditoría. Es la modalidad de transición del art. 47.1 del D. S. 029-2021-PCM; la firma con el certificado digital de la entidad sigue como meta (sección 4.6 del informe y RF-058).
- **Requisitos mínimos**: lista de requisitos por puesto, con cumple o no cumple en la evaluación curricular.
- **Comité**: registro con el número de la resolución de gerencia municipal y un miembro opcional del área técnica.
- **Vistos buenos** previos dentro del flujo (RF-060).
- **Reclamos**: plazo configurable en fecha y hora.
- **Bonificaciones** por discapacidad y FF. AA., y reporte de la cuota de personal con discapacidad.
- **Resultados**: página pública con enlace para compartir.
- **Nueva convocatoria** de una plaza ya convocada.
