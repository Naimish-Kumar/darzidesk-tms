<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GST (India) support:
 *  - users (shop owner = business details): gstin, state_code
 *  - customers (customer profile): gstin, state_code
 *  - cloth_types: hsn_sac
 *  - invoice_items: hsn_sac, gst_rate (snapshots; free-text/POS lines have no cloth type)
 *  - invoices: snapshot of the GST split so historical invoices never change
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'gstin')) {
                $table->string('gstin', 15)->nullable();
            }
            if (!Schema::hasColumn('users', 'state_code')) {
                $table->string('state_code', 2)->nullable();
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'gstin')) {
                $table->string('gstin', 15)->nullable();
            }
            if (!Schema::hasColumn('customers', 'state_code')) {
                $table->string('state_code', 2)->nullable();
            }
        });

        Schema::table('cloth_types', function (Blueprint $table) {
            if (!Schema::hasColumn('cloth_types', 'hsn_sac')) {
                $table->string('hsn_sac', 8)->nullable();
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_items', 'hsn_sac')) {
                $table->string('hsn_sac', 8)->nullable();
            }
            if (!Schema::hasColumn('invoice_items', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable();
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'supplier_gstin')) {
                $table->string('supplier_gstin', 15)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'customer_gstin')) {
                $table->string('customer_gstin', 15)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'place_of_supply')) {
                $table->string('place_of_supply', 2)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'taxable_value')) {
                $table->decimal('taxable_value', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'cgst')) {
                $table->decimal('cgst', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'sgst')) {
                $table->decimal('sgst', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('invoices', 'igst')) {
                $table->decimal('igst', 12, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        $drop = [
            'users' => ['gstin', 'state_code'],
            'customers' => ['gstin', 'state_code'],
            'cloth_types' => ['hsn_sac'],
            'invoice_items' => ['hsn_sac', 'gst_rate'],
            'invoices' => ['supplier_gstin', 'customer_gstin', 'place_of_supply', 'taxable_value', 'cgst', 'sgst', 'igst'],
        ];
        foreach ($drop as $tableName => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, function (Blueprint $table) use ($column) {
                        $table->dropColumn($column);
                    });
                }
            }
        }
    }
};
