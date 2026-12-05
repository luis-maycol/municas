<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Constancia {{ $codigo }} · versión {{ $numero }}</title>
    {{-- Colores de docs/design.md; una sola hoja de estilos y nada que se pida a la red (R-88). --}}
    <style>
        @page { size: A4 portrait; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.45; color: #111827; margin: 0; }
        .marca { font-size: 9pt; font-weight: bold; color: #22392f; letter-spacing: 0.5pt; }
        .municipalidad { font-size: 11pt; font-weight: bold; margin: 2pt 0 0; }
        h1 { font-size: 16pt; color: #22392f; margin: 14pt 0 4pt; }
        .intro { color: #5b6574; margin: 0 0 12pt; }
        .codigo { border: 1pt solid #22392f; background: #e8eeeb; padding: 8pt 10pt; margin: 0 0 12pt; }
        .codigo .etiqueta { font-size: 8.5pt; color: #5b6574; }
        .codigo .valor { font-family: 'DejaVu Sans Mono', monospace; font-size: 18pt; font-weight: bold; color: #22392f; letter-spacing: 1pt; }
        table.datos { width: 100%; border-collapse: collapse; margin: 0 0 12pt; }
        table.datos th { width: 34%; text-align: left; font-weight: normal; color: #5b6574; padding: 4pt 8pt 4pt 0; vertical-align: top; border-bottom: 0.75pt solid #e2e6ec; }
        table.datos td { padding: 4pt 0; vertical-align: top; border-bottom: 0.75pt solid #e2e6ec; }
        h2 { font-size: 11pt; color: #22392f; margin: 0 0 6pt; }
        .hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 8pt; word-wrap: break-word; }
        table.integridad { width: 100%; border-collapse: collapse; }
        table.integridad td { vertical-align: top; }
        .qr { width: 150pt; text-align: center; padding-left: 12pt; }
        .qr img { width: 130pt; height: 130pt; }
        .ayuda { font-size: 8.5pt; color: #5b6574; }
        .pie { margin-top: 14pt; padding-top: 6pt; border-top: 0.75pt solid #e2e6ec; font-size: 8pt; color: #5b6574; }
    </style>
</head>
<body>
    <div class="marca">MuniCAS</div>
    <p class="municipalidad">{{ $municipalidad }}</p>

    <h1>Constancia de postulación</h1>
    <p class="intro">Esta constancia acredita que MuniCAS registró la postulación en la fecha y hora indicadas, según la hora del servidor.</p>

    <div class="codigo">
        <div class="etiqueta">Código de la postulación</div>
        <div class="valor">{{ $codigo }}</div>
    </div>

    <table class="datos">
        <tr><th>Versión</th><td>{{ $numero }}</td></tr>
        <tr><th>Convocatoria</th><td>{{ $convocatoria }}</td></tr>
        <tr><th>Puesto</th><td>{{ $puesto }}</td></tr>
        <tr><th>Bonificaciones declaradas</th><td>{{ $bonificaciones }}</td></tr>
        <tr><th>Postulante</th><td>{{ $nombres }}</td></tr>
        <tr><th>DNI</th><td>{{ $dni }}</td></tr>
        <tr><th>Enviada el</th><td>{{ $enviada_en }} (hora de Lima)</td></tr>
    </table>

    <table class="integridad">
        <tr>
            <td>
                <h2>Integridad</h2>
                <p class="ayuda">Huella del expediente (SHA-256)</p>
                <p class="hash">{{ $huella }}</p>
                <p class="ayuda">Sello de integridad</p>
                <p class="hash">{{ $sello }}</p>
                <p class="ayuda">Para comprobar esta constancia, escanea el código QR o entra a:</p>
                <p class="hash">{{ $verificacion }}</p>
            </td>
            <td class="qr">
                <img src="{{ $qr }}" alt="Código QR de verificación">
            </td>
        </tr>
    </table>

    <div class="pie">
        El sello de integridad no es una firma digital oficial. La constancia corresponde solo a esta versión: si después se envía otra o se retira la postulación, la verificación lo indica.
    </div>
</body>
</html>
