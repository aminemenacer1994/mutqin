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

    @php
        $series = is_array($r['series'] ?? null) ? $r['series'] : [];
        $practice = array_values(array_filter(
            is_array($series['practice_activity'] ?? null) ? $series['practice_activity'] : [],
            fn ($row) => is_array($row)
        ));
        $accuracy = array_values(array_filter(
            is_array($series['ai_performance'] ?? null) ? $series['ai_performance'] : [],
            fn ($row) => is_array($row)
        ));
        $breakdown = is_array($series['assessment_breakdown'] ?? null) ? $series['assessment_breakdown'] : [];
        $breakdownRows = array_values(array_filter([
            ['label' => 'Matched', 'value' => (int) ($breakdown['matched'] ?? 0), 'color' => '#2d6a4f'],
            ['label' => 'Mismatch', 'value' => (int) ($breakdown['mismatch'] ?? 0), 'color' => '#b55041'],
            ['label' => 'Uncertain', 'value' => (int) ($breakdown['uncertain'] ?? 0), 'color' => '#9a6207'],
            ['label' => 'Skipped', 'value' => (int) ($breakdown['skipped'] ?? 0), 'color' => '#6b6560'],
        ], fn ($row) => $row['value'] > 0));
    @endphp

    @if($practice !== [])
        @php
            $maxSessions = max(1, ...array_map(fn ($row) => (int) ($row['sessions'] ?? 0), $practice));
            $slot = 520 / max(1, count($practice));
            $barW = max(4, min(18, $slot * 0.62));
        @endphp
        <h2>Practice activity</h2>
        <svg xmlns="http://www.w3.org/2000/svg" width="520" height="150" viewBox="0 0 520 150" role="img" aria-label="Practice activity">
            @foreach($practice as $index => $row)
                @php
                    $sessions = (int) ($row['sessions'] ?? 0);
                    $height = (int) round(($sessions / $maxSessions) * 96);
                    $x = 8 + ($index * $slot) + (($slot - $barW) / 2);
                    $y = 110 - $height;
                @endphp
                <rect x="{{ $x }}" y="{{ $y }}" width="{{ $barW }}" height="{{ max($height, $sessions > 0 ? 2 : 0) }}" rx="2" fill="#8b5e3c"></rect>
            @endforeach
            <line x1="8" y1="110" x2="512" y2="110" stroke="#d2c8b9" stroke-width="1"></line>
            <text x="8" y="128" fill="#6b6560" font-size="9" font-family="Helvetica">{{ $practice[0]['label'] ?? '' }}</text>
            <text x="512" y="128" fill="#6b6560" font-size="9" font-family="Helvetica" text-anchor="end">{{ $practice[count($practice) - 1]['label'] ?? '' }}</text>
        </svg>
    @endif

    @if(count($accuracy) > 1)
        @php
            $count = count($accuracy);
            $coords = [];
            foreach ($accuracy as $index => $row) {
                $x = 8 + ($index * (504 / max(1, $count - 1)));
                $y = 110 - (((int) ($row['accuracy'] ?? 0)) / 100 * 96);
                $coords[] = round($x, 1).','.round($y, 1);
            }
        @endphp
        <h2>Recitation match trend</h2>
        <svg xmlns="http://www.w3.org/2000/svg" width="520" height="150" viewBox="0 0 520 150" role="img" aria-label="Recitation match trend">
            <line x1="8" y1="110" x2="512" y2="110" stroke="#d2c8b9" stroke-width="1"></line>
            <polyline fill="none" stroke="#8b5e3c" stroke-width="2" points="{{ implode(' ', $coords) }}"></polyline>
            <text x="8" y="128" fill="#6b6560" font-size="9" font-family="Helvetica">{{ $accuracy[0]['date'] ?? '' }}</text>
            <text x="512" y="128" fill="#6b6560" font-size="9" font-family="Helvetica" text-anchor="end">{{ $accuracy[$count - 1]['date'] ?? '' }}</text>
        </svg>
    @endif

    @if($breakdownRows !== [])
        @php $breakdownTotal = max(1, array_sum(array_column($breakdownRows, 'value'))); @endphp
        <h2>Recitation assessment breakdown</h2>
        <svg xmlns="http://www.w3.org/2000/svg" width="520" height="36" viewBox="0 0 520 36" role="img" aria-label="Recitation assessment breakdown">
            @php $cursor = 8; @endphp
            @foreach($breakdownRows as $row)
                @php
                    $width = max(2, ($row['value'] / $breakdownTotal) * 504);
                @endphp
                <rect x="{{ $cursor }}" y="8" width="{{ $width }}" height="14" fill="{{ $row['color'] }}"></rect>
                @php $cursor += $width; @endphp
            @endforeach
        </svg>
        <p class="meta">
            @foreach($breakdownRows as $row)
                {{ $row['label'] }} {{ $row['value'] }}@if(! $loop->last) · @endif
            @endforeach
        </p>
    @endif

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