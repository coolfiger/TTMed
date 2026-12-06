<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Track cheap consumables by the box: stock is counted in whole boxes, a box is taken out of
 * stock when it is opened, and stays listed as "in use" in its room until marked finished.
 * Unit labels are snapshotted on order and receipt lines so history keeps its original unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('inventory_open_packs');

        if (!$s->hasColumn('inventory_items', 'track_by')) {
            $s->table('inventory_items', function (Blueprint $t) {
                $t->string('track_by', 10)->default('unit');        // unit | pack
                $t->string('piece_unit', 30)->nullable();           // e.g. "syringe" when tracked by box
                $t->unsignedInteger('pieces_per_pack')->nullable(); // e.g. 100
            });
        }

        $s->create('inventory_open_packs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->index();
            $t->unsignedBigInteger('movement_id')->nullable();
            $t->timestamp('opened_at');
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('finished_at')->nullable();
            $t->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['item_id', 'finished_at'], 'inv_open_item_finished_idx');
            $t->index(['location_id', 'finished_at'], 'inv_open_loc_finished_idx');
        });

        foreach (['purchase_order_lines', 'inventory_receipt_lines'] as $table) {
            if (!$s->hasColumn($table, 'unit_label')) {
                $s->table($table, fn (Blueprint $t) => $t->string('unit_label', 30)->nullable());
                DB::connection('tenant')->table($table)->update([
                    'unit_label' => DB::connection('tenant')->raw('(SELECT unit FROM inventory_items WHERE inventory_items.id = ' . $table . '.item_id)'),
                ]);
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('inventory_open_packs');
        foreach (['purchase_order_lines', 'inventory_receipt_lines'] as $table) $s->table($table, fn (Blueprint $t) => $t->dropColumn('unit_label'));
        $s->table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['track_by', 'piece_unit', 'pieces_per_pack']));
    }
};
