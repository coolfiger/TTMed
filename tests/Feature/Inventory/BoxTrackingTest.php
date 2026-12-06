<?php

namespace Tests\Feature\Inventory;

use App\Inventory\BoxTracking;
use App\Inventory\InventoryException;
use App\Inventory\InventorySettings;
use App\Inventory\StockService;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLevel;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryMovement;
use App\Models\Tenant\InventoryOpenPack;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\User;
use App\Purchasing\PurchasingService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BoxTrackingTest extends TestCase
{
    private InventoryLocation $store;
    private InventoryLocation $room;
    private InventoryItem $syringe;
    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $b = DB::connection('tenant')->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->store = InventoryLocation::on('tenant')->create(['branch_id' => $b, 'name' => 'Store', 'type' => 'store', 'is_active' => true]);
        $this->room = InventoryLocation::on('tenant')->create(['branch_id' => $b, 'name' => 'Room 1', 'type' => 'room', 'is_active' => true]);
        $this->syringe = InventoryItem::on('tenant')->create(['name' => 'Syringe 5ml', 'code' => 'SYR-5', 'unit' => 'syringe', 'item_type' => 'consumable',
            'pack_size' => 100, 'pack_unit' => 'box', 'unit_cost' => 35, 'reorder_level' => 250, 'reorder_quantity' => 1000, 'is_active' => true]);
        $this->master = $this->user(['inventory.view', 'inventory.count', 'inventory.manage', 'purchasing.view', 'purchasing.create', 'purchasing.receive']);
        app(StockService::class)->receive($this->master, $this->store, [['item_id' => $this->syringe->id, 'quantity' => 450, 'unit_cost' => 35]]);
        InventoryLevel::on('tenant')->create(['item_id' => $this->syringe->id, 'location_id' => $this->room->id, 'min_level' => 150, 'max_level' => 300]);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'T', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($u->id)->byDefault();
        return $u->fresh();
    }

    private function box(): BoxTracking { return app(BoxTracking::class); }

    public function test_convert_to_boxes_keeps_value_and_moves_part_box_to_in_use(): void
    {
        $item = $this->box()->convertToBoxes($this->master, $this->syringe);
        $this->assertTrue($item->byBox());
        $this->assertSame('box', $item->unit);
        $this->assertSame('syringe', $item->piece_unit);
        $this->assertSame(100, $item->pieces_per_pack);
        $this->assertSame(1, $item->pack_size);
        $this->assertSame(3500, $item->unit_cost);                 // $35.00 a box
        $this->assertSame(3, $item->reorder_level);                // 250 pieces → 3 boxes (rounded up)
        $this->assertSame(4, (int) InventoryStock::on('tenant')->where('item_id', $item->id)->sum('quantity'));
        $this->assertSame(4, $item->quantity_on_hand);
        $this->assertSame(1, InventoryOpenPack::on('tenant')->whereNull('finished_at')->count()); // the 50 left over
        $this->assertSame(2, InventoryLevel::on('tenant')->first()->min_level);
        $this->assertSame(1, InventoryMovement::on('tenant')->where('type', 'convert')->count());
        $this->assertSame('box of 100 syringe', $item->unitLabel());
    }

    public function test_open_and_finish_boxes(): void
    {
        $item = $this->box()->convertToBoxes($this->master, $this->syringe);
        $nurse = $this->user(['inventory.view', 'inventory.count']);
        $packs = $this->box()->open($nurse, $item, $this->store, 2, 'Room 1 trolley');
        $this->assertCount(2, $packs);
        $this->assertSame(2, (int) InventoryStock::on('tenant')->where('item_id', $item->id)->sum('quantity'));
        $this->assertSame(-2, (int) InventoryMovement::on('tenant')->where('type', 'open')->sum('quantity'));
        $this->box()->finish($nurse, $packs[0]);
        $this->assertNotNull($packs[0]->fresh()->finished_at);
        $this->assertCount(1, $this->box()->lifespan($item));
        try { $this->box()->finish($nurse, $packs[0]->fresh()); $this->fail(); } catch (InventoryException) {}
        try { $this->box()->open($nurse, $item, $this->store, 3); $this->fail(); } catch (InventoryException) {}  // only 2 left
        $this->expectException(InventoryException::class);
        $this->box()->open($nurse, InventoryItem::on('tenant')->create(['name' => 'Amox', 'code' => 'A', 'unit' => 'cap', 'item_type' => 'medicine', 'is_active' => true]), $this->store);
    }

    public function test_medicines_and_items_on_open_orders_cannot_be_converted(): void
    {
        $med = InventoryItem::on('tenant')->create(['name' => 'Para', 'code' => 'P', 'unit' => 'tablet', 'item_type' => 'medicine', 'pack_size' => 100, 'is_active' => true]);
        $this->assertNotEmpty($this->box()->blockers($med, 'pack'));
        $sup = InventorySupplier::on('tenant')->create(['name' => 'S', 'is_active' => true]);
        app(PurchasingService::class)->save($this->master, null, ['supplier_id' => $sup->id, 'location_id' => $this->store->id],
            [['item_id' => $this->syringe->id, 'order_unit' => 'pack', 'quantity' => 2, 'unit_cost' => 3500, 'vat_rate' => 12.5]]);
        $this->expectException(InventoryException::class);
        $this->box()->convertToBoxes($this->master, $this->syringe);
    }

    public function test_round_trip_back_to_units(): void
    {
        $item = $this->box()->convertToBoxes($this->master, $this->syringe);
        InventoryOpenPack::on('tenant')->whereNull('finished_at')->update(['finished_at' => now()]);
        $back = $this->box()->convertToUnits($this->master, $item);
        $this->assertSame('syringe', $back->unit);
        $this->assertSame(100, $back->pack_size);
        $this->assertSame(35, $back->unit_cost);
        $this->assertSame(400, $back->quantity_on_hand);   // the part box was used up as "in use"
    }

    public function test_settings_drive_limits_and_vat(): void
    {
        $s = app(CentreSettingsService::class);
        $s->set('purchasing.approval_limit', '100', 'integer');
        $s->set('purchasing.vat_standard', '15', 'string');
        $settings = app(InventorySettings::class);
        $this->assertSame(100, $settings->get('purchasing.approval_limit'));
        $this->assertSame(15.0, $settings->defaultVat('consumable'));
        $this->assertContains(15.0, $settings->vatRates());
        $sup = InventorySupplier::on('tenant')->create(['name' => 'S', 'is_active' => true]);
        $po = app(PurchasingService::class)->save($this->master, null, ['supplier_id' => $sup->id, 'location_id' => $this->store->id],
            [['item_id' => $this->syringe->id, 'order_unit' => 'unit', 'quantity' => 10, 'unit_cost' => 35, 'vat_rate' => 15]]);
        $this->assertSame('pending_approval', app(PurchasingService::class)->submit($this->master, $po)->status);  // over the TTD 1.00 limit
        $this->assertSame('syringe', $po->lines()->first()->unit_label);
    }
}
