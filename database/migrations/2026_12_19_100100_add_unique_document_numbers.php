<?php

use App\Support\IndexInspector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * One order number / invoice number per shop: UNIQUE (parent_id, order_id) and (parent_id, invoice_id).
 * Existing data is never renumbered: when duplicates already exist the unique index is skipped and a
 * warning with the number of duplicated pairs is logged and printed. Fix the data, then re-run
 * (roll back this migration and migrate again) to add the index.
 */
return new class extends Migration
{
    /** [table, number column, index name] */
    private const UNIQUES = [
        ['orders', 'order_id', 'orders_parent_id_order_id_unique'],
        ['invoices', 'invoice_id', 'invoices_parent_id_invoice_id_unique'],
    ];

    public function up(): void
    {
        foreach (self::UNIQUES as [$table, $column, $name]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'parent_id') || !Schema::hasColumn($table, $column)) {
                continue;
            }
            if (IndexInspector::hasIndex($table, $name)) {
                continue;
            }

            $duplicates = DB::table($table)
                ->select('parent_id', $column)
                ->whereNotNull('parent_id')
                ->whereNotNull($column)
                ->groupBy('parent_id', $column)
                ->havingRaw('COUNT(*) > 1')
                ->get()
                ->count();

            if ($duplicates > 0) {
                $message = "Skipped unique index {$name}: {$duplicates} duplicated (parent_id, {$column}) pair(s) exist in {$table}. "
                    . 'Renumber them, then roll back and re-run this migration.';
                Log::warning($message);
                if (!app()->runningUnitTests()) {
                    echo "WARNING: {$message}" . PHP_EOL;
                }
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $name) {
                $blueprint->unique(['parent_id', $column], $name);
            });
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUES as [$table, , $name]) {
            if (Schema::hasTable($table) && IndexInspector::hasIndex($table, $name)) {
                Schema::table($table, function (Blueprint $blueprint) use ($name) {
                    $blueprint->dropUnique($name);
                });
            }
        }
    }
};
