<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $report['title'] ?? 'Practice milestones' }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
@php
    $r = is_array($report ?? null) ? $report : [];
    $items = is_array($r['items'] ?? null) ? $r['items'] : [];
@endphp
    <header class="brand-bar">
        <p class="brand-wordmark">Mutqin</p>
        <p class="brand-tagline">{{ $r['title'] ?? 'Practice milestones' }}</p>
    </header>

    <h1>{{ $r['learner_name'] ?? 'Learner' }}</h1>
    <p class="meta">{{ $r['period_label'] ?? '' }} · {{ $r['generated_label'] ?? '' }}</p>

    <div class="note">
        {{ $r['disclaimer'] ?? '' }}
    </div>

    <h2>Milestones</h2>
    @if($items === [])
        <p class="meta">No milestones in this export.</p>
    @else
        <ul class="bullet">
            @foreach($items as $item)
                <li>
                    {{ $item['id'] ?? '' }} — {{ $item['state'] ?? '' }}
                    @if(!empty($item['unlocked_at']))
                        ({{ $item['unlocked_at'] }})
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</body>
</html>