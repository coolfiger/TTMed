<?php

namespace Tests\Feature\Inventory;

use App\Inventory\InventoryAlerts;
use App\Inventory\InventoryException;
use App\Inventory\InventoryImporter;
use App\Inventory\StockService;
use App\Models\Tenant\InventoryAdjustment;
use App\Models\Tenant\InventoryBatch;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryMovement;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    private int $branch;
    private int $branch2;
    private InventoryLocation $store;
    private InventoryLocation $room;
    private InventoryLocation $south;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $this->branch = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->branch2 = $db->table('branches')->insertGetId(['name' => 'South', 'is_main' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->store = InventoryLocation::on('tenant')->create(['branch_id' => $this->branch, 'name' => 'Main store', 'type' => 'store']);
        $this->room = InventoryLocation::on('tenant')->create(['branch_id' => $this->branch, 'name' => 'Treatment room 1', 'type' => 'room']);
        $this->south = InventoryLocation::on('tenant')->create(['branch_id' => $this->branch2, 'name' => 'South store', 'type' => 'store']);
    }

    private function user(array $perms, ?int $branch = null): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'inventory']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Tester', 'password' => 'x', 'is_active' => true, 'branch_id' => $branch]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($u->id)->byDefault();
        return $u->fresh();
    }

    private function master(): User { return $this->user(['inventory.view', 'inventory.count', 'inventory.manage']); }

    private function item(array $a = []): InventoryItem
    {
        return InventoryItem::on('tenant')->create($a + ['name' => 'Amoxicillin 500mg', 'code' => 'AMOX-' . uniqid(), 'unit' => 'capsule',
            'item_type' => 'medicine', 'unit_cost' => 45, 'reorder_level' => 50, 'reorder_quantity' => 200, 'is_active' => true]);
    }

    private function svc(): StockService { return app(StockService::class); }

    private function qty(InventoryItem $i, InventoryLocation $l): int
    {
        return (int) InventoryStock::on('tenant')->where('item_id', $i->id)->where('location_id', $l->id)->sum('quantity');
    }

    public function test_receive_requires_lot_and_expiry_for_medicines_and_rejects_expired(): void
    {
        $m = $this->master();
        $item = $this->item();
        try { $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 10]]); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('lot number and expiry', $e->getMessage()); }
        try { $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 10, 'lot_number' => 'X', 'expiry_date' => now()->subDay()->toDateString()]]); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('already expired', $e->getMessage()); }

        $r = $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 100, 'lot_number' => 'A1', 'expiry_date' => now()->addYear()->toDateString(), 'unit_cost' => 50]], ['invoice_number' => 'INV-9']);
        $this->assertSame(100, $this->qty($item, $this->store));
        $this->assertSame(100, $item->fresh()->quantity_on_hand);
        $this->assertSame(5000, (int) $r->total_cost);
        $this->assertSame(1, InventoryMovement::on('tenant')->where('type', 'receive')->count());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'inventory.received')->exists());
    }

    public function test_viewer_and_counter_cannot_receive(): void
    {
        $item = $this->item(['item_type' => 'consumable']);
        foreach ([['inventory.view'], ['inventory.view', 'inventory.count']] as $perms) {
            try { $this->svc()->receive($this->user($perms), $this->store, [['item_id' => $item->id, 'quantity' => 5]]); $this->fail(); }
            catch (InventoryException $e) { $this->assertStringContainsString('permission', $e->getMessage()); }
        }
    }

    public function test_fefo_transfer_skips_expired_and_never_goes_negative(): void
    {
        $m = $this->master();
        $item = $this->item();
        $this->svc()->receive($m, $this->store, [
            ['item_id' => $item->id, 'quantity' => 30, 'lot_number' => 'LATE', 'expiry_date' => now()->addYears(2)->toDateString()],
            ['item_id' => $item->id, 'quantity' => 20, 'lot_number' => 'SOON', 'expiry_date' => now()->addMonths(2)->toDateString()],
        ]);
        // An expired lot in the store must never be picked.
        $old = InventoryBatch::on('tenant')->create(['item_id' => $item->id, 'lot_number' => 'OLD', 'expiry_date' => now()->subDays(3), 'unit_cost' => 45]);
        InventoryStock::on('tenant')->create(['item_id' => $item->id, 'batch_id' => $old->id, 'location_id' => $this->store->id, 'quantity' => 99]);

        $this->svc()->transfer($m, $item, $this->store, $this->room, 25);
        $byLot = InventoryStock::on('tenant')->with('batch')->where('location_id', $this->room->id)->get()->mapWithKeys(fn ($s) => [$s->batch->lot_number => $s->quantity]);
        $this->assertSame(['SOON' => 20, 'LATE' => 5], $byLot->all());
        $this->assertSame(25, $this->qty($item, $this->room));

        $this->expectException(InventoryException::class);
        $this->svc()->transfer($m, $item, $this->store, $this->room, 26); // only 25 usable left
    }

    public function test_counter_is_limited_to_own_branch_and_cross_branch_needs_master(): void
    {
        $m = $this->master();
        $item = $this->item(['item_type' => 'consumable']);
        $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 10]]);
        $nurse = $this->user(['inventory.view', 'inventory.count'], $this->branch);
        $this->svc()->transfer($nurse, $item, $this->store, $this->room, 2);
        $this->assertSame(2, $this->qty($item, $this->room));
        try { $this->svc()->transfer($nurse, $item, $this->store, $this->south, 2); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('permission', $e->getMessage()); }
        $this->svc()->transfer($m, $item, $this->store, $this->south, 3);
        $this->assertSame(3, $this->qty($item, $this->south));
    }

    public function test_adjustment_approval_rules(): void
    {
        $m = $this->master();
        $item = $this->item(['item_type' => 'consumable', 'unit_cost' => 100]);
        $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 1000, 'unit_cost' => 100]]);
        $batch = InventoryBatch::on('tenant')->where('item_id', $item->id)->first();

        // Small adjustment by a master applies straight away.
        $a = $this->svc()->requestAdjustment($m, $batch, $this->store, 'adjust', -5, 'damaged');
        $this->assertSame('applied', $a->status);
        $this->assertSame(995, $this->qty($item, $this->store));

        // Large one (over TTD 500 limit = 50000 cents) waits, and the requester can't approve it.
        $big = $this->svc()->requestAdjustment($m, $batch, $this->store, 'write_off', 600, 'lost', ['notes' => 'missing after flood']);
        $this->assertSame('pending', $big->status);
        $this->assertSame(-600, $big->quantity_change);
        $this->assertSame(995, $this->qty($item, $this->store));
        try { $this->svc()->approveAdjustment($m, $big); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('Someone else', $e->getMessage()); }
        $this->svc()->approveAdjustment($this->master(), $big);
        $this->assertSame(395, $this->qty($item, $this->store));

        // A nurse's request always waits.
        $nurse = $this->user(['inventory.view', 'inventory.count'], $this->branch);
        $n = $this->svc()->requestAdjustment($nurse, $batch, $this->store, 'adjust', -1, 'damaged');
        $this->assertSame('pending', $n->status);
        $this->svc()->rejectAdjustment($m, $n, 'Found it on the shelf');
        $this->assertSame('rejected', $n->fresh()->status);
        $this->assertSame(395, $this->qty($item, $this->store));
    }

    public function test_medicine_write_off_needs_disposal_method(): void
    {
        $m = $this->master();
        $item = $this->item();
        $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 10, 'lot_number' => 'Z', 'expiry_date' => now()->addMonth()->toDateString()]]);
        $batch = InventoryBatch::on('tenant')->where('item_id', $item->id)->first();
        try { $this->svc()->requestAdjustment($m, $batch, $this->store, 'write_off', 10, 'expired'); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('disposed', $e->getMessage()); }
        $a = $this->svc()->requestAdjustment($m, $batch, $this->store, 'write_off', 10, 'expired', ['disposal_method' => 'drug_inspectorate', 'witness' => 'Nurse Ali']);
        $this->assertSame('applied', $a->status);
        $this->assertSame(0, $this->qty($item, $this->store));
    }

    public function test_controlled_drugs_need_controlled_access_and_two_people(): void
    {
        $item = $this->item(['name' => 'Morphine 10mg/ml', 'is_controlled' => true, 'storage' => 'controlled']);
        try { $this->svc()->receive($this->master(), $this->store, [['item_id' => $item->id, 'quantity' => 5, 'lot_number' => 'M1', 'expiry_date' => now()->addYear()->toDateString()]]); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('controlled drug', $e->getMessage()); }

        $cd = $this->user(['inventory.view', 'inventory.count', 'inventory.manage', 'inventory.controlled']);
        $this->svc()->receive($cd, $this->store, [['item_id' => $item->id, 'quantity' => 5, 'lot_number' => 'M1', 'expiry_date' => now()->addYear()->toDateString()]]);
        $batch = InventoryBatch::on('tenant')->where('item_id', $item->id)->first();
        // Even a tiny adjustment waits for a second controlled-drug holder.
        $a = $this->svc()->requestAdjustment($cd, $batch, $this->store, 'adjust', -1, 'damaged', ['notes' => 'ampoule broke']);
        $this->assertSame('pending', $a->status);
        try { $this->svc()->approveAdjustment($this->master(), $a); $this->fail(); }
        catch (InventoryException $e) { $this->assertStringContainsString('controlled', $e->getMessage()); }
        $this->svc()->approveAdjustment($this->user(['inventory.manage', 'inventory.controlled']), $a);
        $this->assertSame(4, $this->qty($item, $this->store));
        // Use of a controlled drug must name the patient.
        $this->expectException(InventoryException::class);
        $this->svc()->consume($cd, $item, $this->store, 1, 'Given IM');
    }

    public function test_stock_take_posts_variances_after_approval(): void
    {
        $m = $this->master();
        $item = $this->item(['item_type' => 'consumable', 'unit_cost' => 5000]);
        $this->svc()->receive($m, $this->store, [['item_id' => $item->id, 'quantity' => 40]]);
        $nurse = $this->user(['inventory.view', 'inventory.count'], $this->branch);
        $count = $this->svc()->startCount($nurse, $this->store);
        $line = $count->lines()->first();
        $this->assertSame(40, $line->expected);

        // Stock used while the count is open is not lost: only the variance is applied.
        $this->svc()->consume($m, $item, $this->store, 2, 'used during count');
        $count = $this->svc()->submitCount($nurse, $count, [$line->id => 37]);
        $this->assertSame('submitted', $count->status);   // counter is not a master → needs approval
        $this->assertSame(15000, (int) $count->variance_value);
        try { $this->svc()->approveCount($nurse, $count); $this->fail(); } catch (InventoryException) {}
        $this->svc()->approveCount($m, $count);
        $this->assertSame(35, $this->qty($item, $this->store));   // 40 − 2 used − 3 missing
        $this->assertSame(-3, (int) InventoryMovement::on('tenant')->where('type', 'count')->sum('quantity'));
        $this->assertSame(35, $item->fresh()->quantity_on_hand);
    }

    public function test_alerts(): void
    {
        $m = $this->master();
        $exp = $this->item(['name' => 'Expiring', 'reorder_level' => 0, 'expiry_warn_days' => 90]);
        $this->svc()->receive($m, $this->store, [['item_id' => $exp->id, 'quantity' => 10, 'lot_number' => 'E1', 'expiry_date' => now()->addDays(20)->toDateString()]]);
        $dead = InventoryBatch::on('tenant')->create(['item_id' => $exp->id, 'lot_number' => 'E0', 'expiry_date' => now()->subDays(5), 'unit_cost' => 45]);
        InventoryStock::on('tenant')->create(['item_id' => $exp->id, 'batch_id' => $dead->id, 'location_id' => $this->store->id, 'quantity' => 4]);

        $low = $this->item(['name' => 'Low', 'item_type' => 'consumable', 'reorder_level' => 50]);
        $this->svc()->receive($m, $this->store, [['item_id' => $low->id, 'quantity' => 10]]);
        $over = $this->item(['name' => 'Over', 'item_type' => 'consumable', 'reorder_level' => 0, 'max_level' => 100]);
        $this->svc()->receive($m, $this->store, [['item_id' => $over->id, 'quantity' => 500]]);
        $slow = $this->item(['name' => 'Slow', 'item_type' => 'consumable', 'reorder_level' => 0]);
        $this->svc()->receive($m, $this->store, [['item_id' => $slow->id, 'quantity' => 5]]);
        DB::connection('tenant')->table('inventory_movements')->where('item_id', $slow->id)->update(['created_at' => now()->subDays(120)]);
        $out = $this->item(['name' => 'Gone', 'item_type' => 'consumable', 'reorder_level' => 5]);

        $a = app(InventoryAlerts::class)->compute();
        $names = fn ($k) => array_column($a[$k], 'item');
        $this->assertSame(['Expiring'], $names('expired'));
        $this->assertSame(['Expiring'], $names('expiring'));
        $this->assertSame(20, $a['expiring'][0]['days']);
        $this->assertContains('Low', $names('low'));
        $this->assertContains('Over', $names('over'));
        $this->assertContains('Slow', $names('slow'));
        $this->assertContains('Gone', $names('out'));
        $this->assertSame([], array_column(app(InventoryAlerts::class)->compute($this->branch2)['low'], 'item'));
    }

    public function test_csv_upload_items_and_stock(): void
    {
        $m = $this->master();
        $imp = app(InventoryImporter::class);
        $csv = "code,name,type,unit,pack_size,reorder_level,unit_cost,category,storage\n"
             . "gauze-4,Gauze 4x4,consumable,each,100,200,0.15,Dressings,room\n"
             . "SALB,Salbutamol inhaler,medicine,inhaler,1,10,32.50,,room\n"
             . "BAD,Bad row,drug,each,,,,,\n";
        $p = $imp->previewItems($m, $csv);
        $this->assertSame(2, $p['creates']);
        $this->assertArrayHasKey(4, $p['errors']);
        try { $imp->commitItems($m, $csv); $this->fail(); } catch (InventoryException) {}
        $imp->commitItems($m, preg_replace('/\nBAD.*\n$/', "\n", $csv));
        $this->assertSame(15, (int) InventoryItem::on('tenant')->where('code', 'GAUZE-4')->value('unit_cost'));
        $this->assertTrue((bool) InventoryItem::on('tenant')->where('code', 'SALB')->value('track_expiry'));

        $stock = "code,lot_number,expiry_date,quantity,unit_cost\nGAUZE-4,,,500,0.15\nSALB,S99,06/2027,20,\n";
        $this->assertSame([], $imp->previewStock($m, $stock)['errors']);
        $r = $imp->commitStock($m, $stock, $this->store, ['invoice_number' => 'INV-77']);
        $this->assertSame('upload', $r->source);
        $this->assertSame('2027-06-30', InventoryBatch::on('tenant')->where('lot_number', 'S99')->first()->expiry_date->toDateString());
        $this->assertStringContainsString('lot number and expiry', $imp->previewStock($m, "code,quantity\nSALB,5\n")['errors'][2]);
        $this->assertSame(InventoryImporter::expiry('2027-02'), '2027-02-28');
    }

    public function test_migration_moves_existing_stock_into_an_opening_batch(): void
    {
        // Roll back to just before the inventory migration, however many migrations came after it.
        $steps = DB::connection('tenant')->table('migrations')->where('migration', '>=', '2026_12_05_000001')->count();
        Artisan::call('migrate:rollback', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--step' => $steps, '--force' => true]);
        $db = DB::connection('tenant');
        $cat = $db->table('inventory_categories')->insertGetId(['name' => 'Medications', 'code' => 'MEDS', 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = $db->table('inventory_items')->insertGetId(['category_id' => $cat, 'name' => 'Old Paracetamol', 'code' => 'OLD-PARA', 'unit' => 'bottle',
            'quantity_on_hand' => 37, 'reorder_level' => 5, 'reorder_quantity' => 10, 'unit_cost' => 400, 'is_active' => true,
            'track_expiry' => true, 'expiry_date' => '2027-03-31', 'created_at' => now(), 'updated_at' => now()]);
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);

        $item = InventoryItem::on('tenant')->find($id);
        $this->assertSame('medicine', $item->item_type);
        $batch = InventoryBatch::on('tenant')->where('item_id', $id)->first();
        $this->assertSame('OPENING', $batch->lot_number);
        $this->assertSame('2027-03-31', $batch->expiry_date->toDateString());
        $store = InventoryLocation::on('tenant')->where('branch_id', $this->branch)->where('name', 'Main store')->first();
        $this->assertSame(37, (int) InventoryStock::on('tenant')->where('batch_id', $batch->id)->where('location_id', $store->id)->value('quantity'));
        $this->assertSame(1, InventoryMovement::on('tenant')->where('type', 'opening')->count());
    }

    public function test_stock_never_goes_negative_even_with_full_permissions(): void
    {
        $item = $this->item(['item_type' => 'consumable']);
        $batch = InventoryBatch::on('tenant')->create(['item_id' => $item->id, 'lot_number' => 'L1', 'unit_cost' => 10]);
        InventoryStock::on('tenant')->create(['item_id' => $item->id, 'batch_id' => $batch->id, 'location_id' => $this->store->id, 'quantity' => 5]);
        $all = $this->user(['inventory.view', 'inventory.count', 'inventory.manage', 'inventory.controlled']);
        foreach ([fn () => $this->svc()->consume($all, $item, $this->store, 6, 'x'),
                  fn () => $this->svc()->transfer($all, $item, $this->store, $this->room, 6),
                  fn () => $this->svc()->requestAdjustment($all, $batch, $this->store, 'adjust', -6, 'lost')] as $try) {
            try { $try(); $this->fail('allowed negative stock'); } catch (InventoryException) {}
        }
        $this->assertSame(5, $this->qty($item, $this->store));
    }
}
