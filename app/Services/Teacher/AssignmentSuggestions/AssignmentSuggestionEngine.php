<?php

namespace App\Services\Teacher\AssignmentSuggestions;

/**
 * Produces one next-assignment suggestion from already gathered signals.
 *
 * Implementations must not create, publish, or assign homework. A later AI
 * engine can replace the rule-based binding without changing the caller:
 * it receives the same signal array and returns the same shape, or null
 * when the evidence is too thin to suggest anything.
 */
interface AssignmentSuggestionEngine
{
    /**
     * @param  array<string, mixed>  $signals
     * @return array<string, mixed>|null
     */
    public function suggest(array $signals): ?array;
}
