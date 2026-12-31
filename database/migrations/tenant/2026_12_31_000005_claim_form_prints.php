<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each insurer can be linked to a claim form in TTMed's library, and every claim form a centre
 * prints is kept: the exact values printed, which revision of the form, who printed it and the PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->table('insurance_providers', function (Blueprint $t) {
            $t->unsignedBigInteger('claim_form_id')->nullable();   // claim_forms.id in the platform library
        });
        $s->create('claim_form_prints', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id')->index();
            $t->unsignedBigInteger('patient_id')->index();
            $t->unsignedBigInteger('insurance_provider_id')->nullable();
            $t->unsignedBigInteger('claim_form_id');
            $t->unsignedBigInteger('revision_id');
            $t->string('form_title', 200);
            $t->string('revision_label', 60);
            $t->json('values');
            $t->string('file_path', 300);
            $t->char('file_hash', 64);
            $t->unsignedBigInteger('printed_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('claim_form_prints');
        $s->table('insurance_providers', fn (Blueprint $t) => $t->dropColumn('claim_form_id'));
    }
};
