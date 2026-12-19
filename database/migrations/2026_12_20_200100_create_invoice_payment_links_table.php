<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoice_payment_links')) {
            return;
        }
        Schema::create('invoice_payment_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('provider', 30)->default('razorpay');
            $table->string('provider_link_id', 100)->nullable();
            $table->string('reference_id', 64)->nullable();
            $table->string('short_url')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('currency', 3)->default('INR');
            $table->string('status', 30)->default('created');
            $table->string('provider_payment_id', 100)->nullable();
            $table->decimal('amount_paid', 12, 2)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_link_id']);
            $table->unique('reference_id');
            $table->index(['parent_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payment_links');
    }
};
