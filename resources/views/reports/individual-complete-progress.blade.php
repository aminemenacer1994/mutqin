<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $report['title'] ?? 'Complete progress' }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
@php
    $r = is_array($report ?? null) ? $report : [];
    $sections = is_array($r['sections'] ?? null) ? $r['sections'] : [];
    $memorisation = is_array($sections['memorisation'] ?? null) ? $sections['memorisation'] : [];
    $revision = is_array($sections['revision'] ?? null) ? $sections['revision'] : [];
    $ai = is_array($sections['ai'] ?? null) ? $sections['ai'] : [];
    $weak = is_array($sections['weak'] ?? null) ? $sections['weak'] : [];
    $weakItems = is_array($weak['items'] ?? null) ? $weak['items'] : [];
    $surahs = is_array($memorisation['surahs'] ?? null) ? $memorisation['surahs'] : [];
@endphp
    <header class="brand-bar">
        <p class="brand-wordmark">Mutqin</p>
        <p class="brand-tagline">{{ $r['title'] ?? 'Complete progress' }}</p>
    </header>

    <h1>{{ $r['learner_name'] ?? 'Learner' }}</h1>
    <p class="meta">{{ $r['period_label'] ?? '' }} · {{ $r['generated_label'] ?? '' }}</p>

    <table class="kpis">
        <tr>
            <td><strong>{{ $memorisation['confirmed'] ?? 0 }}</strong><span>Confirmed ayahs</span></td>
            <td><strong>{{ $revision['unique_ayahs'] ?? 0 }}</strong><span>Revised ayahs</span></td>
            <td><strong>{{ isset($ai['average']) ? $ai['average'].'%' : '—' }}</strong><span>Wording match</span></td>
        </tr>
    </table>

    @if($surahs !== [])
        <h2>Surah progress</h2>
        <table>
            <tr>
                <th>Surah</th>
                <th>Memorised</th>
                <th>Total</th>
            </tr>
            @foreach(array_slice($surahs, 0, 12) as $surah)
                <tr>
                    <td>{{ $surah['surah_name'] ?? '' }}</td>
                    <td>{{ $surah['memorised'] ?? 0 }}</td>
                    <td>{{ $surah['total'] ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if($weakItems !== [])
        <h2>Weak areas</h2>
        <ul class="bullet">
            @foreach(array_slice($weakItems, 0, 10) as $item)
                <li>{{ $item['label'] ?? '' }} — {{ $item['status'] ?? '' }} ({{ $item['flagged_checks'] ?? 0 }} checks)</li>
            @endforeach
        </ul>
    @endif

    <div class="note">
        <strong>Note</strong><br>
        {{ $r['disclaimer'] ?? '' }}
    </div>
</body>
</html>