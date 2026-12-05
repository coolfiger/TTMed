<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchasing: full supplier records, purchase orders with lines, an append-only order history,
 * and receipt lines that tie every batch received back to the order line it fulfilled.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        foreach (['inventory_receipt_lines', 'purchase_order_events', 'purchase_order_lines', 'purchase_orders', 'purchase_order_sequences'] as $t) {
            $s->dropIfExists($t);
        }

        if (!$s->hasColumn('inventory_suppliers', 'code')) {
            $s->table('inventory_suppliers', function (Blueprint $t) {
                $t->string('code', 30)->nullable()->unique('inv_supplier_code_unique');
                $t->string('city', 80)->nullable();
                $t->string('website', 150)->nullable();
                $t->string('vat_number', 40)->nullable();       // VAT registration (Board of Inland Revenue)
                $t->string('bir_number', 40)->nullable();       // BIR file number
                $t->string('account_number', 60)->nullable();   // our account with this supplier
                $t->unsignedSmallInteger('payment_terms_days')->default(30);
                $t->unsignedSmallInteger('lead_time_days')->nullable();
                $t->string('order_email', 150)->nullable();     // where purchase orders are sent
            });
        }

        $s->create('purchase_order_sequences', function (Blueprint $t) {
            $t->id();
            $t->string('prefix', 10)->default('PO');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();
        });

        $s->create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('po_number', 30)->unique();
            $t->foreignId('supplier_id')->constrained('inventory_suppliers');
            $t->foreignId('branch_id')->constrained('branches');
            $t->foreignId('location_id')->constrained('inventory_locations');   // deliver to
            // draft → pending_approval → approved → ordered → partially_received → received
            //                     ↘ (rejected back to draft)            closed (short) / cancelled
            $t->string('status', 20)->default('draft');
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->string('supplier_reference', 60)->nullable();   // supplier's quote / order number
            $t->string('notes', 1000)->nullable();              // printed on the PO
            $t->string('internal_notes', 1000)->nullable();     // not printed
            $t->unsignedBigInteger('subtotal')->default(0);     // cents, before VAT
            $t->unsignedBigInteger('vat_total')->default(0);
            $t->unsignedBigInteger('shipping')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ordered_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->string('close_reason', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'order_date'], 'po_status_date_idx');
            $t->index(['supplier_id', 'order_date'], 'po_supplier_date_idx');
        });

        $s->create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inventory_items');
            $t->string('description', 255);                   // snapshot of the item name at ordering
            $t->string('order_unit', 10)->default('unit');    // unit | pack (how it was ordered)
            $t->unsignedInteger('pack_size')->default(1);     // snapshot
            $t->unsignedInteger('quantity');                  // base units ordered
            $t->unsignedBigInteger('unit_cost');              // cents per base unit, before VAT
            $t->decimal('vat_rate', 5, 2)->default(0);
            $t->unsignedBigInteger('line_total')->default(0); // quantity × unit_cost, before VAT
            $t->unsignedInteger('quantity_received')->default(0);
            $t->unsignedInteger('quantity_cancelled')->default(0);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        // Append-only: who did what to an order, and when.
        $s->create('purchase_order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->string('note', 500)->nullable();
            $t->json('meta')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });

        if (!$s->hasColumn('inventory_receipts', 'purchase_order_id')) {
            $s->table('inventory_receipts', function (Blueprint $t) {
                $t->unsignedBigInteger('purchase_order_id')->nullable()->index();
                $t->string('supplier_invoice_number', 60)->nullable();
                $t->unsignedBigInteger('supplier_invoice_total')->nullable();
            });
        }

        // One row per batch received, for every receipt (with or without an order).
        $s->create('inventory_receipt_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('receipt_id')->constrained('inventory_receipts')->cascadeOnDelete();
            $t->unsignedBigInteger('purchase_order_line_id')->nullable()->index();
            $t->foreignId('item_id')->constrained('inventory_items');
            $t->foreignId('batch_id')->constrained('inventory_batches');
            $t->foreignId('location_id')->constrained('inventory_locations');
            $t->string('lot_number', 60);
            $t->date('expiry_date')->nullable();
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost');
            $t->string('note', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // Backfill receipt lines for deliveries already received through inventory.
        $db = DB::connection('tenant');
        foreach ($db->table('inventory_receipts')->get(['id', 'group_uuid']) as $r) {
            foreach ($db->table('inventory_movements as m')->join('inventory_batches as b', 'b.id', '=', 'm.batch_id')
                ->where('m.group_uuid', $r->group_uuid)->where('m.type', 'receive')
                ->get(['m.item_id', 'm.batch_id', 'm.location_id', 'm.quantity', 'm.unit_cost', 'm.created_at', 'b.lot_number', 'b.expiry_date']) as $m) {
                $db->table('inventory_receipt_lines')->insert(['receipt_id' => $r->id, 'item_id' => $m->item_id, 'batch_id' => $m->batch_id,
                    'location_id' => $m->location_id, 'lot_number' => $m->lot_number, 'expiry_date' => $m->expiry_date,
                    'quantity' => $m->quantity, 'unit_cost' => $m->unit_cost, 'created_at' => $m->created_at]);
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        foreach (['inventory_receipt_lines', 'purchase_order_events', 'purchase_order_lines', 'purchase_orders', 'purchase_order_sequences'] as $t) {
            $s->dropIfExists($t);
        }
        $s->table('inventory_receipts', fn (Blueprint $t) => $t->dropIndex(['purchase_order_id']));
        $s->table('inventory_receipts', fn (Blueprint $t) => $t->dropColumn(['purchase_order_id', 'supplier_invoice_number', 'supplier_invoice_total']));
        $s->table('inventory_suppliers', fn (Blueprint $t) => $t->dropUnique('inv_supplier_code_unique'));
        $s->table('inventory_suppliers', fn (Blueprint $t) => $t->dropColumn(['code', 'city', 'website', 'vat_number', 'bir_number', 'account_number',
            'payment_terms_days', 'lead_time_days', 'order_email']));
    }
};
