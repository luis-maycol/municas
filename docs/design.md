---
version: '1.4.0'
name: 'MuniCAS'
description: 'Sistema de diseño de MuniCAS: interfaz institucional, sobria y accesible para la contratación CAS municipal.'
colors:
    primary: '#22392F'
    primary-hover: '#162820'
    primary-dark: '#ABB4B0'
    primary-soft: '#E8EEEB'
    ink: '#111827'
    ink-soft: '#3B4656'
    muted: '#5B6574'
    line: '#E2E6EC'
    line-strong: '#BAC3CF'
    canvas: '#F5F7FA'
    surface: '#FFFFFF'
    brand-green: '#22392F'
    brand-gold: '#C29A3E'
    brand-gold-light: '#E2C17A'
    brand-sage: '#5F806E'
    success: '#17714A'
    success-soft: '#E6F4EC'
    warning: '#7A5200'
    warning-soft: '#FFF3D6'
    danger: '#B42318'
    danger-soft: '#FDECEA'
typography:
    display:
        fontFamily: 'Public Sans'
        fontSize: 1.75rem
        fontWeight: 700
    body:
        fontFamily: 'Public Sans'
        fontSize: 1rem
        fontWeight: 400
    card-title:
        fontFamily: 'Public Sans'
        fontSize: 1.125rem
        fontWeight: 600
    label:
        fontFamily: 'Public Sans'
        fontSize: 0.9375rem
        fontWeight: 600
    table-cell:
        fontFamily: 'Public Sans'
        fontSize: 0.9375rem
        fontWeight: 400
    help:
        fontFamily: 'Public Sans'
        fontSize: 0.875rem
        fontWeight: 400
    nav:
        fontFamily: 'Public Sans'
        fontSize: 1rem
        fontWeight: 500
    mono:
        fontFamily: 'JetBrains Mono'
        fontSize: 0.8125rem
        fontWeight: 400
rounded:
    sm: 8px
    md: 12px
    full: 999px
spacing:
    base: 8px
components:
    button-primary:
        backgroundColor: '{colors.primary}'
        textColor: '{colors.surface}'
        rounded: '{rounded.sm}'
        height: 44px
---

## Resumen

MuniCAS lo usan dos públicos: personal municipal que trabaja con listas y formularios todos los días, y postulantes de distintos niveles de familiaridad digital. La interfaz debe transmitir **confianza institucional y claridad**, no novedad. El prototipo de referencia está en el artefacto «MuniCAS — Prototipo de interfaz» (6 pantallas de la especificación 001).

- Densidad: media. Tablas legibles, sin amontonar.
- Variación: baja. Una sola jerarquía visual, un solo acento.
- Movimiento: mínimo. Solo transiciones de 150 ms en estados de foco y hover.
- Tema: claro. El tema oscuro queda fuera del alcance hasta nueva decisión.

## Principios

1. **Claridad antes que decoración.** Cada pantalla responde: dónde estoy, qué puedo hacer, qué pasó.
2. **Un solo acento.** El verde de la marca marca la acción principal y el foco. El resto es neutro.
3. **El color nunca es el único portador de significado.** Todo estado lleva texto («Activa», «Suspendida»).
4. **El texto es de gobierno, no de marketing.** Directo, en español de Perú, sin tecnicismos para el postulante.
5. **Accesibilidad AA es requisito** (Principio VIII de la constitución), no mejora.

## Colores

- **Primario `#22392F` (1.3.1, unificado con el verde de la marca):** acción principal, enlaces, foco, elemento activo del menú. Contraste del texto blanco sobre el botón 12,4:1; anillo de foco frente al lienzo `#F5F7FA` 11,6:1 y frente a blanco 12,4:1 (AA pide 4,5:1 y 3:1).
    - **Hover `primary-hover` `#162820`:** derivado del primario, 20 % más oscuro en OKLab (`color-mix(in oklab, var(--primary) 80%, black)`); blanco encima 15,5:1.
    - **Tinte suave `primary-soft` `#E8EEEB`:** ≈ 10 % del primario sobre blanco; fondo del elemento activo del menú y de los botones secundarios. Texto encima: primario 10,5:1, tinta 15,1:1, tinta suave 8,1:1, apagado 5,0:1.
    - **Versión oscura `primary-dark` `#ABB4B0`:** reservada para el tema oscuro (fuera de alcance); 35 % del primario con blanco en OKLab, con texto `#22392F` encima (5,8:1).
- **Colores de marca:** el logo de MuniCAS usa verde `#22392F` (emblema, círculo del favicon y «Muni»), dorado `#C29A3E` (sol y punto del emblema) y verde salvia `#5F806E` («CAS»). El verde coincide con el primario de la interfaz. El dorado tiene un único uso fuera del logo: el fondo de la insignia «Recomendado» de los planes en la landing, siempre con texto en tinta `#111827` (6,75:1; el blanco sobre dorado no cumple AA, 2,6:1). El salvia no se usa en la interfaz. Los tres viven como `--logo-muni`, `--logo-dorado` y `--logo-cas` en `resources/css/app.css`.
- **Logo:** `resources/images/logo-municas-simbolo.svg` (emblema circular) y `logo-municas-completo.svg` (emblema + nombre); `public/favicon.svg` es la versión simplificada (círculo + «M»). En la interfaz, el componente `LogoMuniCAS` dibuja el símbolo y escribe «Muni» + «CAS» en HTML con Public Sans 800. Variante `completo` (símbolo decorativo + nombre) y `simbolo` (solo símbolo, `alt="MuniCAS"`).
    - **Regla de tamaño (única):** si el símbolo mide **menos de 48 px** se usa `favicon.svg`; **desde 48 px**, el emblema completo. Por debajo de 48 px los detalles del emblema (hojas, sol) se empastan.
    - **Tamaños en uso:** menú lateral 36 px + nombre de 20 px (simplificado; contraído, solo el símbolo a 32 px); registro, páginas públicas y área del postulante 40 px + nombre de 24 px (simplificado); portada 64 px + nombre de 36 px (emblema).
    - **Variante `sobre-oscuro` (1.4.0):** solo en el panel de marca verde del inicio de sesión. Centrada y sin recuadro: emblema de 88 px dentro de un círculo blanco de 104 px con doble aro dorado (sombra `--shadow-aro-dorado`) y debajo el nombre de 40 px / 800, «Muni» en blanco y «CAS» en dorado claro `#E2C17A` (`--logo-dorado-claro`; 7,2:1 sobre el verde y 5,6:1 en el punto más claro del degradado). En celular: emblema de 64 px en círculo de 76 px y nombre de 30 px. Siempre usa el emblema completo (≥ 48 px).
    - **Íconos del sitio en `public/`:** `favicon.ico` (16 y 32 px) y `apple-touch-icon.png` (180 px, fondo blanco) salen de `favicon.svg`; `icon-512.png` sale del emblema, centrado por su caja real de dibujo con el mismo margen en los cuatro lados, sobre fondo blanco.
- **Tinta `#111827`:** texto principal. Nunca negro puro. **Tinta suave `#3B4656`** para texto secundario y **apagado `#5B6574`** para ayudas y metadatos (≥ 4,5:1 sobre blanco).
- **Lienzo `#F5F7FA`** como fondo de página; **superficie `#FFFFFF`** para tarjetas, tablas y formularios.
- **Línea `#E2E6EC`** para bordes de tarjeta y divisores; **línea fuerte `#BAC3CF`** para bordes de campos.
- **Semánticos:** éxito `#17714A`, advertencia `#7A5200`, peligro `#B42318`, cada uno con su fondo suave. Se usan solo para estado, nunca para decorar.
- Prohibido: degradados decorativos, sombras de color, más de un acento por pantalla. Única excepción: el panel de marca del inicio de sesión (ver «Inicio de sesión»).
- **Tintes de tarjeta del panel:** las tarjetas de indicadores pueden usar un fondo suave (`primary-soft` `#E8EEEB`, gris azulado `#EEF2F7` o ámbar suave `#FFF8E8`) con el texto en `ink`; el tinte agrupa, no comunica estado por sí solo.

## Tipografía

- **Public Sans** (Google Fonts; pesos 400, 500, 600, 700; 800 solo para el nombre del logo y titulares de la landing) para toda la interfaz. Es la familia usada en sistemas de diseño de gobierno y tiene buena lectura en español.
- **JetBrains Mono** solo para valores técnicos: DNI, RUC, identificador (`slug`), códigos.
- **Instrument Serif cursiva** (Google Fonts, peso 400) solo como acento en títulos de páginas públicas (landing, planes): una o dos palabras por título, nunca en párrafos, botones, formularios ni en el panel. Excepción (1.4.0): en el inicio de sesión, «al resultado» del titular del panel (en dorado claro) y el saludo «Hola de nuevo» sobre el título de la tarjeta.
- Escala (1.3.0, pensada para lectura cómoda en el panel y en celular):
    - título de página 26–28 px / 700;
    - título de tarjeta o de grupo de campos 18 px / 600;
    - cuerpo 16 px / 400, interlineado 1,5;
    - celdas de tabla y listas de datos 15 px;
    - etiquetas de campo 14–15 px / 600;
    - ayudas, descripciones y mensajes de error 14 px;
    - menú lateral 16 px;
    - botones 15 px / 600;
    - saludo del inicio de sesión 24 px en Instrument Serif (`text-saludo`; a 24 px el salvia `#5F806E` sobre blanco, 4,4:1, cumple AA como texto grande).
- Ningún texto de la interfaz baja de 12 px (solo insignias y títulos de sección del menú, en mayúsculas).
- Máximo 72 caracteres por línea en texto corrido.

## Espaciado y diseño

- Unidad base de 8 px. Padding de tarjeta 28–32 px; separación entre tarjetas 20–24 px.
- Panel de administración: barra lateral fija de 248 px + contenido fluido con relleno de 32 × 40 px.
- Área del postulante: barra superior y columna centrada de hasta 820 px.
- Formularios: una columna; dos columnas solo para pares cortos (DNI y fecha, celular y correo).
- Excepción: grupos de 3 valores del mismo tipo (precios, límites) van en 3 columnas desde `md`; en celular se apilan.
- Sin rejillas de tres tarjetas idénticas como recurso decorativo. Las tarjetas de cifras se usan solo con datos reales.
- Debe funcionar a 390 px de ancho: el menú lateral se apila, las tablas se desplazan dentro de su contenedor.

## Componentes

- **Botón primario:** alto 44 px en el área del postulante y en las páginas públicas, 40 px en el panel (el contenido del panel lleva `data-densidad="panel"`); radio 8 px, fondo primario, texto blanco 15 px / 600 (`text-etiqueta`). Hover: `primary-hover`. Sin sombras (salvo el botón del inicio de sesión, 1.4.0).
- **Botón secundario:** fondo blanco, borde `line-strong`, texto `ink`. **Peligro:** fondo blanco, borde y texto `danger`; solo para acciones destructivas.
- **Campos:** etiqueta siempre visible encima, nunca etiqueta flotante. Alto 44 px, borde `line-strong`, radio 8 px. Los campos de solo lectura usan fondo `#F1F4F8` y se explica por qué (por ejemplo, DNI inmutable).
- **Foco:** anillo de 2 px `primary` con desplazamiento de 2 px, visible siempre con teclado.
- **Error:** texto en `danger` bajo el campo, con mensaje que dice qué hacer. Nunca solo borde rojo.
- **Insignias de estado:** píldora de 24 px con texto: Activa / Suspendida / Pendiente / Vencida / Desactivado.
- **Tablas:** encabezado en `#FAFBFC`, filas de 14 px de relleno, divisores `#EEF1F5`, contenedor con borde y radio 12 px, desplazamiento horizontal propio.
- **Tarjetas:** fondo blanco, borde 1 px `line`, radio 12 px (16 px en el panel del Súper Admin), sin sombra.
- **Gráficos:** línea principal en `primary`, serie secundaria en `#8FA3B8` y con trazo discontinuo, para no depender solo del color; cada gráfico lleva `role="img"` con una descripción y un texto con la cifra clave.
- **Menú lateral:** ítems de 44 px de alto, texto de 16 px e íconos de 20 px; elemento activo con fondo `primary-soft`, texto `primary`, `aria-current="page"`.
- **Estados vacíos:** una frase que explica qué falta y un botón con la acción. Sin ilustraciones decorativas.
- **Carga:** esqueleto con la forma del contenido, no ruedas giratorias.

## Contenido y tono

- Español de Perú, tuteo cordial en el área del postulante y trato neutro en el panel.
- Botones con verbo: «Crear cuenta», «Invitar usuario», «Solicitar eliminación».
- Mensajes de seguridad neutros: no revelar si un correo existe ni por qué falló una invitación.
- Prohibido: emojis, frases de marketing («potencia», «sin fricciones», «de última generación»), texto de relleno, datos reales en demostraciones.
- Las fechas se muestran en hora de Perú (UTC−5), formato «25 de octubre de 2026, 14:30».

## Accesibilidad (WCAG 2.1 AA)

- Contraste de texto ≥ 4,5:1 y de componentes ≥ 3:1.
- Todo control es un elemento nativo (`button`, `a`, `input` con `label`). Sin `div` clicables.
- Botones de solo icono con `aria-label`. Íconos decorativos con `aria-hidden`.
- Objetivos táctiles ≥ 44 px en el área del postulante.
- Orden de tabulación igual al orden visual. Un solo `h1` por pantalla.
- Se verifica con la revisión manual T123/T126 de la especificación 001.

## Implementación (shadcn/ui + Tailwind v4)

- La escala tipográfica vive como tokens `--text-*` en el `@theme` de `resources/css/app.css` y se usa con sus utilidades (`text-titulo-pagina`, `text-titulo-tarjeta`, `text-cuerpo`, `text-celda`, `text-etiqueta`, `text-ayuda`, `text-menu`), nunca con valores sueltos como `text-[15px]`. Los mismos nombres se registran en `cn()` (`resources/js/lib/utils.ts`) para que `tailwind-merge` no los confunda con colores.
- Los tokens de color y radio se definen una sola vez como variables CSS en `resources/css/app.css` (`--primary`, `--background`, `--foreground`, `--muted-foreground`, `--border`, `--input`, `--ring`, `--destructive`, `--radius: 0.5rem`) y los componentes de shadcn/ui los consumen. No se escriben colores literales en los componentes.
- Fuentes: Public Sans y JetBrains Mono autoalojadas con Vite para no depender de CDN en producción.
- Cualquier componente nuevo se crea con shadcn/ui y se ajusta a estos tokens. No se añaden librerías de interfaz.
- Antes de dar por terminada una pantalla: comparar con el prototipo, correr `vp check` y revisar con el teclado.

## Lo que NO se hace

- No usar los valores por defecto de shadcn sin ajustar (el gris azulado y el negro puro).
- No degradados decorativos ni tarjetas con borde de color a la izquierda.
- Sin efecto vidrio (fondos translúcidos con desenfoque).
- No más de un color de acento por pantalla.
- No ilustraciones genéricas de IA ni imágenes de stock. Las vistas del producto en la landing se dibujan con componentes reales de la interfaz y datos de ejemplo marcados.

## Inicio de sesión (1.4.0)

- Referencia: `docs/design/prototipo/v2/login-v3.html` (reemplaza a `login-v2.html`). Lo usan el login, el desafío de doble factor, «Olvidé mi contraseña» y restablecer contraseña (`auth-dos-columnas-layout.tsx`); registro y confirmar contraseña conservan su layout.
- **Panel de marca** (columna izquierda desde `lg`, 46 % con mínimo 440 px): verde de la marca con dos degradados suaves (dorado arriba a la izquierda, salvia abajo a la derecha; utilidad `fondo-panel-marca`) y una cuadrícula tenue de 48 px (`cuadricula-panel-marca`); emblema de 560 px como marca de agua al 4 % (`aria-hidden`). Única excepción a «sin degradados decorativos». Solo el logo (variante `sobre-oscuro`) va centrado; el resto se alinea a la izquierda: etiqueta en píldora «Contratación CAS · D. Leg. 1057» (dorado claro), titular de `text-titulo-seccion` / 800 con «al resultado» en Instrument Serif dorada, bajada en blanco al 80 %, los tres beneficios en tarjetas translúcidas con ícono en dorado claro y título en negrita, y al pie dos etiquetas en blanco al 70 % (al 60 % del prototipo no llegan a 4,5:1 sobre la zona salvia).
- **En celular** el panel es una cabecera compacta arriba del formulario: logo, etiqueta y titular; sin bajada, beneficios, pie ni marca de agua.
- **Tarjeta del formulario**: superficie blanca, borde `line`, radio 16 px, sombra suave (`--shadow-tarjeta-acceso`), relleno 40 × 36 px (28 × 20 px en celular), ancho máximo 440 px. Dentro: saludo opcional, título (`text-titulo-pagina` / 800), descripción, y el formulario. En el login: llave de acceso arriba con su separador, campos y botón de 48 px, botón principal con sombra (`--shadow-boton-primario`; única excepción a «sin sombras») y la línea «Conexión cifrada · el personal confirma con doble factor». Bajo la tarjeta, el enlace de registro y el aviso del personal.
- Textos en trato neutro (FR-038); el separador de la llave conserva «O continuar con el correo».

## Landing comercial

- La portada (`/`) presenta MuniCAS a las municipalidades; el portal de convocatorias para ciudadanos vive en `/convocatorias`.
- Página enmarcada: lienzo `#CFE5E6`, contenedor `#F4F5F4` con radio 28 px; barra de navegación flotante en píldora blanca con la acción principal «Solicitar demo».
- Titular de 56–68 px, peso 800, interletrado −0,03 em, con una o dos palabras de acento en Instrument Serif cursiva.
- Las superficies oscuras de la landing (banda «Un solo lugar…», tarjeta del plan recomendado, opción activa del selector de periodo y llamada final) usan el verde de la marca `primary` `#22392F` con texto blanco (12,4:1) y texto suave en `primary-soft` `#E8EEEB` (10,5:1); tarjetas blancas de radio 22 px con una vista del producto. Desde 1.3.1 ya no hay un verde petróleo aparte (`--landing-contraste` se eliminó).
- Botones de la landing en píldora (radio 999 px), alto ≥ 44 px.
- Sin logos de clientes ni testimonios hasta tenerlos reales y autorizados; en su lugar, la franja de normas y garantías.
- Cifras solo reales y verificables (por ejemplo, número de pruebas automatizadas); los precios se marcan como referenciales mientras no se validen.

## Pendiente

- Confirmar con la municipalidad aliada si tiene lineamientos de imagen institucional que prevalezcan.
