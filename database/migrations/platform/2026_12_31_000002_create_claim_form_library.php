<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The insurance claim form library, kept by TTMed for every centre.
 *
 * A form (for example "Sagicor Health Insurance Claim Form") has revisions. Each revision is the
 * insurer's blank PDF as uploaded, with its dates (the insurer's revision date, when it was
 * uploaded, when it went live) and its field layout. One revision per form is live at a time;
 * older ones are kept, never deleted, because printed claims refer to them. No patient data here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('platform');
        $s->create('claim_forms', function (Blueprint $t) {
            $t->id();
            $t->string('insurer', 150)->index();
            $t->string('title', 150);
            $t->string('kind', 12)->default('health');        // health, dental, vision, other
            $t->string('source_url', 500)->nullable();          // where the insurer publishes it
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_checked_at')->nullable();       // last time someone checked for a newer version
            $t->unsignedBigInteger('last_checked_by')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        $s->create('claim_form_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('claim_form_id')->index();
            $t->string('revision_label', 60);                   // as printed on the form, e.g. "Rev. 03/2024"
            $t->date('revision_date')->nullable();              // the insurer's date for this version
            $t->string('status', 12)->default('draft');         // draft, published, superseded, withdrawn
            $t->string('original_path', 300);                   // the file exactly as uploaded
            $t->string('fill_path', 300);                       // re-saved copy the filler can read
            $t->string('original_name', 200)->nullable();
            $t->char('file_hash', 64);                          // sha256 of the original
            $t->unsignedInteger('file_size')->default(0);
            $t->json('pages');                                  // [{w, h}] in points
            $t->json('fields');                                 // field layout, see App\ClaimForms\ClaimFields
            $t->text('change_note')->nullable();
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->unsignedBigInteger('published_by')->nullable();
            $t->timestamp('superseded_at')->nullable();
            $t->timestamps();
            $t->foreign('claim_form_id')->references('id')->on('claim_forms')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('claim_form_revisions');
        Schema::connection('platform')->dropIfExists('claim_forms');
    }
};
