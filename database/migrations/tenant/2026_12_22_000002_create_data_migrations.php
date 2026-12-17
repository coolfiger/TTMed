<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guided migration moves a whole centre from its previous system: one record groups the
 * imports for each kind of data, in order, with a reconciliation of what came across.
 * Import profiles remember how a source system's columns were matched, so the next file
 * from the same system is matched the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        $s->create('data_migrations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('source_name', 120);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 20)->default('in_progress'); // in_progress | completed | abandoned
            $table->json('steps');                                // [{type, skipped}]
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $s->table('data_imports', function (Blueprint $table) {
            $table->unsignedBigInteger('migration_id')->nullable()->index();
        });

        $s->create('data_import_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 120);   // normalised source system name
            $table->string('type', 40);
            $table->json('mapping');            // TTMed field => file column header
            $table->json('options')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source_key', 'type']);
        });
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('data_import_profiles');
        $s->table('data_imports', function (Blueprint $table) {
            $table->dropIndex(['migration_id']);
            $table->dropColumn('migration_id');
        });
        $s->dropIfExists('data_migrations');
    }
};
