<?php

namespace Tests\Feature\Inventory;

use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryReceiptLine;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\PurchaseOrder;
use App\Models\Tenant\User;
use App\Purchasing\PurchasingException;
use App\Purchasing\PurchasingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    private InventoryLocation $store;
    private InventorySupplier $supplier;
    private InventoryItem $amox;
    private InventoryItem $gloves;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $branch = DB::connection('tenant')->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->store = InventoryLocation::on('tenant')->create(['branch_id' => $branch, 'name' => 'Store', 'type' => 'store', 'is_active' => true]);
        $this->supplier = InventorySupplier::on('tenant')->create(['name' => 'Island Pharma', 'is_active' => true, 'payment_terms_days' => 30]);
        $this->amox = InventoryItem::on('tenant')->create(['name' => 'Amoxicillin 500mg', 'code' => 'AMOX', 'unit' => 'capsule', 'item_type' => 'medicine',
            'pack_size' => 100, 'pack_unit' => 'box', 'unit_cost' => 45, 'is_active' => true, 'track_expiry' => true]);
        $this->gloves = InventoryItem::on('tenant')->create(['name' => 'Gloves', 'code' => 'GLV', 'unit' => 'pair', 'item_type' => 'consumable',
            'pack_size' => 50, 'unit_cost' => 40, 'is_active' => true]);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Buyer ' . uniqid(), 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($u->id)->byDefault();
        return $u->fresh();
    }

    private function buyer(): User { return $this->user(['purchasing.view', 'purchasing.create', 'purchasing.receive']); }
    private function svc(): PurchasingService { return app(PurchasingService::class); }

    private function order(User $u, int $boxes = 10, int $pricePerBox = 4500): PurchaseOrder
    {
        return $this->svc()->save($u, null, ['supplier_id' => $this->supplier->id, 'location_id' => $this->store->id, 'shipping' => 1000], [
            ['item_id' => $this->amox->id, 'order_unit' => 'pack', 'quantity' => $boxes, 'unit_cost' => $pricePerBox, 'vat_rate' => 0],
            ['item_id' => $this->gloves->id, 'order_unit' => 'unit', 'quantity' => 200, 'unit_cost' => 40, 'vat_rate' => 12.5],
        ]);
    }

    public function test_order_totals_numbering_and_vat(): void
    {
        $u = $this->buyer();
        $po = $this->order($u);
        $this->assertSame('PO-000001', $po->po_number);
        $this->assertSame('PO-000002', $this->order($u)->po_number);
        $amox = $po->lines->firstWhere('item_id', $this->amox->id);
        $this->assertSame(1000, $amox->quantity);          // 10 boxes × 100 capsules
        $this->assertSame(45, $amox->unit_cost);           // per capsule
        $this->assertSame(45000 + 8000, $po->subtotal);    // $450.00 + 200 × $0.40
        $this->assertSame(1000, $po->vat_total);           // 12.5% of $80.00
        $this->assertSame(45000 + 8000 + 1000 + 1000, $po->total);
        $this->assertSame('created', $po->events()->first()->action);
    }

    public function test_approval_limit_and_segregation_of_duties(): void
    {
        $u = $this->buyer();
        $small = $this->svc()->submit($u, $this->order($u));
        $this->assertSame('approved', $small->status);           // under TTD 5,000

        $big = $this->svc()->submit($u, $this->order($u, 200, 4500)); // TTD 9,000+
        $this->assertSame('pending_approval', $big->status);
        $approverWhoRaisedIt = $this->user(['purchasing.view', 'purchasing.create', 'purchasing.approve']);
        try { $this->svc()->approve($u, $big); $this->fail(); } catch (PurchasingException $e) { $this->assertStringContainsString('permission', $e->getMessage()); }

        $boss = $this->user(['purchasing.view', 'purchasing.approve']);
        $this->svc()->reject($boss, $big, 'Order 100 boxes only');
        $this->assertSame('draft', $big->fresh()->status);
        $this->svc()->submit($u, $big->fresh());
        $this->svc()->approve($boss, $big->fresh(), 'OK');
        $this->assertSame('approved', $big->fresh()->status);
        $this->assertSame(['created', 'submitted', 'rejected', 'submitted', 'approved'], $big->events()->pluck('action')->all());

        // Someone who raised the order can't approve it, even with approval rights.
        $po = $this->svc()->save($approverWhoRaisedIt, null, ['supplier_id' => $this->supplier->id, 'location_id' => $this->store->id],
            [['item_id' => $this->amox->id, 'order_unit' => 'pack', 'quantity' => 300, 'unit_cost' => 4500, 'vat_rate' => 0]]);
        $this->svc()->submit($approverWhoRaisedIt, $po);
        $this->expectException(PurchasingException::class);
        $this->svc()->approve($approverWhoRaisedIt, $po->fresh());
    }

    public function test_only_drafts_can_be_edited(): void
    {
        $u = $this->buyer();
        $po = $this->svc()->submit($u, $this->order($u));
        $this->expectException(PurchasingException::class);
        $this->svc()->save($u, $po, ['supplier_id' => $this->supplier->id, 'location_id' => $this->store->id], [['item_id' => $this->gloves->id, 'quantity' => 1, 'unit_cost' => 1]]);
    }

    public function test_partial_receipts_with_split_lots_then_close_short(): void
    {
        $u = $this->buyer();
        $po = $this->svc()->markOrdered($u, $this->svc()->submit($u, $this->order($u)));
        $amox = $po->lines()->where('item_id', $this->amox->id)->first();
        $gloves = $po->lines()->where('item_id', $this->gloves->id)->first();

        // Lot and expiry are required for the medicine.
        try {
            $this->svc()->receive($u, $po, [['po_line_id' => $amox->id, 'quantity' => 100]]);
            $this->fail();
        } catch (PurchasingException $e) { $this->assertStringContainsString('lot number and expiry', $e->getMessage()); }

        // First delivery: amoxicillin in two lots, invoiced at a different price; gloves part.
        $r = $this->svc()->receive($u, $po, [
            ['po_line_id' => $amox->id, 'quantity' => 300, 'lot_number' => 'A1', 'expiry_date' => now()->addYear()->toDateString()],
            ['po_line_id' => $amox->id, 'quantity' => 200, 'lot_number' => 'A2', 'expiry_date' => now()->addYears(2)->toDateString(), 'unit_cost' => 48],
            ['po_line_id' => $gloves->id, 'quantity' => 100],
        ], ['supplier_invoice_number' => 'INV-55', 'supplier_invoice_total' => 22000]);
        $po->refresh();
        $this->assertSame('partially_received', $po->status);
        $this->assertSame(500, $amox->fresh()->quantity_received);
        $this->assertSame(600, (int) InventoryStock::on('tenant')->where('location_id', $this->store->id)->sum('quantity'));
        $this->assertSame('order', $r->source);
        $this->assertSame($po->id, (int) $r->purchase_order_id);
        $this->assertSame(3, InventoryReceiptLine::on('tenant')->where('receipt_id', $r->id)->count());
        $this->assertSame(2, InventoryReceiptLine::on('tenant')->where('purchase_order_line_id', $amox->id)->distinct('batch_id')->count('batch_id'));
        $ev = $po->events()->where('action', 'received')->first();
        $this->assertArrayHasKey('price_changes', $ev->meta);

        // Over-receiving is refused.
        try {
            $this->svc()->receive($u, $po, [['po_line_id' => $gloves->id, 'quantity' => 101]]);
            $this->fail();
        } catch (PurchasingException $e) { $this->assertStringContainsString('only 100 still due', $e->getMessage()); }

        // Can't cancel once stock arrived; close short instead.
        try { $this->svc()->cancel($u, $po, 'x'); $this->fail(); } catch (PurchasingException) {}
        $this->svc()->closeShort($u, $po, 'Supplier out of stock');
        $po->refresh();
        $this->assertSame('closed', $po->status);
        $this->assertSame(500, $amox->fresh()->quantity_cancelled);
        $this->assertSame(0, $amox->fresh()->outstanding());
        $this->expectException(PurchasingException::class);
        $this->svc()->receive($u, $po, [['po_line_id' => $gloves->id, 'quantity' => 1]]);
    }

    public function test_full_receipt_completes_order_and_receiver_needs_permission(): void
    {
        $u = $this->buyer();
        $po = $this->svc()->submit($u, $this->order($u, 1, 4500));
        $lines = $po->lines()->get();
        $viewer = $this->user(['purchasing.view']);
        try { $this->svc()->receive($viewer, $po, [['po_line_id' => $lines[1]->id, 'quantity' => 1]]); $this->fail(); }
        catch (PurchasingException $e) { $this->assertStringContainsString('permission', $e->getMessage()); }

        $this->svc()->receive($u, $po, [
            ['po_line_id' => $lines[0]->id, 'quantity' => 100, 'lot_number' => 'Z9', 'expiry_date' => now()->addYear()->toDateString()],
            ['po_line_id' => $lines[1]->id, 'quantity' => 200],
        ]);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertNotNull($po->fresh()->received_at);
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'purchasing.received')->exists());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'inventory.received')->exists());
    }

    public function test_cancel_needs_reason_and_blocks_receiving(): void
    {
        $u = $this->buyer();
        $po = $this->svc()->submit($u, $this->order($u));
        try { $this->svc()->cancel($u, $po, ' '); $this->fail(); } catch (PurchasingException) {}
        $this->svc()->cancel($u, $po, 'Duplicate order');
        $this->assertSame('cancelled', $po->fresh()->status);
        $this->expectException(PurchasingException::class);
        $this->svc()->receive($u, $po->fresh(), [['po_line_id' => $po->lines()->first()->id, 'quantity' => 1, 'lot_number' => 'X', 'expiry_date' => now()->addYear()->toDateString()]]);
    }

    private function printPo(PurchaseOrder $po): string
    {
        $controller = app(\App\Http\Controllers\Tenant\PurchaseOrderPrintController::class);
        return app()->call([$controller, '__invoke'], ['id' => $po->id])->getContent();
    }

    public function test_print_uses_the_centres_purchase_order_template(): void
    {
        $u = $this->buyer();
        $this->supplier->update(['name' => 'Island <b>Pharma</b> {{content}}']);
        $po = $this->svc()->submit($u, $this->order($u, 1, 100));

        // The built-in default added by the migration is used first.
        $html = $this->printPo($po);
        $this->assertStringContainsString('PURCHASE ORDER', $html);
        $this->assertStringContainsString($po->po_number, $html);
        $this->assertStringContainsString('Amoxicillin 500mg', $html);
        $this->assertStringContainsString('Net 30 days', $html);
        // Supplier text is escaped, and a token typed into data is never expanded.
        $this->assertStringContainsString('Island &lt;b&gt;Pharma&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Pharma</b>', $html);
        $this->assertSame(1, substr_count($html, 'Amoxicillin 500mg'));

        // A centre-edited default replaces it.
        \App\Models\Tenant\DocumentTemplate::on('tenant')->where('type', 'purchase_order')->update(['is_default' => false]);
        \App\Models\Tenant\DocumentTemplate::on('tenant')->create(['name' => 'Ours', 'type' => 'purchase_order', 'is_default' => true, 'is_active' => true,
            'primary_color' => '#047857', 'font_family' => 'DejaVu Sans', 'page_size' => 'A4', 'orientation' => 'portrait',
            'body_html' => '<h1>ORDER {{document_number}}</h1><p>Pay {{total}} to {{supplier_name}}</p>{{content}}{{unknown_token}}', 'created_by' => $u->id]);
        $html = $this->printPo($po);
        $this->assertStringContainsString('<h1>ORDER ' . $po->po_number . '</h1>', $html);
        $this->assertStringContainsString('Pay TTD ' . number_format($po->total / 100, 2), $html);
        $this->assertStringNotContainsString('{{unknown_token}}', $html);
        $this->assertStringNotContainsString('PURCHASE ORDER', $html);
    }

    public function test_suppliers_get_permanent_sequential_numbers(): void
    {
        // setUp's supplier was the first one created in this centre.
        $this->assertSame('SUP-00001', $this->supplier->supplier_number);
        $b = InventorySupplier::on('tenant')->create(['name' => 'B Ltd', 'is_active' => true]);
        app(\App\Services\CentreSettingsService::class)->set('purchasing.supplier_prefix', 'VEN', 'string');
        $c = InventorySupplier::on('tenant')->create(['name' => 'C Ltd', 'is_active' => true, 'supplier_number' => 'HACK-1']);
        $this->assertSame('SUP-00002', $b->supplier_number);
        $this->assertSame('VEN-00003', $c->supplier_number);   // prefix change applies to new suppliers; count continues

        $b->update(['supplier_number' => 'SUP-99999', 'name' => 'B Limited']);
        $this->assertSame('SUP-00002', $b->fresh()->supplier_number);
        $this->assertSame('B Limited', $b->fresh()->name);

        $b->delete();   // numbers are never reused
        $this->assertSame('VEN-00004', InventorySupplier::on('tenant')->create(['name' => 'D', 'is_active' => true])->supplier_number);
    }

    private function report(string $key, User $u, array $input = []): array
    {
        $runner = app(\App\Services\ReportRunner::class);
        $r = \App\Reports\ReportRegistry::find($key);
        return $runner->run($u, $r, $runner->filters($input + ['from' => now()->subMonth()->toDateString(), 'to' => now()->toDateString()], $r), 'viewed', false);
    }

    public function test_purchasing_reports_search_by_supplier_number(): void
    {
        $u = $this->buyer();
        $other = InventorySupplier::on('tenant')->create(['name' => 'Other Co', 'is_active' => true]);
        $po = $this->svc()->submit($u, $this->order($u, 2, 4500));
        $this->svc()->submit($u, $this->svc()->save($u, null, ['supplier_id' => $other->id, 'location_id' => $this->store->id],
            [['item_id' => $this->gloves->id, 'order_unit' => 'unit', 'quantity' => 10, 'unit_cost' => 40, 'vat_rate' => 0]]));

        foreach (['purchase_orders', 'supplier_spend', 'outstanding_deliveries', 'goods_received'] as $key) {
            $this->assertNotNull(\App\Reports\ReportRegistry::find($key), $key);
        }
        $all = $this->report('purchase_orders', $u);
        $this->assertCount(2, $all['rows']);
        $this->assertCount(2, array_unique(array_column($all['rows'], 'po_number')));
        $mine = $this->report('purchase_orders', $u, ['q' => $this->supplier->supplier_number]);
        $this->assertCount(1, $mine['rows']);
        $this->assertSame($po->po_number, $mine['rows'][0]['po_number']);
        $this->assertSame($this->supplier->supplier_number, $mine['rows'][0]['supplier_number']);

        $out = $this->report('outstanding_deliveries', $u, ['q' => $other->supplier_number]);
        $this->assertCount(1, $out['rows']);
        $this->assertSame(10, $out['rows'][0]['outstanding']);

        $spend = $this->report('supplier_spend', $u, ['q' => 'Other']);
        $this->assertSame([$other->supplier_number], array_column($spend['rows'], 'supplier_number'));

        // Search text is length-limited, and reports need purchasing access.
        $r = \App\Reports\ReportRegistry::find('purchase_orders');
        $this->assertSame(100, mb_strlen(app(\App\Services\ReportRunner::class)->filters(['q' => str_repeat('x', 500)], $r)->search));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->report('purchase_orders', $this->user(['reports.financial']));
    }
}
