<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Register reconciliations are per shop: without parent_id one shop's close-out
     * overwrote another's for the same date.
     */
    public function up()
    {
        if (!Schema::hasColumn('register_reconciliations', 'parent_id')) {
            Schema::table('register_reconciliations', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_id')->nullable()->after('id');
                $table->index(['parent_id', 'reconciliation_date']);
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('register_reconciliations', 'parent_id')) {
            Schema::table('register_reconciliations', function (Blueprint $table) {
                $table->dropIndex(['parent_id', 'reconciliation_date']);
                $table->dropColumn('parent_id');
            });
        }
    }
};
