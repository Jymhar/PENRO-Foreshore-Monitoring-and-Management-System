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
        Schema::create('sync_operations', function (Blueprint $table) {
            $table->id();
            $table->string('operation_id', 64)->unique();
            $table->foreignId('device_id')->constrained('registered_devices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 40);
            $table->string('operation', 30);
            $table->string('public_id', 32)->nullable()->index();
            $table->foreignId('application_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 20);
            $table->json('response')->nullable();

            $table->timestamps();

            $table->index(['device_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_operations');
    }
};
