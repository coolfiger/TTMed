<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('scribe_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // recording: audio captured in the browser; text: doctor dictated/pasted a transcript
            $table->string('mode', 20)->default('recording');
            // consented → uploaded → transcribing → drafting → drafted | failed | discarded | applied
            $table->string('status', 20)->default('consented');
            $table->string('consent_method', 30)->default('verbal');
            $table->timestamp('consent_at');
            $table->foreignId('consent_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stt_provider', 30)->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedInteger('audio_seconds')->nullable();
            $table->string('audio_path', 500)->nullable();   // private disk; deleted after transcription
            $table->timestamp('audio_deleted_at')->nullable();
            $table->longText('transcript')->nullable();
            $table->json('draft')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('drafted_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('purged_at')->nullable();      // transcript/draft removed by retention policy
            $table->timestamps();

            $table->index(['encounter_id', 'status']);
        });

        Schema::connection('tenant')->table('consultation_notes', function (Blueprint $table) {
            $table->unsignedBigInteger('ai_scribe_session_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('consultation_notes', function (Blueprint $table) {
            $table->dropColumn('ai_scribe_session_id');
        });
        Schema::connection('tenant')->dropIfExists('scribe_sessions');
    }
};
