<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Weekly progress — {{ $r['student_name'] ?? 'Student' }}</title>
    @include('reports.partials.pdf-styles')
</head>
<body>
@php
    use App\Support\ReportPdfText;
    $r = is_array($report ?? null) ? $report : [];
    $assignments = is_array($r['assignments'] ?? null) ? $r['assignments'] : null;
    $activity = is_array($r['activity'] ?? null) ? $r['activity'] : null;
    $attendance = is_array($r['attendance'] ?? null) ? $r['attendance'] : null;
    $feedback = is_array($r['feedback'] ?? null) ? $r['feedback'] : null;
    $wording = is_array($r['wording'] ?? null) ? $r['wording'] : null;
    $improve = is_array($r['improve'] ?? null) ? $r['improve'] : null;
    $homePractice = is_array($r['home_practice'] ?? null) ? $r['home_practice'] : null;
    $categories = is_array($r['categories'] ?? null) ? $r['categories'] : [];
    $performance = is_array($r['performance_engine'] ?? null) ? $r['performance_engine'] : [];
    $exams = is_array($performance['hifz_examinations'] ?? null) ? $performance['hifz_examinations'] : [];
    $coaching = is_array($performance['coaching'] ?? null) ? $performance['coaching'] : [];
    $categoryLabels = ['sabaq' => 'Sabaq', 'sabqi' => 'Sabqi', 'manzil' => 'Manzil', 'nazra' => 'Nazra', 'tajweed' => 'Tajweed', 'memorisation' => 'Memorisation'];
    $evidenceLabels = [
        'teacher_verified' => 'Teacher verified',
        'automated' => 'Automated (AI wording)',
        'unassessed' => 'Not assessed',
    ];
    $assignedHw = (int) ($assignments['assigned'] ?? 0);
    $completedHw = (int) ($assignments['completed'] ?? 0);
    $openHw = max(0, $assignedHw - $completedHw);
    $overdueHw = (int) ($assignments['overdue'] ?? 0);
    $practice = (int) ($activity['practice_rows'] ?? 0);
    $revision = (int) ($activity['revision_sessions'] ?? 0);
    $variant = (string) ($r['variant'] ?? 'parent');
    $title = $variant === 'teacher' ? 'Individual progress report' : 'Weekly learning report';
@endphp

    <header class="brand-bar">
        <p class="brand-wordmark">Mutqin</p>
        <p class="brand-tagline">{{ $title }} · {{ ucfirst((string) ($r['cadence'] ?? 'week')) }}</p>
    </header>

    <h1>{{ $r['student_name'] ?? 'Student' }}</h1>
    <p class="meta">
        {{ $r['period_label'] ?? '' }}
        @if(!empty($r['generated_label']))
            · {{ $r['generated_label'] }}
        @endif
    </p>

    @if(!empty($r['teacher_notes']))
        <div class="note">
            <strong>Teacher notes</strong><br>
            {!! ReportPdfText::markArabic($r['teacher_notes']) !!}
        </div>
    @endif

    @php
        $narrativeLines = is_array($r['narrative']['lines'] ?? null) ? $r['narrative']['lines'] : [];
    @endphp
    @if($narrativeLines !== [])
        <div class="note">
            <strong>Summary</strong>
            <ul class="bullet">
                @foreach($narrativeLines as $line)
                    <li>{!! ReportPdfText::markArabic((string) $line) !!}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($assignments || $activity || $attendance)
        <table class="kpis">
            <tr>
                @if($assignments)
                    <td><strong>{{ $completedHw }}/{{ max($assignedHw, 1) }}</strong><span>Homework done</span></td>
                    <td><strong>{{ $openHw }}</strong><span>Still open</span></td>
                @endif
                @if($activity)
                    <td><strong>{{ $practice }}</strong><span>Practice sessions</span></td>
                    <td><strong>{{ $revision }}</strong><span>Revision sessions</span></td>
                @endif
                @if($attendance && isset($attendance['rate_percent']))
                    <td><strong>{{ $attendance['rate_percent'] }}%</strong><span>Attendance</span></td>
                @endif
            </tr>
        </table>
    @endif

    @if($variant === 'teacher' && is_array($r['summary'] ?? null))
        @php $summary = $r['summary']; @endphp
        <h2>Recorded sessions</h2>
        <table class="grid">
            <tr>
                <th>Sessions</th>
                <th>Scored checks</th>
                <th>AI wording match</th>
                <th>Teacher Tajweed avg</th>
            </tr>
            <tr>
                <td>{{ (int) ($summary['sessions_recorded'] ?? 0) }}</td>
                <td>{{ (int) ($summary['scored_checks'] ?? 0) }}</td>
                <td>
                    @if(isset($summary['ai_word_match_average']))
                        {{ $summary['ai_word_match_average'] }}% <span class="pill pill--ai">Automated</span>
                    @else
                        —
                    @endif
                </td>
                <td>
                    @if(isset($summary['teacher_tajweed_average']))
                        {{ $summary['teacher_tajweed_average'] }} <span class="pill pill--teacher">Teacher verified</span>
                    @else
                        —
                    @endif
                </td>
            </tr>
        </table>
    @endif

    @if(is_array($attendance) && (!empty($attendance['plain']) || (int) ($attendance['total'] ?? 0) > 0))
        <h2>Attendance</h2>
        @if(!empty($attendance['plain']))
            <p class="meta">{!! ReportPdfText::markArabic((string) $attendance['plain']) !!}</p>
        @endif
        @if(is_array($attendance['counts'] ?? null))
            @php $counts = $attendance['counts']; @endphp
            <table class="grid">
                <tr>
                    @foreach(['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'] as $key => $label)
                        @if(isset($counts[$key]))
                            <th>{{ $label }}</th>
                        @endif
                    @endforeach
                </tr>
                <tr>
                    @foreach(['present', 'late', 'absent', 'excused'] as $key)
                        @if(isset($counts[$key]))
                            <td>{{ (int) $counts[$key] }}</td>
                        @endif
                    @endforeach
                </tr>
            </table>
        @endif
    @endif

    @if($assignments && ($assignedHw > 0 || $completedHw > 0 || !empty($assignments['items'])))
        <h2>Homework</h2>
        @if(!empty($assignments['plain']))
            <p>{!! ReportPdfText::markArabic((string) $assignments['plain']) !!}</p>
        @endif
        @if($assignedHw > 0 || $completedHw > 0 || $overdueHw > 0)
            <table class="homework-row">
                @if($completedHw > 0)
                    <tr><td>Finished</td><td>{{ $completedHw }}</td></tr>
                @endif
                @if($openHw > 0)
                    <tr><td>Still open</td><td>{{ $openHw }}</td></tr>
                @endif
                @if($overdueHw > 0)
                    <tr><td>Overdue</td><td>{{ $overdueHw }}</td></tr>
                @endif
            </table>
        @endif
        @if(!empty($assignments['items']) && is_array($assignments['items']))
            <ul class="clean">
                @foreach($assignments['items'] as $item)
                    <li>
                        {!! ReportPdfText::markArabic((string) ($item['label'] ?? '')) !!}
                        <span class="{{ !empty($item['overdue']) ? 'status-late' : 'status-done' }}">
                            {{ !empty($item['overdue']) ? 'Needs attention' : ucfirst(str_replace('_', ' ', (string) ($item['status'] ?? 'pending'))) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    @if($activity && ($practice > 0 || $revision > 0 || (int) ($activity['memorised_in_period'] ?? 0) > 0))
        <h2>Learning activity</h2>
        <table class="grid">
            <tr>
                <th>Practice sessions</th>
                <th>Revision sessions</th>
                <th>New ayahs memorised</th>
            </tr>
            <tr>
                <td>{{ $practice }}</td>
                <td>{{ $revision }}</td>
                <td>{{ (int) ($activity['memorised_in_period'] ?? 0) }}</td>
            </tr>
        </table>
    @endif

    @if($wording && (($wording['direction'] ?? 'insufficient') !== 'insufficient' || !empty($wording['plain'])))
        <h2>Practice wording checks <span class="pill pill--ai">Automated — not Tajweed</span></h2>
        @if(!empty($wording['plain']))
            <p>{!! ReportPdfText::markArabic((string) $wording['plain']) !!}</p>
        @endif
    @endif

    @if($categories !== [])
        <h2>Learning categories</h2>
        <table class="grid">
            <tr>
                <th>Category</th>
                <th>Done / set</th>
                <th>Evidence</th>
            </tr>
            @foreach($categoryLabels as $key => $label)
                @php
                    $row = $categories[$key] ?? [];
                    $assigned = (int) ($row['assigned'] ?? 0);
                    $completed = (int) ($row['completed'] ?? 0);
                    $evidence = (string) ($row['evidence'] ?? 'unassessed');
                @endphp
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ $assigned > 0 ? $completed.'/'.$assigned : '—' }}</td>
                    <td><span class="pill {{ $evidence === 'automated' ? 'pill--ai' : ($evidence === 'teacher_verified' ? 'pill--teacher' : '') }}">{{ $evidenceLabels[$evidence] ?? $evidence }}</span></td>
                </tr>
            @endforeach
        </table>
    @endif

    @if($exams !== [] || ((int) ($coaching['makharij_mark_count'] ?? 0) + (int) ($coaching['tajweed_mark_count'] ?? 0)) > 0)
        <h2>Assessment results <span class="pill pill--teacher">Teacher verified</span></h2>
        @if($exams !== [])
            <table class="grid">
                <tr>
                    <th>Examination</th>
                    <th>Completed</th>
                    <th>Submitted</th>
                </tr>
                @foreach(array_slice($exams, 0, 6) as $exam)
                    <tr>
                        <td>Hifz examination #{{ (int) ($exam['attempt_id'] ?? 0) }}</td>
                        <td>
                            @if(isset($exam['completion_percent']))
                                {{ $exam['completion_percent'] }}% ({{ (int) ($exam['completed_question_count'] ?? 0) }}/{{ (int) ($exam['question_count'] ?? 0) }})
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ ReportPdfText::formatDate($exam['submitted_at'] ?? null, '—') }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if((int) ($coaching['makharij_mark_count'] ?? 0) + (int) ($coaching['tajweed_mark_count'] ?? 0) > 0)
            <p class="meta">
                Published coaching marks this period:
                {{ (int) ($coaching['makharij_mark_count'] ?? 0) }} makharij,
                {{ (int) ($coaching['tajweed_mark_count'] ?? 0) }} tajweed.
            </p>
        @endif
    @endif

    @if(is_array($improve) && !empty($improve['items']))
        <h2>Teacher-confirmed practice areas</h2>
        @if(!empty($improve['plain']))
            <p class="meta">{!! ReportPdfText::markArabic((string) $improve['plain']) !!}</p>
        @endif
        <ul class="clean">
            @foreach($improve['items'] as $item)
                <li>
                    {!! ReportPdfText::markArabic((string) ($item['label'] ?? '')) !!}
                    @if(!empty($item['ai_wording_flag']))
                        <span class="pill pill--ai">Flagged by practice check only</span>
                    @else
                        <span class="pill pill--teacher">Teacher confirmed</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if(is_array($feedback) && !empty($feedback['notes']))
        <h2>Teacher feedback</h2>
        @foreach($feedback['notes'] as $note)
            <p>
                <strong>{{ e((string) ($note['teacher'] ?? 'Teacher')) }}</strong>
                @if(!empty($note['excerpt']))
                    wrote: “{!! ReportPdfText::markArabic((string) $note['excerpt']) !!}”
                @endif
            </p>
        @endforeach
    @endif

    @if(is_array($homePractice))
        <h2>Home practice</h2>
        @if(!empty($homePractice['plain']))
            <p>{!! ReportPdfText::markArabic((string) $homePractice['plain']) !!}</p>
        @endif
        @if(!empty($homePractice['items']) && is_array($homePractice['items']))
            <ul class="clean">
                @foreach($homePractice['items'] as $item)
                    <li>
                        <strong>{!! ReportPdfText::markArabic((string) ($item['label'] ?? '')) !!}</strong>
                        {!! ReportPdfText::markArabic((string) ($item['text'] ?? '')) !!}
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

  <h2>Needs attention</h2>
    @if(empty($r['attention']))
        <p class="meta">Nothing in the shared records is marked as needing extra attention.</p>
    @else
        <ul class="clean">
            @foreach($r['attention'] as $item)
                <li>{!! ReportPdfText::markArabic((string) ($item['label'] ?? '')) !!}</li>
            @endforeach
        </ul>
    @endif

    @if(!empty($r['sources']) && is_array($r['sources']))
        <h2>Evidence sources</h2>
        <p class="meta">Automatic wording checks are practice feedback only, not Tajweed grading. Teacher-verified marks and examinations are shown separately.</p>
        @foreach($r['sources'] as $source)
            <span class="pill">{{ $source['label'] ?? '' }}</span>
        @endforeach
    @endif

    <p class="footnote">
        Automatic wording match is practice feedback only, not Tajweed grading.
        Teacher Tajweed marks, examinations, and category evidence labelled “Teacher verified” come from educator review.
        Figures reflect records available for this period only.
    </p>
    <p class="footer">Mutqin — mutqin.ai</p>
</body>
</html>