<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-shop piece-rate card: what a worker earns per piece for a cloth type and/or production stage.
 * NULL cloth_type_id / stage_id act as wildcards (the most specific match wins).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('piece_rates')) {
            return;
        }

        Schema::create('piece_rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->index();
            $table->unsignedBigInteger('cloth_type_id')->nullable();
            $table->unsignedBigInteger('stage_id')->nullable();
            $table->decimal('rate', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['parent_id', 'cloth_type_id', 'stage_id'], 'piece_rates_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('piece_rates');
    }
};
