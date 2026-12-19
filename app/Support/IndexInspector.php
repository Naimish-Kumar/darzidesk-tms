<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index introspection that works on MySQL and SQLite without doctrine/dbal (not installed).
 */
class IndexInspector
{
    /**
     * Indexes of a table: [index_name => [column, ...]] (columns in index order).
     */
    public static function indexes(string $table): array
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();
        $prefixed = $connection->getTablePrefix() . $table;
        $result = [];

        if ($driver === 'sqlite') {
            foreach (DB::select("PRAGMA index_list(\"{$prefixed}\")") as $index) {
                $name = $index->name;
                $columns = [];
                foreach (DB::select("PRAGMA index_info(\"{$name}\")") as $column) {
                    $columns[(int) $column->seqno] = $column->name;
                }
                ksort($columns);
                $result[$name] = array_values($columns);
            }

            return $result;
        }

        if ($driver === 'mysql') {
            $rows = DB::select(
                'SELECT INDEX_NAME AS index_name, COLUMN_NAME AS column_name FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
                [$prefixed]
            );
            foreach ($rows as $row) {
                $result[$row->index_name][] = $row->column_name;
            }

            return $result;
        }

        if ($driver === 'pgsql') {
            $rows = DB::select(
                'SELECT i.relname AS index_name, a.attname AS column_name
                 FROM pg_class t JOIN pg_index ix ON t.oid = ix.indrelid
                 JOIN pg_class i ON i.oid = ix.indexrelid
                 JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(ix.indkey)
                 WHERE t.relname = ?',
                [$prefixed]
            );
            foreach ($rows as $row) {
                $result[$row->index_name][] = $row->column_name;
            }
        }

        return $result;
    }

    public static function hasIndex(string $table, string $name): bool
    {
        return array_key_exists($name, static::indexes($table));
    }

    /** True when some index already starts with exactly these columns (so a new one would be redundant). */
    public static function isCovered(string $table, array $columns): bool
    {
        foreach (static::indexes($table) as $indexColumns) {
            if (array_slice($indexColumns, 0, count($columns)) === array_values($columns)) {
                return true;
            }
        }

        return false;
    }
}
