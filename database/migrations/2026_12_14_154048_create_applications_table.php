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
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();

            $table->string('application_number', 100)->index();
            $table->string('application_type', 20)->nullable()->index();
            $table->string('actual_use', 255)->nullable();
            $table->string('actual_occupant', 255)->nullable()->index();
            $table->decimal('total_land_area', 12, 2)->nullable();

            $table->foreignId('barangay_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cenro_id')->nullable()->constrained()->restrictOnDelete();

            $table->date('date_of_application')->nullable()->index();
            $table->date('date_received_by_penro')->nullable();
            $table->date('date_released_by_penro')->nullable();
            $table->date('date_received_by_ro')->nullable();
            $table->date('date_approved_appraisal')->nullable()->index();

            $table->string('approved_provisional_permit', 255)->nullable();
            $table->string('provisional_permit_number', 100)->nullable();
            $table->decimal('annual_rental', 14, 2)->nullable();

            $table->foreignId('application_status_id')->constrained()->restrictOnDelete();
            $table->text('remarks')->nullable();

            $table->unsignedSmallInteger('source_year')->nullable()->index();
            $table->string('source_sheet', 50)->nullable();
            $table->unsignedInteger('source_row')->nullable();

            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
