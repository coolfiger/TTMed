<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Short-lived phone capture sessions: a QR shown on a patient's file lets a phone add photos
 * of documents to that patient only. The token itself is never stored, only its SHA-256 hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        if ($s->hasColumn('patient_documents', 'capture_session_id')) {
            $s->table('patient_documents', function (Blueprint $t) {
                $t->dropIndex('patient_documents_capture_session_id_index');
                $t->dropColumn('capture_session_id');
            });
        }
        $s->dropIfExists('document_capture_sessions');

        $s->create('document_capture_sessions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('patient_id')->index();
            $t->unsignedBigInteger('created_by');
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('ended_at')->nullable();
            $t->unsignedSmallInteger('uploads_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
        });

        $s->table('patient_documents', function (Blueprint $t) {
            $t->unsignedBigInteger('capture_session_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('patient_documents', function (Blueprint $t) {
            $t->dropIndex('patient_documents_capture_session_id_index');
            $t->dropColumn('capture_session_id');
        });
        Schema::connection('tenant')->dropIfExists('document_capture_sessions');
    }
};
