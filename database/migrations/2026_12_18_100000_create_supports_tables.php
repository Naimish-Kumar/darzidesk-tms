<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support tickets (App\Models\Support / SupportReply, Api\SupportController) never had a migration.
 * Guarded with hasTable so installs that created the tables by hand are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('supports')) {
            Schema::create('supports', function (Blueprint $table) {
                $table->id();
                $table->string('subject');
                $table->unsignedBigInteger('assign_user')->nullable();
                $table->string('priority')->default('medium');
                $table->string('status')->default('pending');
                $table->string('attachment')->nullable();
                $table->unsignedBigInteger('created_id')->nullable();
                $table->unsignedBigInteger('parent_id')->default(0)->index();
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('support_replies')) {
            Schema::create('support_replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('support_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_replies');
        Schema::dropIfExists('supports');
    }
};
