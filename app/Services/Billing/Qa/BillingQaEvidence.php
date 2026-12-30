<?php

namespace App\Services\Billing\Qa;

use Illuminate\Support\Facades\File;

class BillingQaEvidence
{
    /**
     * @param  array<string, mixed>  $manifest
     */
    public function directory(string $runId): string
    {
        $dir = rtrim((string) config('billing_qa.evidence_root'), '/').'/'.$this->safe($runId);
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public function writeManifest(string $runId, array $manifest): void
    {
        $this->put($runId, 'manifest.json', $this->redact($manifest));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function journal(string $runId, array $entry): void
    {
        $path = $this->directory($runId).'/journal.jsonl';
        File::append($path, json_encode($this->redact($entry), JSON_UNESCAPED_SLASHES).PHP_EOL);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function writeReport(string $runId, array $report): void
    {
        $safe = $this->redact($report);
        $this->put($runId, 'report.json', $safe);
        File::put($this->directory($runId).'/report.md', $this->markdown($safe));
        File::put($this->directory($runId).'/junit.xml', $this->junit($safe));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function put(string $runId, string $name, array $payload): void
    {
        File::put(
            $this->directory($runId).'/'.$name,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function redact(array $payload): array
    {
        $encoded = json_encode($payload);
        $encoded = preg_replace('/sk_(live|test)_[A-Za-z0-9]+/', 'sk_$1_[redacted]', (string) $encoded) ?? '';
        $encoded = preg_replace('/pk_(live|test)_[A-Za-z0-9]+/', 'pk_$1_[redacted]', $encoded) ?? '';
        $encoded = preg_replace('/whsec_[A-Za-z0-9]+/', 'whsec_[redacted]', $encoded) ?? '';
        $encoded = preg_replace('/\b(?:\d[ -]*?){13,19}\b/', '[card-redacted]', $encoded) ?? '';
        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function markdown(array $report): string
    {
        $lines = [
            '# Billing QA evidence',
            '',
            '- Run: '.($report['run_id'] ?? ''),
            '- Mode: '.($report['mode'] ?? ''),
            '- Environment: '.($report['environment'] ?? ''),
            '- Commit: '.($report['commit'] ?? ''),
            '- Policy: '.($report['policy_revision'] ?? ''),
            '- Verdict: '.($report['verdict'] ?? ''),
            '',
            'Required blocked or unexercised cases prohibit a blanket all-passed claim.',
            '',
            '| Case | Status | Notes |',
            '| --- | --- | --- |',
        ];

        foreach ($report['cases'] ?? [] as $case) {
            $lines[] = '| '.($case['id'] ?? '').' | '.($case['status'] ?? '').' | '.str_replace('|', '/', (string) ($case['notes'] ?? '')).' |';
        }

        $lines[] = '';
        $lines[] = '## Missing features';
        foreach ($report['missing_features'] ?? [] as $feature) {
            $lines[] = '- '.$feature;
        }
        $lines[] = '';
        $lines[] = '## Pending approvals';
        foreach ($report['pending_approvals'] ?? [] as $item) {
            $lines[] = '- '.$item;
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function junit(array $report): string
    {
        $cases = $report['cases'] ?? [];
        $failures = 0;
        $skipped = 0;
        $body = '';
        foreach ($cases as $case) {
            $status = (string) ($case['status'] ?? '');
            $id = htmlspecialchars((string) ($case['id'] ?? 'case'), ENT_XML1);
            $notes = htmlspecialchars((string) ($case['notes'] ?? ''), ENT_XML1);
            $body .= '    <testcase name="'.$id.'">'."\n";
            if ($status === 'FAIL') {
                $failures++;
                $body .= '      <failure message="'.$notes.'"/>'."\n";
            } elseif (in_array($status, ['BLOCKED', 'NOT EXERCISED', 'NOT IMPLEMENTED'], true)) {
                $skipped++;
                $body .= '      <skipped message="'.$status.': '.$notes.'"/>'."\n";
            }
            $body .= '    </testcase>'."\n";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<testsuite name="billing-qa" tests="'.count($cases).'" failures="'.$failures.'" skipped="'.$skipped.'">'."\n"
            .$body
            .'</testsuite>'."\n";
    }

    private function safe(string $runId): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $runId) ?: 'run';
    }
}
