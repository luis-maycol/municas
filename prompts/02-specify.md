# Prompts para /speckit-specify (uno por feature, en este orden)

Regla de Spec Kit: en `specify` se describe QUÉ y POR QUÉ, no la tecnología. La tecnología va en `/speckit-plan` (ver 03-plan.md).
Después de cada `specify`, ejecuta `/speckit-clarify` y responde las preguntas antes de pasar a `plan`.

---

## 001 · Core multitenant y acceso (Sprint 2) — RF-001 a RF-014

/speckit-specify
Necesito la base multitenant de MuniCAS. Un Súper Admin registra municipalidades (razón social, RUC, ubigeo, tipo provincial o distrital, logo y un identificador corto para su dirección) y puede suspenderlas o darlas de baja sin perder su historial. Cada municipalidad tiene un plan con límites de convocatorias activas, usuarios y almacenamiento. Al registrarla se crea su primer administrador (RRHH), que recibe una invitación de un solo uso. RRHH crea y desactiva usuarios de su municipalidad y asigna evaluadores. Los ciudadanos se registran una sola vez en toda la plataforma con DNI único, nombres, fecha de nacimiento, correo y celular, y deben verificar su correo antes de postular; su formación y experiencia quedan guardadas para reutilizarlas. El personal municipal y el Súper Admin usan doble factor. Regla clave: ningún usuario de una municipalidad puede ver ni modificar nada de otra; si lo intenta, el sistema responde como si el recurso no existiera. El Súper Admin ve métricas de uso por municipalidad, pero no el contenido de los expedientes.

---

## 002 · Convocatorias y portal público (Sprint 3) — RF-015 a RF-026

/speckit-specify
RRHH crea convocatorias CAS. Una convocatoria tiene código, bases en PDF, formatos de declaración jurada y un cronograma por etapas (publicación, postulación con inicio y cierre, evaluación curricular, presentación y absolución de reclamos, entrevista, resultados), que debe seguir un orden cronológico. Dentro de cada convocatoria hay uno o más puestos, cada uno con cargo, unidad orgánica, número de plazas, remuneración mensual, lugar de prestación, requisitos mínimos y perfil. La convocatoria pasa por los estados borrador, publicada, en postulación, cerrada, en evaluación, finalizada, desierta y cancelada, solo con transiciones permitidas. Una vez iniciada la postulación, la hora de cierre no puede adelantarse; solo se permite una prórroga con motivo y documento, que se publica como comunicado. RRHH configura las etapas de evaluación, sus pesos, el puntaje mínimo y las bonificaciones de ley. El portal público lista las convocatorias de todas las municipalidades con filtros (municipalidad, provincia, estado, cargo), muestra el detalle, los comunicados, las bases descargables y una cuenta regresiva basada en la hora del servidor. Los resultados de cada etapa se publican identificando al postulante con su código y DNI parcialmente oculto. El listado público debe seguir respondiendo rápido aunque miles de personas lo consulten en el último minuto.

---

## 003 · Postulación de alta concurrencia (Sprint 4) — RF-027 a RF-038

/speckit-specify
Un ciudadano verificado postula a UN solo puesto por convocatoria, aunque esta ofrezca varios. Crea un borrador solo dentro del periodo de postulación, completa sus datos, acepta las declaraciones juradas y sube su expediente en un único PDF de hasta 50 MB. La subida debe mostrar progreso, permitir reintentar si se corta la conexión y no depender del servidor de la aplicación. Luego el sistema verifica el archivo (tamaño real, que sea PDF, que no tenga contraseña, número de páginas y huella) y el ciudadano puede reemplazarlo mientras no confirme. Al confirmar, la postulación se acepta solo si la hora registrada por el servidor es anterior al cierre; a las 23:59:59,999 se acepta y a las 00:00:00 se rechaza con un mensaje claro. Si confirma dos veces (dos pestañas, doble clic), obtiene la misma postulación y el mismo ticket. El ticket virtual tiene código único, fecha y hora de registro en hora de Lima con milisegundos, la huella del expediente y un QR que lleva a una página pública de verificación. El ticket llega por correo sin retrasar la confirmación. Treinta minutos antes del cierre se avisa a quienes tienen borradores pendientes. Escenario de éxito: 2 000 postulaciones en los últimos 10 minutos, de varias municipalidades a la vez, sin errores del servidor, sin postulaciones fuera de plazo y sin duplicados.

---

## 004 · Reclamos (Sprint 4) — RF-051 a RF-054

/speckit-specify
Después de publicarse el resultado de una etapa, el postulante puede presentar un reclamo dentro del plazo de reclamos del cronograma: un texto y, opcionalmente, un PDF de hasta 5 MB. Se admite un reclamo por postulante y etapa, y el plazo se controla con la misma regla de hora del servidor que la postulación. El comité declara cada reclamo fundado o infundado con su motivo, y el postulante recibe la respuesta por correo. Si un reclamo es fundado, el comité puede rectificar el puntaje dejando la referencia al reclamo, y el cuadro de méritos del puesto se recalcula.

---

## 005 · Evaluación y cuadro de méritos (Sprint 5) — RF-039 a RF-046

/speckit-specify
RRHH y los evaluadores asignados ven solo los postulantes de su municipalidad y de la convocatoria asignada. Abren cada expediente en un visor con enlace temporal de 5 minutos, y cada apertura queda registrada. En la evaluación curricular registran apto o no apto, puntaje y observación; en la entrevista, cada miembro del comité registra su puntaje y el sistema promedia. Sobre el puntaje final se aplica el 15 % a personas con discapacidad (Ley 29973) y el 10 % a licenciados de las Fuerzas Armadas (Ley 29248) cuando lo acrediten. El sistema ordena a los postulantes de cada puesto por puntaje final, aplica el desempate de las bases y permite declarar desierto un puesto o la convocatoria. Publicados los resultados de una etapa, los puntajes no se pueden cambiar salvo por una rectificación con motivo, registrada en auditoría.

---

## 006 · Firmas y suscripción (Sprint 5) — RF-055 a RF-060

/speckit-specify
El postulante suscribe cada declaración jurada dentro de la plataforma: la acepta de forma expresa e ingresa un código de un solo uso que recibe por correo, válido por 10 minutos. El sistema genera un PDF con las declaraciones, sus datos, la fecha y hora, la IP y un código de verificación. El visor de expedientes muestra "folio X de N" sin modificar el archivo original. El acuse de postulación se emite mediante un componente de firma intercambiable: por defecto agrega la huella y el QR, y está preparado para que en producción cada municipalidad conecte su propio firmador digital oficial. El sistema genera en PDF la resolución, las actas y los resultados para que los funcionarios los firmen con su certificado digital fuera de la plataforma y los vuelvan a subir. Las áreas dan su visto bueno dentro del flujo con doble factor y queda registrado.

---

## 007 · Notificaciones y auditoría (transversal) — RF-047 a RF-050

/speckit-specify
El sistema notifica por correo el acuse, los resultados de cada etapa y los comunicados de las convocatorias a las que se postuló. Registra en auditoría usuario, acción, fecha, IP y valores antes y después en calificaciones, cambios de cronograma, prórrogas y accesos a expedientes. Genera reportes por convocatoria (postulantes, calificaciones, cuadro de méritos) exportables a Excel o PDF. Elimina los expedientes de borradores no confirmados después del cierre y conserva los de postulaciones confirmadas durante el plazo que configure cada municipalidad.
