<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório geral de extintores</title>
    <style>
        :root { color-scheme: light; }
        html, body { background: #ffffff !important; color: #18181b !important; }
        body { font-family: Arial, sans-serif; margin: 2rem; }
        h1, h2, h3 { margin: 0 0 0.75rem; }
        .actions { margin-bottom: 1.5rem; }
        .actions button, .actions a { background: #ffffff; border: 1px solid #a1a1aa; color: #18181b; padding: 0.6rem 1rem; }
        .actions a { display: inline-block; text-decoration: none; }
        .summary { display: grid; gap: 0.75rem; grid-template-columns: repeat(4, 1fr); margin-bottom: 1.5rem; }
        .summary div { border: 1px solid #d4d4d8; padding: 0.75rem; }
        .summary strong { display: block; font-size: 1.4rem; margin-top: 0.25rem; }
        section { break-inside: avoid; margin-top: 1.75rem; }
        table { border-collapse: collapse; margin-bottom: 1rem; width: 100%; }
        th, td { border: 1px solid #d4d4d8; padding: 0.45rem; text-align: left; }
        th { background: #f4f4f5 !important; color: #18181b !important; }
        .muted { color: #52525b !important; }
        @media print {
            body { margin: 1cm; }
            .actions { display: none; }
            section { break-inside: avoid-page; }
        }
        @media (max-width: 700px) {
            .summary { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Imprimir / Salvar como PDF</button>
        <a href="{{ route('dashboard') }}">Voltar ao painel</a>
    </div>

    <h1>Relatório geral de extintores</h1>
    <p class="muted">Gerado em {{ now()->format('d-m-Y H:i') }} por {{ auth()->user()->name }}.</p>

    <div class="summary">
        <div>Total<strong>{{ $extinguishers->count() }}</strong></div>
        <div>Ativos<strong>{{ $extinguishers->where('status', \App\ExtinguisherStatus::Active)->count() }}</strong></div>
        <div>Em manutenção<strong>{{ $extinguishers->where('status', \App\ExtinguisherStatus::Maintenance)->count() }}</strong></div>
        <div>Desativados<strong>{{ $extinguishers->where('status', \App\ExtinguisherStatus::Decommissioned)->count() }}</strong></div>
    </div>

    <section>
        <h2>Todos os extintores</h2>
        <table>
            <thead>
                <tr>
                    <th>Série</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th>Posicionamento</th>
                    <th>Edifício / andar</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($extinguishers as $extinguisher)
                    <tr>
                        <td>{{ $extinguisher->serial_number }}</td>
                        <td>{{ $extinguisher->type?->name ?? 'Sem tipo' }}</td>
                        <td>{{ match ($extinguisher->status) {
                            \App\ExtinguisherStatus::Active => 'Ativo',
                            \App\ExtinguisherStatus::Maintenance => 'Em manutenção',
                            \App\ExtinguisherStatus::Decommissioned => 'Desativado',
                        } }}</td>
                        <td>{{ $extinguisher->placement?->code ?? 'Sem posicionamento' }}</td>
                        <td>{{ $extinguisher->placement?->floor?->building?->name ?? 'Sem edifício' }} / {{ $extinguisher->placement?->floor?->name ?? 'Sem andar' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section>
        <h2>Resumo por edifício</h2>
        @foreach ($byBuilding as $building => $items)
            <h3>{{ $building }} <span class="muted">({{ $items->count() }})</span></h3>
            <p class="muted">{{ $items->groupBy(fn ($item) => $item->placement?->floor?->name ?? 'Sem andar')->map->count()->map(fn ($count, $floor) => "{$floor}: {$count}")->implode(' · ') }}</p>
        @endforeach
    </section>

    <section>
        <h2>Detalhamento por andar</h2>
        @foreach ($byFloor as $floor => $items)
            <h3>{{ $floor }} <span class="muted">({{ $items->count() }})</span></h3>
            <table>
                <thead><tr><th>Série</th><th>Tipo</th><th>Estado</th><th>Posicionamento</th></tr></thead>
                <tbody>
                    @foreach ($items as $extinguisher)
                        <tr>
                            <td>{{ $extinguisher->serial_number }}</td>
                            <td>{{ $extinguisher->type?->name ?? 'Sem tipo' }}</td>
                            <td>{{ match ($extinguisher->status) {
                                \App\ExtinguisherStatus::Active => 'Ativo',
                                \App\ExtinguisherStatus::Maintenance => 'Em manutenção',
                                \App\ExtinguisherStatus::Decommissioned => 'Desativado',
                            } }}</td>
                            <td>{{ $extinguisher->placement?->code ?? 'Sem posicionamento' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </section>
</body>
</html>
