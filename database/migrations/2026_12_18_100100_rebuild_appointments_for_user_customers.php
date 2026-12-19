<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * appointments.customer_id had a foreign key to customers.id, but every caller (shop app and
 * customer portal) stores users.id there, like orders and invoices do. The type/status enums also
 * rejected the portal's "pending" booking requests, and the portal's shop / service fields had no
 * columns. The table is rebuilt (portable across MySQL and SQLite, no doctrine/dbal needed) with:
 *  - customer_id: users.id, indexed, no foreign key
 *  - type / status: plain strings
 *  - tailor_id (shop owner user id) and service_type (free text from the portal)
 * Existing rows are copied as they are: the old FK only let through ids the app had sent as users.id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('appointments_rebuild');
        Schema::create('appointments_rebuild', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('tailor_id')->nullable();
            $table->date('appointment_date');
            $table->string('appointment_time')->nullable();
            $table->string('type', 50)->default('in_store_fitting');
            $table->string('service_type')->nullable();
            $table->string('status', 30)->default('scheduled');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->timestamps();
        });

        if (Schema::hasTable('appointments')) {
            DB::table('appointments')->orderBy('id')->chunk(500, function ($rows) {
                $copy = [];
                foreach ($rows as $row) {
                    $copy[] = [
                        'id' => $row->id,
                        'customer_id' => $row->customer_id,
                        'order_id' => $row->order_id,
                        'tailor_id' => $row->parent_id,
                        'appointment_date' => $row->appointment_date,
                        'appointment_time' => $row->appointment_time,
                        'type' => $row->type,
                        'service_type' => null,
                        'status' => $row->status,
                        'notes' => $row->notes,
                        'parent_id' => $row->parent_id,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ];
                }
                if ($copy) {
                    DB::table('appointments_rebuild')->insert($copy);
                }
            });
            Schema::drop('appointments');
        }

        Schema::rename('appointments_rebuild', 'appointments');
    }

    public function down(): void
    {
        // Columns are only widened/added; the old customers FK is not restored because the
        // stored ids are users.id values.
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['tailor_id', 'service_type']);
        });
    }
};
