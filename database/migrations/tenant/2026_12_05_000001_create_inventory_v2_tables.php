<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medical inventory: items with batches (lot + expiry), stock per storage location,
 * min/max levels per location, an append-only movement ledger, goods receipts,
 * adjustment / write-off requests with approval, and stock takes.
 *
 * Index names are given explicitly where Laravel's generated name could pass MySQL's
 * 64-character limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');

        // Leftovers from a failed earlier run on MySQL (CREATE TABLE can't be rolled back).
        foreach (['inventory_count_lines', 'inventory_counts', 'inventory_adjustments', 'inventory_receipts', 'inventory_movements',
                  'inventory_levels', 'inventory_stock', 'inventory_batches', 'inventory_locations', 'inventory_suppliers'] as $t) {
            $s->dropIfExists($t);
        }

        $s->create('inventory_suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('contact_name', 120)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('notes', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        if (!$s->hasColumn('inventory_items', 'item_type')) {
            $s->table('inventory_items', function (Blueprint $t) {
                $t->string('item_type', 20)->default('consumable')->after('category_id'); // medicine|consumable|vaccine|reagent|equipment|other
                $t->string('generic_name', 150)->nullable()->after('name');
                $t->string('strength', 60)->nullable();
                $t->string('dosage_form', 40)->nullable();          // tablet, capsule, syrup, injection…
                $t->string('pack_unit', 30)->nullable();            // box, bottle, carton
                $t->unsignedInteger('pack_size')->default(1);       // base units per pack
                $t->boolean('is_controlled')->default(false);       // Dangerous Drugs Act schedule
                $t->string('storage', 20)->default('room');         // room|fridge|freezer|controlled
                $t->string('count_group', 10)->default('topup');    // shift = counted every shift, topup = usage from top-ups
                $t->string('barcode', 64)->nullable()->index();
                $t->unsignedBigInteger('supplier_id')->nullable();
                $t->unsignedInteger('max_level')->nullable();       // overstock above this (centre-wide)
                $t->unsignedSmallInteger('expiry_warn_days')->default(90);
            });
        }

        $s->create('inventory_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('type', 20)->default('store');   // store|room|fridge|trolley|controlled|dispensary|other
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(100);
            $t->timestamps();
            $t->unique(['branch_id', 'name'], 'inv_loc_branch_name_unique');
        });

        $s->create('inventory_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->string('lot_number', 60);
            $t->date('expiry_date')->nullable();
            $t->foreignId('supplier_id')->nullable()->constrained('inventory_suppliers')->nullOnDelete();
            $t->unsignedBigInteger('unit_cost')->default(0);     // cents per base unit
            $t->date('received_on')->nullable();
            $t->string('status', 15)->default('active');         // active|quarantined|recalled
            $t->string('notes', 255)->nullable();
            $t->timestamps();
            $t->unique(['item_id', 'lot_number'], 'inv_batch_item_lot_unique');
            $t->index('expiry_date');
        });

        $s->create('inventory_stock', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->cascadeOnDelete();
            $t->integer('quantity')->default(0);
            $t->timestamps();
            $t->unique(['batch_id', 'location_id'], 'inv_stock_batch_loc_unique');
            $t->index(['item_id', 'location_id'], 'inv_stock_item_loc_idx');
        });

        $s->create('inventory_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->cascadeOnDelete();
            $t->unsignedInteger('min_level')->default(0);   // reorder / top-up below this
            $t->unsignedInteger('max_level')->nullable();   // par level; overstock above this
            $t->timestamps();
            $t->unique(['item_id', 'location_id'], 'inv_level_item_loc_unique');
        });

        // Append-only ledger. Rows are never updated or deleted.
        $s->create('inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->uuid('group_uuid')->index();                // ties the two sides of a transfer, a receipt's lines, a count's variances
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->cascadeOnDelete();
            $t->unsignedBigInteger('branch_id')->index();
            $t->string('type', 20);                          // opening|receive|transfer_in|transfer_out|consume|dispense|administer|adjust|write_off|count|return
            $t->integer('quantity');                         // + in, − out (base units)
            $t->integer('balance_after');                    // batch balance at this location after the movement
            $t->unsignedBigInteger('unit_cost')->default(0);
            $t->string('reason', 255)->nullable();
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->unsignedBigInteger('patient_id')->nullable()->index();
            $t->unsignedBigInteger('performed_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['item_id', 'created_at'], 'inv_mov_item_time_idx');
            $t->index(['location_id', 'created_at'], 'inv_mov_loc_time_idx');
            $t->index(['type', 'created_at'], 'inv_mov_type_time_idx');
        });

        $s->create('inventory_receipts', function (Blueprint $t) {
            $t->id();
            $t->uuid('group_uuid')->unique();
            $t->foreignId('branch_id')->constrained('branches');
            $t->foreignId('location_id')->constrained('inventory_locations');
            $t->foreignId('supplier_id')->nullable()->constrained('inventory_suppliers')->nullOnDelete();
            $t->string('invoice_number', 60)->nullable();
            $t->date('received_on');
            $t->unsignedInteger('line_count')->default(0);
            $t->unsignedBigInteger('total_cost')->default(0);
            $t->string('source', 10)->default('manual');      // manual|upload
            $t->string('notes', 500)->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Adjustments and write-offs. Applied immediately when within the user's authority,
        // otherwise held for approval by a different inventory master.
        $s->create('inventory_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12);                          // adjust|write_off
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->cascadeOnDelete();
            $t->integer('quantity_change');
            $t->string('reason', 30);                        // expired|damaged|lost|recalled|count_error|found|returned_to_supplier|other
            $t->string('notes', 500)->nullable();
            $t->string('disposal_method', 40)->nullable();   // returned_to_distributor|drug_inspectorate|destroyed_on_site|other
            $t->string('witness', 120)->nullable();
            $t->unsignedBigInteger('value')->default(0);     // cents
            $t->string('status', 12)->default('pending');    // pending|applied|rejected
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at'], 'inv_adj_status_idx');
        });

        $s->create('inventory_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches');
            $t->foreignId('location_id')->constrained('inventory_locations');
            $t->string('status', 12)->default('open');       // open|submitted|approved|cancelled
            $t->string('notes', 500)->nullable();
            $t->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->bigInteger('variance_value')->default(0);
            $t->timestamps();
        });

        $s->create('inventory_count_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('count_id')->constrained('inventory_counts')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $t->integer('expected');
            $t->integer('counted')->nullable();
            $t->string('note', 255)->nullable();
            $t->unique(['count_id', 'batch_id'], 'inv_count_line_unique');
        });

        $this->moveExistingStock();
    }

    /**
     * Each branch gets a "Main store". Existing item quantities become an "OPENING" batch in
     * the main branch's store, carrying the old single expiry date, so nothing is lost.
     */
    private function moveExistingStock(): void
    {
        $db = DB::connection('tenant');
        $now = now();
        $stores = [];
        foreach ($db->table('branches')->orderByDesc('is_main')->orderBy('id')->get(['id']) as $b) {
            $stores[$b->id] = $db->table('inventory_locations')->insertGetId([
                'branch_id' => $b->id, 'name' => 'Main store', 'type' => 'store', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $mainStore = reset($stores);
        if (!$mainStore) return;
        $mainBranch = array_key_first($stores);

        foreach ($db->table('inventory_items')->get() as $i) {
            $type = (int) $i->category_id && stripos((string) $db->table('inventory_categories')->where('id', $i->category_id)->value('name'), 'medic') !== false ? 'medicine' : 'consumable';
            $db->table('inventory_items')->where('id', $i->id)->update(['item_type' => $type]);
            if ((int) $i->quantity_on_hand <= 0) continue;
            $batch = $db->table('inventory_batches')->insertGetId([
                'item_id' => $i->id, 'lot_number' => 'OPENING', 'expiry_date' => $i->track_expiry ? $i->expiry_date : null,
                'unit_cost' => (int) $i->unit_cost, 'received_on' => $now->toDateString(),
                'notes' => 'Opening balance moved from the previous inventory', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $db->table('inventory_stock')->insert(['item_id' => $i->id, 'batch_id' => $batch, 'location_id' => $mainStore,
                'quantity' => (int) $i->quantity_on_hand, 'created_at' => $now, 'updated_at' => $now]);
            $db->table('inventory_movements')->insert([
                'group_uuid' => (string) \Illuminate\Support\Str::uuid(), 'item_id' => $i->id, 'batch_id' => $batch, 'location_id' => $mainStore,
                'branch_id' => $mainBranch, 'type' => 'opening', 'quantity' => (int) $i->quantity_on_hand, 'balance_after' => (int) $i->quantity_on_hand,
                'unit_cost' => (int) $i->unit_cost, 'reason' => 'Opening balance', 'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        foreach (['inventory_count_lines', 'inventory_counts', 'inventory_adjustments', 'inventory_receipts', 'inventory_movements',
                  'inventory_levels', 'inventory_stock', 'inventory_batches', 'inventory_locations', 'inventory_suppliers'] as $t) {
            $s->dropIfExists($t);
        }
        $s->table('inventory_items', fn (Blueprint $t) => $t->dropIndex(['barcode']));
        $s->table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['item_type', 'generic_name', 'strength', 'dosage_form', 'pack_unit', 'pack_size',
            'is_controlled', 'storage', 'count_group', 'barcode', 'supplier_id', 'max_level', 'expiry_warn_days']));
    }
};
