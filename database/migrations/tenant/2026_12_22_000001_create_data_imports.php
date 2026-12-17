<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spreadsheet imports from a centre's previous system (patients, patient history, inventory,
 * suppliers, price list). Every row is staged and checked before anything is written; nothing
 * that already exists in TTMed is overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        $s->create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('status', 20)->default('mapping'); // mapping | checking | review | importing | completed | cancelled | failed
            $table->string('file_name', 255);
            $table->string('source_name', 120)->nullable();   // the previous system, for patient links and history provenance
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('headers')->nullable();
            $table->json('mapping')->nullable();             // TTMed field => file column
            $table->json('options')->nullable();
            $table->json('counts')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('cursor')->default(0);   // last row id processed by the current step
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        $s->create('data_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('data_imports')->cascadeOnDelete();
            $table->unsignedInteger('line');                  // spreadsheet row number, header = 1
            $table->json('raw');                              // the row as it was in the file
            $table->json('data')->nullable();                 // cleaned values
            // ready | duplicate | decide | error | imported | skipped | failed
            $table->string('status', 20)->default('new');
            $table->string('decision_type', 30)->nullable();  // possible_match | existing_history | similar_item
            $table->string('decision', 20)->nullable();       // create | link | append | skip
            $table->json('candidates')->nullable();           // possible matches shown to the person deciding
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();   // record created, or the existing record it duplicates
            $table->string('dedupe_key', 191)->nullable();
            $table->string('message', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['import_id', 'status']);
            $table->index(['import_id', 'dedupe_key']);
            $table->index(['import_id', 'patient_id']);
        });

        $db = DB::connection('tenant');
        if ($db->getSchemaBuilder()->hasTable('permissions')) {
            $id = $db->table('permissions')->where('slug', 'data.import')->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => 'data.import', 'module' => 'settings', 'name' => 'Import data from other systems (spreadsheets)']);
            foreach ($db->table('roles')->whereIn('slug', ['tenant.admin', 'tenant.manager'])->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('data_import_rows');
        $s->dropIfExists('data_imports');
        DB::connection('tenant')->table('permissions')->where('slug', 'data.import')->delete();
    }
};
