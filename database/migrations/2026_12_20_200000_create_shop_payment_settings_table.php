<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-shop invoice collection settings (UPI collect + the shop's own Razorpay account).
 * Kept out of the generic `settings` table because its value column is varchar(255) (too short
 * for Crypt payloads) and settings() is cached and partly echoed to clients.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_payment_settings')) {
            return;
        }
        Schema::create('shop_payment_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->unique();
            $table->string('upi_id', 100)->nullable();
            $table->string('upi_payee_name', 100)->nullable();
            $table->string('razorpay_key_id', 100)->nullable();
            $table->text('razorpay_key_secret')->nullable();      // Crypt-encrypted
            $table->text('razorpay_webhook_secret')->nullable();  // Crypt-encrypted
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_payment_settings');
    }
};
