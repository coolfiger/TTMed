<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('pediatric_milestones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id');
            $table->unsignedBigInteger('encounter_id')->nullable();
            $table->unsignedBigInteger('recorded_by');
            $table->unsignedTinyInteger('age_months')->nullable();
            $table->text('gross_motor')->nullable();
            $table->text('fine_motor')->nullable();
            $table->text('language_communication')->nullable();
            $table->text('social_emotional')->nullable();
            $table->boolean('developmental_concerns')->default(false);
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('pediatric_milestones');
    }
};
