<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photos attached to orders, measurements and customers (fabric, reference, fitting, finished...).
 * Files live on the non-public "private" disk and are served through signed, short-lived URLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media')) {
            return;
        }

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->index();
            $table->string('attachable_type', 100);
            $table->unsignedBigInteger('attachable_id');
            $table->string('kind', 20)->default('reference');
            $table->string('caption', 255)->nullable();
            $table->string('disk', 30)->default('private');
            $table->string('path', 255);
            $table->string('thumb_path', 255)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id'], 'media_attachable_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
