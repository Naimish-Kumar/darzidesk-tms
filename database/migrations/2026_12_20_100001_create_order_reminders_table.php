<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per customer/owner message that was sent for an order (reminders and auto-send events),
 * so the hourly reminders:send run and the auto-send hooks never send the same thing twice.
 * appointment_id separates two trial appointments of one order (0 = not appointment based).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_reminders')) {
            return;
        }

        Schema::create('order_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->default(0);
            $table->unsignedBigInteger('appointment_id')->default(0);
            $table->unsignedBigInteger('parent_id')->default(0)->index();
            $table->string('type', 40);    // trial, delivery, overdue, order_confirmed, order_ready
            $table->string('channel', 20); // push, whatsapp, sms, in_app
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'appointment_id', 'type', 'channel'], 'order_reminders_unique_send');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_reminders');
    }
};
