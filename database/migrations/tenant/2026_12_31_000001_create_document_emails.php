<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every email that carries patient information: what was sent, to whom, by whom, and whether
 * it went. Documents are sent as PDF attachments; nothing about the patient goes in a link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('document_emails', function (Blueprint $t) {
            $t->id();
            $t->string('document_type', 40);           // invoice, prescription, lab_report, imaging_report, instructions, visit_summary
            $t->unsignedBigInteger('document_id')->nullable();
            $t->unsignedBigInteger('patient_id')->nullable()->index();
            $t->unsignedBigInteger('encounter_id')->nullable()->index();
            $t->string('recipient', 150);
            $t->string('subject', 200);
            $t->json('attachments')->nullable();        // file names sent
            $t->string('trigger', 20)->default('manual'); // manual, checkout
            $t->string('status', 10);                  // sent, failed
            $t->string('error', 500)->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['document_type', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('document_emails');
    }
};
