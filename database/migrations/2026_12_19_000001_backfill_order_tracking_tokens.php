<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public order tracking now matches ONLY orders.tracking_token (no order_id/id fallback),
 * so every existing order needs one. Same format as new orders (UUID v4).
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'tracking_token')) {
            return;
        }

        DB::table('orders')
            ->where(function ($q) {
                $q->whereNull('tracking_token')->orWhere('tracking_token', '');
            })
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($orders) {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->update([
                        'tracking_token' => (string) Str::uuid(),
                    ]);
                }
            });
    }

    public function down()
    {
        // Tokens are random and harmless to keep; nothing to roll back.
    }
};
