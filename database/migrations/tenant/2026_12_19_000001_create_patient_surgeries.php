<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Past surgeries as a list (procedure, year, hospital), alongside the older free-text surgical history. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('tenant')->hasTable('patient_surgeries')) return;
        Schema::connection('tenant')->create('patient_surgeries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('patient_id')->index();
            $t->string('procedure_name', 200);
            $t->unsignedSmallInteger('surgery_year')->nullable();
            $t->string('hospital', 150)->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('encounter_id')->nullable();
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
            $t->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('patient_surgeries');
    }
};
