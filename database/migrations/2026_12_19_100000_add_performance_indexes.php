<?php

use App\Support\IndexInspector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plain (non-unique) indexes for the columns every shop-scoped list filters on.
 * Each index is skipped when the table/column is missing, when an index with the same name exists,
 * or when another index already starts with the same column (e.g. a unique or foreign-key index).
 */
return new class extends Migration
{
    /** [table, column, index name] */
    private function indexes(): array
    {
        $list = [];
        foreach ([
            'orders', 'invoices', 'invoice_items', 'invoice_payments', 'users', 'customers', 'measurements',
            'expenses', 'materials', 'notifications', 'production_assignments', 'appointments',
        ] as $table) {
            $list[] = [$table, 'parent_id', "{$table}_parent_id_index"];
        }
        foreach (['orders', 'invoices', 'appointments'] as $table) {
            $list[] = [$table, 'customer_id', "{$table}_customer_id_index"];
        }

        return array_merge($list, [
            ['users', 'type', 'users_type_index'],
            ['orders', 'status', 'orders_status_index'],
            ['orders', 'tracking_token', 'orders_tracking_token_index'],
            ['invoice_items', 'invoice_id', 'invoice_items_invoice_id_index'],
            ['invoice_payments', 'invoice_id', 'invoice_payments_invoice_id_index'],
            ['invoice_payments', 'transaction_id', 'invoice_payments_transaction_id_index'],
            ['package_transactions', 'transaction_id', 'package_transactions_transaction_id_index'],
        ]);
    }

    public function up(): void
    {
        foreach ($this->indexes() as [$table, $column, $name]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }
            if (IndexInspector::hasIndex($table, $name) || IndexInspector::isCovered($table, [$column])) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($column, $name) {
                $blueprint->index($column, $name);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as [$table, $column, $name]) {
            if (Schema::hasTable($table) && IndexInspector::hasIndex($table, $name)) {
                Schema::table($table, function (Blueprint $blueprint) use ($name) {
                    $blueprint->dropIndex($name);
                });
            }
        }
    }
};
