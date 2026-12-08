<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $report['title'] ?? 'Basic analytics' }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
@php
    $r = is_array($report ?? null) ? $report : [];
    $metrics = is_array($r['metrics'] ?? null) ? $r['metrics'] : [];
@endphp
    <header class="brand-bar">
        <p class="brand-wordmark">Mutqin</p>
        <p class="brand-tagline">{{ $r['title'] ?? 'Basic analytics' }}</p>
    </header>

    <h1>{{ $r['learner_name'] ?? 'Learner' }}</h1>
    <p class="meta">
        {{ $r['period_label'] ?? '' }}
        @if(!empty($r['generated_label']))
            · {{ $r['generated_label'] }}
        @endif
    </p>

    <table class="kpis">
        <tr>
            @foreach(array_slice($metrics, 0, 3) as $metric)
                <td><strong>{{ $metric['value'] ?? '—' }}</strong><span>{{ $metric['label'] ?? '' }}</span></td>
            @endforeach
        </tr>
        @if(count($metrics) > 3)
            <tr>
                @foreach(array_slice($metrics, 3, 3) as $metric)
                    <td><strong>{{ $metric['value'] ?? '—' }}</strong><span>{{ $metric['label'] ?? '' }}</span></td>
                @endforeach
            </tr>
        @endif
    </table>

    <div class="note">
        <strong>Note</strong><br>
        {{ $r['disclaimer'] ?? '' }}
    </div>
</body>
</html>