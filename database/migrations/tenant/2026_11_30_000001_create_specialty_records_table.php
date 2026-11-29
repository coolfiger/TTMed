<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('users', function (Blueprint $table) {
            // Keys of the specialty modules (app/Specialties) enabled for this doctor.
            $table->json('specialty_modules')->nullable()->after('pediatric_module_enabled');
        });

        Schema::connection('tenant')->create('specialty_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id');
            $table->unsignedBigInteger('encounter_id')->nullable();
            $table->string('module_key', 60);
            $table->string('form_key', 60);
            $table->unsignedSmallInteger('form_version')->default(1);
            $table->json('data');
            $table->json('computed')->nullable();      // calculated scores at time of saving
            $table->string('summary', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft | signed | amended
            $table->unsignedBigInteger('attending_doctor_id'); // users.id of the attending doctor
            $table->unsignedBigInteger('recorded_by');         // users.id who entered the data
            $table->timestamp('recorded_at');
            $table->unsignedBigInteger('signed_by')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('content_hash', 64)->nullable();     // sha256 of data at signing
            $table->unsignedBigInteger('amends_record_id')->nullable();
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->string('amendment_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'module_key', 'recorded_at']);
            $table->index('encounter_id');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('specialty_records');
        Schema::connection('tenant')->table('users', function (Blueprint $table) {
            $table->dropColumn('specialty_modules');
        });
    }
};
