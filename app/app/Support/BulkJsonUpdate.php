<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Set one json column on many rows in a single UPDATE, for loops that would
 * otherwise save each model on its own (Sentry's N+1 detector flags those).
 *
 * A plain UPDATE rather than an upsert: a row deleted since the caller loaded
 * it stays deleted instead of being re-inserted. Model events do not fire.
 */
class BulkJsonUpdate
{
    /** Three bindings per row; keeps every statement well under driver limits. */
    private const CHUNK = 500;

    /**
     * @param  array<int, string>  $values  encoded JSON keyed by row id
     */
    public static function run(string $table, string $column, array $values, CarbonInterface $updatedAt): int
    {
        $updated = 0;

        foreach (array_chunk($values, self::CHUNK, true) as $chunk) {
            $updated += self::update($table, $column, $chunk, $updatedAt);
        }

        return $updated;
    }

    /**
     * @param  array<int, string>  $values
     */
    private static function update(string $table, string $column, array $values, CarbonInterface $updatedAt): int
    {
        // Postgres will not assign a text parameter to a json column without a
        // cast, and SQLite's CAST(... AS json) would coerce the text to a number.
        $value = DB::connection()->getDriverName() === 'pgsql' ? 'cast(? as json)' : '?';

        $grammar = DB::connection()->getQueryGrammar();
        $cases = implode(' ', array_fill(0, count($values), "when ? then {$value}"));
        $ids = implode(', ', array_fill(0, count($values), '?'));

        $bindings = [];

        foreach ($values as $id => $json) {
            $bindings[] = $id;
            $bindings[] = $json;
        }

        return DB::update(
            sprintf(
                'update %s set %s = case %s %s end, %s = ? where %s in (%s)',
                $grammar->wrapTable($table),
                $grammar->wrap($column),
                $grammar->wrap('id'),
                $cases,
                $grammar->wrap('updated_at'),
                $grammar->wrap('id'),
                $ids,
            ),
            [...$bindings, $updatedAt, ...array_keys($values)],
        );
    }
}
