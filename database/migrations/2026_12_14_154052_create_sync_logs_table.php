<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();

            $table->foreignId('device_id')->constrained('registered_devices')->cascadeOnDelete();
            $table->string('direction', 10);
            $table->string('status', 20);
            $table->unsignedInteger('records_pushed')->default(0);
            $table->unsignedInteger('records_pulled')->default(0);
            $table->unsignedInteger('conflicts')->default(0);
            $table->text('error_message')->nullable();

            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->timestamps();

            $table->index(['device_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
    }
};
