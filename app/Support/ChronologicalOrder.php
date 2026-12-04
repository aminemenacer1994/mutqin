<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/** Shared deterministic ordering primitives for chronological feeds. */
final class ChronologicalOrder
{
    public static function apply(
        Builder|Relation $query,
        string $timestamp = 'created_at',
        string $key = 'id',
        string $direction = 'desc',
    ): Builder|Relation {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return $query
            ->orderBy($timestamp, $direction)
            ->orderBy($key, $direction);
    }

    /** Apply the strict cursor boundary matching apply(). */
    public static function after(
        Builder|Relation $query,
        Carbon|string $timestampValue,
        int|string $keyValue,
        string $timestamp = 'created_at',
        string $key = 'id',
        string $direction = 'desc',
    ): Builder|Relation {
        $operator = strtolower($direction) === 'asc' ? '>' : '<';
        $timestampValue = $timestampValue instanceof Carbon
            ? $timestampValue
            : Carbon::parse($timestampValue);

        return $query->where(function (Builder $boundary) use ($timestamp, $key, $operator, $timestampValue, $keyValue) {
            $boundary->where($timestamp, $operator, $timestampValue)
                ->orWhere(function (Builder $sameTimestamp) use ($timestamp, $key, $operator, $timestampValue, $keyValue) {
                    $sameTimestamp->where($timestamp, $timestampValue)
                        ->where($key, $operator, $keyValue);
                });
        });
    }
}
