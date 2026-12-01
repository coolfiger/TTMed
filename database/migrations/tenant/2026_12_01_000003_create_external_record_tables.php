<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        // A failed earlier run on MySQL (index name too long) can leave empty tables behind,
        // because MySQL can't roll back CREATE TABLE. This migration was not recorded as run,
        // so any of these tables that exist are leftovers with no data: clear them and start over.
        foreach (['external_history_entries', 'external_patient_links', 'staged_records', 'import_batches', 'external_record_sources'] as $t) {
            $s->dropIfExists($t);
        }

        // One row per external system (an EMR or a hospital EHR) this centre pulls records from.
        $s->create('external_record_sources', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);                // emr | ehr
            $table->string('name', 120);
            $table->string('format', 20);              // fhir_r4 | hl7_v2 | csv
            $table->string('transport', 20);           // fhir_api | inbox | upload
            $table->string('base_url', 500)->nullable();
            $table->string('auth_type', 30)->default('none'); // none | bearer | basic | oauth2_client
            $table->json('settings')->nullable();
            $table->text('secrets_encrypted')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('nightly_sync')->default(true);
            $table->boolean('auto_import')->default(false); // auto-import confident matches; others always wait for review
            $table->string('cursor', 60)->nullable();       // last successful sync high-water mark (FHIR _lastUpdated)
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->text('last_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        $s->create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('external_record_sources')->cascadeOnDelete();
            $table->string('trigger', 20);             // nightly | manual | upload
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('running'); // running | staged | completed | failed
            $table->string('file_name', 255)->nullable();
            $table->json('counts')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Normalised records waiting to be merged into TTMed. Nothing reaches patient tables
        // without passing through here.
        $s->create('staged_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('external_record_sources')->cascadeOnDelete();
            $table->string('resource_type', 30);       // patient | allergy | condition | medication | vital | immunization | encounter | observation
            $table->string('external_id', 191);
            $table->string('external_patient_id', 191)->nullable();
            $table->string('content_hash', 64);
            $table->json('payload')->nullable();       // normalised fields; cleared by retention purge
            $table->string('match_status', 20)->nullable(); // linked | matched | possible | conflict | new | unresolved
            $table->unsignedBigInteger('matched_patient_id')->nullable()->index();
            $table->unsignedTinyInteger('match_score')->nullable();
            $table->string('match_reason', 255)->nullable();
            $table->json('differences')->nullable();   // demographic fields that differ from the TTMed record
            $table->string('status', 20)->default('pending'); // pending | imported | duplicate | rejected | failed
            $table->string('result', 255)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['source_id', 'status']);
            $table->index(['source_id', 'resource_type', 'external_id'], 'staged_source_type_ext_idx');
            $table->index(['status', 'resource_type']);
        });

        // Which external patient id belongs to which TTMed patient, per source.
        $s->create('external_patient_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('external_record_sources')->cascadeOnDelete();
            $table->string('external_id', 191);
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 20);              // auto | manual | created
            $table->timestamps();
            $table->unique(['source_id', 'external_id']);
        });

        // Read-only history from outside systems (visits, immunisations, lab observations…).
        // Kept apart from TTMed's own clinical records so signed TTMed notes are never altered.
        $s->create('external_history_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('external_record_sources')->cascadeOnDelete();
            $table->string('resource_type', 30);
            $table->string('external_id', 191);
            $table->timestamp('occurred_at')->nullable();
            $table->string('title', 255);
            $table->text('detail')->nullable();
            $table->string('performer', 255)->nullable();
            $table->string('facility', 255)->nullable();
            $table->timestamps();
            // Short explicit names: MySQL limits index names to 64 characters.
            $table->unique(['source_id', 'resource_type', 'external_id'], 'ext_history_source_type_ext_unique');
            $table->index(['patient_id', 'occurred_at'], 'ext_history_patient_occurred_idx');
        });

        // Provenance on records merged into TTMed's own tables.
        foreach (['patient_allergies', 'patient_conditions', 'patient_medications', 'vital_signs'] as $t) {
            if ($s->hasColumn($t, 'external_source_id')) continue;
            $s->table($t, function (Blueprint $table) {
                $table->unsignedBigInteger('external_source_id')->nullable();
                $table->string('external_ref', 191)->nullable();
            });
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        foreach (['patient_allergies', 'patient_conditions', 'patient_medications', 'vital_signs'] as $t) {
            $s->table($t, fn (Blueprint $table) => $table->dropColumn(['external_source_id', 'external_ref']));
        }
        $s->dropIfExists('external_history_entries');
        $s->dropIfExists('external_patient_links');
        $s->dropIfExists('staged_records');
        $s->dropIfExists('import_batches');
        $s->dropIfExists('external_record_sources');
    }
};
