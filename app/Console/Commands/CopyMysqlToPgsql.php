<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Copies every row of the legacy MySQL database into the (already migrated)
 * PostgreSQL database. Re-runnable: target tables are truncated first.
 *
 *   php artisan migrate:fresh --force
 *   php artisan db:copy-mysql-to-pgsql
 */
class CopyMysqlToPgsql extends Command
{
    protected $signature = 'db:copy-mysql-to-pgsql
        {--source=mysql_source : MySQL connection to read from}
        {--target=pgsql : PostgreSQL connection to write to}
        {--skip=migrations,cache,cache_locks : Comma-separated tables not to copy}
        {--chunk=500 : Rows per insert batch}';

    protected $description = 'Copy all data from the legacy MySQL database into PostgreSQL';

    public function handle(): int
    {
        $source = DB::connection($this->option('source'));
        $target = DB::connection($this->option('target'));
        $skip = array_filter(array_map('trim', explode(',', $this->option('skip'))));

        $sourceTables = array_map(fn ($r) => array_values((array) $r)[0], $source->select('SHOW TABLES'));
        $targetTables = $this->orderedTargetTables($target);

        $missing = array_diff($sourceTables, $targetTables, $skip);
        if ($missing) {
            $this->error('Tables missing in target (run migrations first?): '.implode(', ', $missing));

            return self::FAILURE;
        }

        $tables = array_values(array_filter($targetTables, fn ($t) => in_array($t, $sourceTables) && ! in_array($t, $skip)));

        // Validate columns before touching anything.
        $columns = [];
        foreach ($tables as $table) {
            $sourceCols = array_map(fn ($c) => $c->Field, $source->select("SHOW COLUMNS FROM `{$table}`"));
            $targetCols = $this->targetColumns($target, $table);
            $dropped = array_diff($sourceCols, array_keys($targetCols));
            if ($dropped) {
                $this->error("{$table}: source columns missing in target: ".implode(', ', $dropped));

                return self::FAILURE;
            }
            $columns[$table] = array_intersect_key($targetCols, array_flip($sourceCols));
        }

        $target->transaction(function () use ($source, $target, $tables, $columns) {
            $target->statement('TRUNCATE '.implode(', ', array_map(fn ($t) => '"'.$t.'"', $tables)).' RESTART IDENTITY CASCADE');

            foreach ($tables as $table) {
                $cols = $columns[$table];
                $orderBy = array_key_exists('id', $cols) ? 'id' : array_key_first($cols);
                $copied = 0;

                $source->table($table)->select(array_keys($cols))->orderBy($orderBy)
                    ->chunk((int) $this->option('chunk'), function ($rows) use ($target, $table, $cols, &$copied) {
                        $target->table($table)->insert(
                            $rows->map(fn ($row) => $this->convertRow((array) $row, $cols))->all()
                        );
                        $copied += $rows->count();
                    });

                if (array_key_exists('id', $cols) && $target->selectOne("SELECT pg_get_serial_sequence(?, 'id') AS seq", [$table])->seq) {
                    $target->statement("SELECT setval(pg_get_serial_sequence(?, 'id'), COALESCE((SELECT MAX(id) FROM \"{$table}\"), 0) + 1, false)", [$table]);
                }

                $this->line(sprintf('  %-24s %6d rows', $table, $copied));
            }
        });

        // Verify.
        $ok = true;
        foreach ($tables as $table) {
            $s = $source->table($table)->count();
            $t = $target->table($table)->count();
            if ($s !== $t) {
                $ok = false;
                $this->error("{$table}: source {$s} != target {$t}");
            }
        }

        $ok ? $this->info('Copy complete, row counts match.') : $this->error('Row count mismatch.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Target tables ordered so referenced tables come before referencing ones. */
    private function orderedTargetTables($target): array
    {
        $tables = array_map(fn ($r) => $r->tablename, $target->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"));

        $deps = array_fill_keys($tables, []);
        foreach ($target->select("
            SELECT tc.table_name AS child, ccu.table_name AS parent
            FROM information_schema.table_constraints tc
            JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_schema = 'public'
        ") as $fk) {
            if ($fk->child !== $fk->parent) {
                $deps[$fk->child][] = $fk->parent;
            }
        }

        $ordered = [];
        $visit = function ($t) use (&$visit, &$ordered, $deps) {
            if (in_array($t, $ordered)) {
                return;
            }
            foreach ($deps[$t] ?? [] as $parent) {
                $visit($parent);
            }
            $ordered[] = $t;
        };
        array_walk($tables, fn ($t) => $visit($t));

        return $ordered;
    }

    /** @return array<string, object> column name => {data_type, is_nullable} */
    private function targetColumns($target, string $table): array
    {
        $cols = [];
        foreach ($target->select('SELECT column_name, data_type, is_nullable FROM information_schema.columns WHERE table_schema = ? AND table_name = ?', ['public', $table]) as $c) {
            $cols[$c->column_name] = $c;
        }

        return $cols;
    }

    private function convertRow(array $row, array $cols): array
    {
        foreach ($row as $name => $value) {
            if ($value === null) {
                continue;
            }
            $type = $cols[$name]->data_type;

            if ($type === 'boolean') {
                $row[$name] = (bool) $value;
            } elseif (str_starts_with($type, 'timestamp') || $type === 'date') {
                // MySQL zero dates are invalid in PostgreSQL.
                if (str_starts_with((string) $value, '0000-00-00')) {
                    $row[$name] = $cols[$name]->is_nullable === 'YES' ? null : '1970-01-01 00:00:00';
                }
            } elseif (is_string($value) && str_contains($value, "\0") && $type !== 'bytea') {
                // PostgreSQL text cannot hold NUL bytes.
                $row[$name] = str_replace("\0", '', $value);
            }
        }

        return $row;
    }
}
