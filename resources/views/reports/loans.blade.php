<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2a2e; }
        h1 { color: #2f5d50; font-size: 20px; margin: 0 0 2px; }
        .sub { color: #666; margin-bottom: 12px; }
        .barra { border-top: 3px solid #c9a24b; margin: 8px 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #2f5d50; color: #fff; text-align: left; padding: 6px; font-size: 10px; }
        td { padding: 5px 6px; border-bottom: 1px solid #ddd; }
        tr:nth-child(even) td { background: #f6f3ea; }
        .indicadores td { border: 0; background: #fff !important; padding: 2px 10px 2px 0; }
        .indicadores b { color: #2f5d50; }
        .pie { margin-top: 14px; color: #888; font-size: 9px; }
    </style>
</head>
<body>
    <h1>LibreApp — Reporte de préstamos</h1>
    <div class="sub">{{ $ambito }} · Generado el {{ $generado->format('d/m/Y H:i') }}</div>
    <div class="barra"></div>

    <p>
        <b>Filtros aplicados:</b>
        @if (count($filtros))
            @foreach ($filtros as $nombre => $valor)
                {{ $nombre }}: {{ $valor }}@if (! $loop->last) · @endif
            @endforeach
        @else
            ninguno
        @endif
    </p>

    <table class="indicadores">
        <tr>
            @foreach ($resumen as $indicador => $valor)
                <td>{{ $indicador }}: <b>{{ $valor }}</b></td>
            @endforeach
        </tr>
    </table>

    <br>

    <table>
        <thead>
        <tr>
            <th>ID</th>
            <th>Libro</th>
            <th>Categoría</th>
            <th>Usuario</th>
            <th>Estado</th>
            <th>Solicitado</th>
            <th>Vence</th>
            <th>Devuelto</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($loans as $l)
            <tr>
                <td>{{ $l->id }}</td>
                <td>{{ $l->book?->title }}</td>
                <td>{{ $l->book?->category?->name }}</td>
                <td>{{ $l->user?->name }}</td>
                <td>{{ $l->statusLabel() }}</td>
                <td>{{ $l->created_at?->format('d/m/Y') }}</td>
                <td>{{ $l->due_date?->format('d/m/Y') ?? '—' }}</td>
                <td>{{ $l->return_date?->format('d/m/Y') ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" style="text-align:center;color:#888">No hay préstamos con esos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="pie">LibreApp · https://libre.boats</div>
</body>
</html>