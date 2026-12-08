<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $report['title'] ?? 'Advanced analytics' }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
@php
    $r = is_array($report ?? null) ? $report : [];
    $overview = is_array($r['overview'] ?? null) ? $r['overview'] : [];
    $deltas = is_array($overview['deltas'] ?? null) ? $overview['deltas'] : [];
    $insights = is_array($r['insights'] ?? null) ? $r['insights'] : [];
@endphp
    <header class="brand-bar">
        <p class="brand-wordmark">Mutqin</p>
        <p class="brand-tagline">{{ $r['title'] ?? 'Advanced analytics' }}</p>
    </header>

    <h1>{{ $r['learner_name'] ?? 'Learner' }}</h1>
    <p class="meta">{{ $r['period_label'] ?? '' }} · {{ $r['generated_label'] ?? '' }}</p>

    <table class="kpis">
        <tr>
            <td><strong>{{ $overview['ai_checks'] ?? 0 }}</strong><span>AI checks</span></td>
            <td><strong>{{ isset($overview['ai_accuracy']) ? $overview['ai_accuracy'].'%' : '—' }}</strong><span>Wording match</span></td>
            <td><strong>{{ $overview['revision_sessions'] ?? 0 }}</strong><span>Revision sessions</span></td>
        </tr>
        <tr>
            <td><strong>{{ $overview['ayahs_practised'] ?? 0 }}</strong><span>Ayahs practised</span></td>
            <td><strong>{{ $overview['memorisation_progress'] ?? 0 }}</strong><span>Confirmed ayahs</span></td>
            <td><strong>{{ $overview['practice_days'] ?? 0 }}</strong><span>Active days</span></td>
        </tr>
    </table>

    @if($deltas !== [])
        <div class="note">
            <strong>Compared with previous period</strong>
            <ul class="bullet">
                @foreach($deltas as $key => $delta)
                    @if(is_array($delta))
                        <li>{{ $key }}: {{ $delta['direction'] ?? '' }} {{ $delta['value'] ?? '' }}</li>
                    @endif
                @endforeach
            </ul>
        </div>
    @endif

    @if($insights !== [])
        <div class="note">
            <strong>Insights</strong>
            <ul class="bullet">
                @foreach(array_slice($insights, 0, 6) as $insight)
                    <li>{{ is_array($insight) ? ($insight['text'] ?? $insight['title'] ?? '') : (string) $insight }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="note">
        <strong>Note</strong><br>
        {{ $r['disclaimer'] ?? '' }}
    </div>
</body>
</html>