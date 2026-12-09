<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de {{ $etapa }} N.° {{ $numero }} · {{ $convocatoria }}</title>
    {{-- Colores de docs/design.md; una sola hoja de estilos y nada que se pida a la red (R-104). --}}
    <style>
        @page { size: A4 portrait; margin: 18mm 14mm 22mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; line-height: 1.4; color: #111827; margin: 0; }
        .marca { font-size: 8.5pt; font-weight: bold; color: #22392f; letter-spacing: 0.5pt; }
        .logo { height: 40pt; margin: 0 0 4pt; }
        .municipalidad { font-size: 11pt; font-weight: bold; margin: 2pt 0 0; }
        h1 { font-size: 15pt; color: #22392f; margin: 12pt 0 4pt; }
        .intro { color: #5b6574; margin: 0 0 10pt; }
        table.datos { width: 100%; border-collapse: collapse; margin: 0 0 12pt; }
        table.datos th { width: 28%; text-align: left; font-weight: normal; color: #5b6574; padding: 3pt 8pt 3pt 0; vertical-align: top; border-bottom: 0.75pt solid #e2e6ec; }
        table.datos td { padding: 3pt 0; vertical-align: top; border-bottom: 0.75pt solid #e2e6ec; }
        h2 { font-size: 10.5pt; color: #22392f; margin: 14pt 0 4pt; }
        table.resultados { width: 100%; border-collapse: collapse; }
        table.resultados thead { display: table-header-group; }
        table.resultados tr { page-break-inside: avoid; }
        table.resultados th { background: #e8eeeb; color: #22392f; text-align: left; padding: 4pt 5pt; border: 0.75pt solid #c8d1cd; font-size: 8pt; }
        table.resultados td { padding: 4pt 5pt; border: 0.75pt solid #e2e6ec; vertical-align: top; }
        .codigo { font-family: 'DejaVu Sans Mono', monospace; }
        .vacio { color: #5b6574; font-style: italic; }
        .observacion { margin: 0 0 2pt; }
        .firmas { margin-top: 28pt; page-break-inside: avoid; }
        table.firmas { width: 100%; border-collapse: collapse; }
        table.firmas td { width: 33%; padding: 0 8pt; text-align: center; vertical-align: bottom; }
        .linea { border-top: 0.75pt solid #111827; margin-top: 36pt; padding-top: 3pt; font-weight: bold; }
        .cargo { color: #5b6574; font-size: 8pt; }
        .huella-bloque { padding-top: 18pt; }
        .huella { padding-top: 6pt; border-top: 0.75pt solid #e2e6ec; font-size: 8pt; color: #5b6574; page-break-inside: avoid; }
        .huella .etiqueta { page-break-after: avoid; }
        .hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 8pt; word-wrap: break-word; color: #111827; }
    </style>
</head>
<body>
    <div class="marca">MuniCAS</div>
    @if ($logo)
        <img class="logo" src="{{ $logo }}" alt="Logo de {{ $municipalidad }}">
    @endif
    <p class="municipalidad">{{ $municipalidad }}</p>

    <h1>Acta de {{ $etapa }}</h1>
    <p class="intro">{{ $finales ? 'Puntajes, bonificaciones de ley, orden de mérito y condición de cada postulación, tal como los calculó MuniCAS al generar esta acta.' : 'Resultados de la etapa tal como los registró el comité al generar esta acta.' }} Se firma en papel y se sube escaneada para poder publicarlos.</p>

    <table class="datos">
        <tr><th>Convocatoria</th><td>{{ $convocatoria }}</td></tr>
        <tr><th>Etapa</th><td>{{ $etapa }}</td></tr>
        <tr><th>Acta N.°</th><td>{{ $numero }}</td></tr>
        <tr><th>Generada el</th><td>{{ $generada_en }} (hora de Lima)</td></tr>
        @if ($finales && $pesos)
            <tr><th>Pesos de las etapas</th><td>Evaluación curricular {{ $pesos['curricular'] }} % · Entrevista personal {{ $pesos['entrevista'] }} %</td></tr>
        @endif
    </table>

    @foreach ($puestos as $puesto)
        <h2>{{ $puesto['cargo'] }} · {{ $puesto['plazas'] }} {{ $puesto['plazas'] === 1 ? 'plaza' : 'plazas' }}</h2>
        @if (count($puesto['filas']) === 0)
            <p class="vacio">Sin postulaciones enviadas.</p>
        @elseif ($finales)
            @if ($puesto['desierto'])
                <p class="vacio">Puesto desierto: ninguna postulación resultó ganadora.</p>
            @endif
            <table class="resultados">
                <thead>
                    <tr>
                        <th style="width: 6%">Orden</th>
                        <th style="width: 11%">Código</th>
                        <th style="width: 19%">Apellidos y nombres</th>
                        <th style="width: 8%">DNI</th>
                        <th style="width: 9%">Curricular{{ $pesos ? ' ('.$pesos['curricular'].' %)' : '' }}</th>
                        <th style="width: 9%">Entrevista{{ $pesos ? ' ('.$pesos['entrevista'].' %)' : '' }}</th>
                        <th style="width: 8%">Total</th>
                        <th>Bonificaciones</th>
                        <th style="width: 8%">Final</th>
                        <th style="width: 14%">Condición</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($puesto['filas'] as $fila)
                        <tr>
                            <td>{{ $fila['orden'] }}</td>
                            <td class="codigo">{{ $fila['codigo'] }}</td>
                            <td>{{ $fila['nombres'] }}</td>
                            <td>{{ $fila['dni_parcial'] }}</td>
                            <td>{{ $fila['curricular'] }}</td>
                            <td>{{ $fila['entrevista'] }}</td>
                            <td>{{ $fila['total'] }}</td>
                            <td>{{ $fila['bonificaciones'] }}</td>
                            <td><strong>{{ $fila['final'] }}</strong></td>
                            <td><strong>{{ $fila['condicion'] }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @foreach ($puesto['desempates'] as $desempate)
                <p class="observacion"><strong>Desempate</strong> ({{ $desempate['codigos'] }}): {{ $desempate['justificacion'] }}</p>
            @endforeach
        @else
            <table class="resultados">
                <thead>
                    <tr>
                        <th style="width: 5%">N.°</th>
                        <th style="width: 14%">Código</th>
                        <th style="width: 25%">Apellidos y nombres</th>
                        <th style="width: 11%">DNI</th>
                        <th style="width: 10%">Resultado</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($puesto['filas'] as $fila)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="codigo">{{ $fila['codigo'] }}</td>
                            <td>{{ $fila['nombres'] }}</td>
                            <td>{{ $fila['dni_parcial'] }}</td>
                            <td><strong>{{ $fila['resultado'] }}</strong></td>
                            <td>
                                @forelse ($fila['observaciones'] as $observacion)
                                    <p class="observacion">{{ $observacion }}</p>
                                @empty
                                    —
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <div class="firmas">
        <h2>Comité de selección</h2>
        <table class="firmas">
            @foreach (array_chunk($comite, 3) as $fila)
                <tr>
                    @foreach ($fila as $miembro)
                        <td>
                            <div class="linea">{{ $miembro['nombre'] }}</div>
                            <div class="cargo">{{ $miembro['cargo'] }}</div>
                            <div class="cargo">{{ $miembro['resolucion'] }}</div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>

    <div class="huella-bloque">
    <div class="huella">
        <div class="etiqueta">Huella de los resultados (SHA-256)</div>
        <div class="hash">{{ $huella }}</div>
        <div class="nota">Esta huella liga el acta firmada en papel con los resultados registrados en MuniCAS. Si el comité cambia una marca después, la huella cambia y el acta deja de ser vigente.</div>
    </div>
    </div>
</body>
</html>
