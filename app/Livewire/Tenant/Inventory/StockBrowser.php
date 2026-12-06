<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\BoxTracking;
use App\Inventory\StockService;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\InventoryAdjustment;
use App\Models\Tenant\InventoryBatch;
use App\Models\Tenant\InventoryCategory;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLevel;
use App\Models\Tenant\InventoryMovement;
use App\Models\Tenant\InventoryOpenPack;
use App\Models\Tenant\InventoryStock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StockBrowser extends Component
{
    use InventoryContext, WithPagination;

    public int $branchId = 0;

    #[Url(as: 'q')] public string $search = '';
    #[Url] public string $type = '';
    #[Url] public int $category = 0;
    #[Url] public int $locationId = 0;
    #[Url] public string $flag = '';

    #[Url(as: 'item')] public ?int $itemId = null;

    // Action form
    public string $action = '';
    public array $f = [];
    public array $levels = [];

    public function mount(int $branchId = 0): void
    {
        $this->user();
        $this->branchId = $branchId;
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'type', 'category', 'locationId', 'flag'], true)) $this->resetPage();
    }

    public function open(int $id): void
    {
        $this->itemId = $id;
        $this->action = '';
        $this->reset('flash', 'flashError');
        $this->loadLevels();
    }

    public function close(): void
    {
        $this->itemId = null;
        $this->action = '';
    }

    public function startAction(string $a, ?int $stockId = null): void
    {
        $this->reset('flash', 'flashError');
        $need = ['use' => 'inventory.count', 'open' => 'inventory.count', 'move' => 'inventory.count', 'adjust' => 'inventory.count', 'levels' => 'inventory.manage'][$a] ?? null;
        if (!$need || !$this->can($need)) return;
        $this->action = $a;
        $locs = $this->locations($this->branchId);
        $this->f = ['location' => $locs->first()?->id, 'from' => $locs->first()?->id, 'to' => $locs->skip(1)->first()?->id,
            'qty' => 1, 'note' => '', 'stock_id' => $stockId, 'kind' => 'adjust', 'direction' => 'down', 'reason' => 'damaged',
            'disposal' => '', 'witness' => ''];
        if ($a === 'levels') $this->loadLevels();
    }

    private function item(): InventoryItem
    {
        return InventoryItem::on('tenant')->findOrFail($this->itemId);
    }

    public function doUse(StockService $svc): void
    {
        $this->validate(['f.location' => 'required|integer', 'f.qty' => 'required|integer|min:1|max:100000', 'f.note' => 'required|string|max:200'],
            [], ['f.note' => 'what it was used for', 'f.qty' => 'quantity']);
        $item = $this->item();
        if ($this->attempt(fn () => $svc->consume($this->user(), $item, $this->location((int) $this->f['location']), (int) $this->f['qty'], $this->f['note']),
            "Recorded {$this->f['qty']} {$item->unit} of {$item->name} as used.")) $this->action = '';
    }

    public function doOpen(BoxTracking $box): void
    {
        $this->validate(['f.location' => 'required|integer', 'f.qty' => 'required|integer|min:1|max:50', 'f.note' => 'nullable|string|max:200'], [], ['f.qty' => 'number of boxes']);
        $item = $this->item();
        $loc = $this->location((int) $this->f['location']);
        $n = (int) $this->f['qty'];
        if ($this->attempt(fn () => $box->open($this->user(), $item, $loc, $n, $this->f['note'] ?: null),
            "Opened {$n} {$item->unit}" . ($n > 1 ? 'es' : '') . " of {$item->name} at {$loc->name}. It's now listed as in use.")) $this->action = '';
    }

    public function finishBox(int $packId, BoxTracking $box): void
    {
        $pack = InventoryOpenPack::on('tenant')->with('location')->where('item_id', $this->itemId)->findOrFail($packId);
        $this->attempt(fn () => $box->finish($this->user(), $pack), 'Marked finished.');
    }

    public function doMove(StockService $svc): void
    {
        $this->validate(['f.from' => 'required|integer', 'f.to' => 'required|integer|different:f.from', 'f.qty' => 'required|integer|min:1|max:1000000'],
            ['f.to.different' => 'Choose a different destination.'], ['f.qty' => 'quantity']);
        $item = $this->item();
        $from = $this->location((int) $this->f['from']);
        $to = $this->location((int) $this->f['to']);
        if ($this->attempt(fn () => $svc->transfer($this->user(), $item, $from, $to, (int) $this->f['qty'], null, $this->f['note'] ?: null),
            "Moved {$this->f['qty']} {$item->unit} from {$from->name} to {$to->name} (earliest expiry first).")) $this->action = '';
    }

    public function doAdjust(StockService $svc): void
    {
        $this->validate([
            'f.stock_id' => 'required|integer', 'f.kind' => 'required|in:adjust,write_off', 'f.qty' => 'required|integer|min:1|max:1000000',
            'f.reason' => 'required|in:' . implode(',', array_keys(InventoryAdjustment::REASONS)), 'f.note' => 'nullable|string|max:500',
            'f.disposal' => 'nullable|in:' . implode(',', array_keys(InventoryAdjustment::DISPOSAL)), 'f.witness' => 'nullable|string|max:120',
        ], [], ['f.stock_id' => 'batch', 'f.qty' => 'quantity']);
        $row = InventoryStock::on('tenant')->where('item_id', $this->itemId)->findOrFail((int) $this->f['stock_id']);
        $change = (int) $this->f['qty'] * ($this->f['kind'] === 'write_off' || $this->f['direction'] === 'down' ? -1 : 1);
        $adj = null;
        if ($this->attempt(function () use ($svc, $row, $change, &$adj) {
            $adj = $svc->requestAdjustment($this->user(), InventoryBatch::on('tenant')->findOrFail($row->batch_id), $this->location($row->location_id),
                $this->f['kind'], $change, $this->f['reason'], ['notes' => $this->f['note'] ?: null, 'disposal_method' => $this->f['disposal'] ?: null, 'witness' => $this->f['witness'] ?: null]);
        }, 'Done.')) {
            $this->flash = $adj->status === 'applied' ? 'Stock updated.' : 'Sent for approval by an inventory master. Stock changes once it is approved.';
            $this->action = '';
        }
    }

    public function setBatchStatus(int $batchId, string $status, StockService $svc): void
    {
        $batch = InventoryBatch::on('tenant')->where('item_id', $this->itemId)->findOrFail($batchId);
        $label = ['quarantined' => 'quarantined (blocked from use)', 'recalled' => 'marked as recalled', 'active' => 'released for use'][$status] ?? $status;
        $this->attempt(fn () => $svc->setBatchStatus($this->user(), $batch, $status, 'Set from stock screen'), "Lot {$batch->lot_number} {$label}.");
    }

    private function loadLevels(): void
    {
        if (!$this->itemId) return;
        $set = InventoryLevel::on('tenant')->where('item_id', $this->itemId)->get()->keyBy('location_id');
        $this->levels = [];
        foreach ($this->locations($this->branchId) as $l) {
            $this->levels[$l->id] = ['min' => $set[$l->id]->min_level ?? '', 'max' => $set[$l->id]->max_level ?? ''];
        }
    }

    public function saveLevels(): void
    {
        abort_unless($this->can('inventory.manage'), 403);
        $this->reset('flash', 'flashError');
        foreach ($this->levels as $locId => $lv) {
            $min = $lv['min'] === '' || $lv['min'] === null ? null : (int) $lv['min'];
            $max = $lv['max'] === '' || $lv['max'] === null ? null : (int) $lv['max'];
            if (($min !== null && $min < 0) || ($max !== null && $max < 0) || ($min !== null && $max !== null && $max < $min)) {
                $this->flashError = 'Levels must be whole numbers, with the maximum at least the minimum.';
                return;
            }
            $this->location((int) $locId);
            if ($min === null && $max === null) {
                InventoryLevel::on('tenant')->where('item_id', $this->itemId)->where('location_id', $locId)->delete();
            } else {
                InventoryLevel::on('tenant')->updateOrCreate(['item_id' => $this->itemId, 'location_id' => $locId], ['min_level' => $min ?? 0, 'max_level' => $max]);
            }
        }
        $this->flash = 'Stock levels saved.';
        $this->action = '';
    }

    public function editItem(): void
    {
        $this->dispatch('inventory-edit-item', id: $this->itemId);
    }

    public function render()
    {
        $db = DB::connection('tenant');
        $today = CarbonImmutable::today()->toDateString();
        $locIds = $this->locationId ? [$this->locationId] : $this->locations($this->branchId)->pluck('id')->all();

        // Quantity, usable quantity and nearest usable expiry per item, within the chosen scope.
        $agg = $db->table('inventory_stock as s')->join('inventory_batches as b', 'b.id', '=', 's.batch_id')
            ->whereIn('s.location_id', $locIds ?: [0])->where('s.quantity', '>', 0)
            ->groupBy('s.item_id')
            ->selectRaw("s.item_id, SUM(s.quantity) as qty,
                SUM(CASE WHEN b.status = 'active' AND (b.expiry_date IS NULL OR b.expiry_date >= ?) THEN s.quantity ELSE 0 END) as usable,
                SUM(CASE WHEN b.expiry_date < ? THEN s.quantity ELSE 0 END) as expired,
                MIN(CASE WHEN b.status = 'active' AND b.expiry_date >= ? THEN b.expiry_date END) as next_expiry", [$today, $today, $today])
            ->get()->keyBy('item_id');

        $openCounts = InventoryOpenPack::on('tenant')->whereNull('finished_at')->whereIn('location_id', $locIds ?: [0])
            ->selectRaw('item_id, count(*) as n')->groupBy('item_id')->pluck('n', 'item_id');

        $query = InventoryItem::on('tenant')->with('category:id,name')->where('is_active', true)
            ->when($this->search !== '', function ($q) {
                $t = '%' . trim($this->search) . '%';
                $q->where(fn ($q) => $q->where('name', 'like', $t)->orWhere('code', 'like', $t)->orWhere('generic_name', 'like', $t)->orWhere('barcode', trim($this->search)));
            })
            ->when($this->type !== '', fn ($q) => $q->where('item_type', $this->type))
            ->when($this->category, fn ($q) => $q->where('category_id', $this->category))
            ->when($this->flag === 'controlled', fn ($q) => $q->where('is_controlled', true));

        $items = $query->orderBy('name')->get()->map(function ($i) use ($agg, $openCounts) {
            $a = $agg[$i->id] ?? null;
            $i->scope_qty = (int) ($a->qty ?? 0);
            $i->usable_qty = (int) ($a->usable ?? 0);
            $i->expired_qty = (int) ($a->expired ?? 0);
            $i->next_expiry = $a->next_expiry ?? null;
            $i->in_use = (int) ($openCounts[$i->id] ?? 0);
            $i->expiring = $i->next_expiry && $i->next_expiry <= now()->addDays($i->expiry_warn_days ?: 90)->toDateString();
            $i->low = $i->reorder_level > 0 && $i->usable_qty <= $i->reorder_level;
            return $i;
        })->filter(fn ($i) => match ($this->flag) {
            'low' => $i->low && $i->usable_qty > 0,
            'out' => $i->usable_qty <= 0,
            'expiring' => $i->expiring,
            'expired' => $i->expired_qty > 0,
            'in_stock' => $i->scope_qty > 0,
            default => $this->locationId ? $i->scope_qty > 0 : true,
        })->values();

        $page = $this->getPage();
        $perPage = 50;
        $paged = new \Illuminate\Pagination\LengthAwarePaginator($items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page);

        $detail = null;
        if ($this->itemId && ($item = InventoryItem::on('tenant')->with(['category:id,name', 'supplierRef:id,name'])->find($this->itemId))) {
            $detail = [
                'item' => $item,
                'stock' => InventoryStock::on('tenant')->with(['batch', 'location.branch:id,name'])->where('item_id', $item->id)
                    ->whereIn('location_id', $this->locations($this->branchId)->pluck('id')->all() ?: [0])->where('quantity', '>', 0)->get()
                    ->sortBy(fn ($s) => [$s->batch->expiry_date?->format('Y-m-d') ?? '9999', $s->location->name])->values(),
                'movements' => InventoryMovement::on('tenant')->with(['batch:id,lot_number', 'location:id,name', 'performer:id,name'])
                    ->where('item_id', $item->id)->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
                    ->orderByDesc('id')->limit(15)->get(),
                'pending' => InventoryAdjustment::on('tenant')->where('item_id', $item->id)->where('status', 'pending')->count(),
                'open' => $item->byBox() ? InventoryOpenPack::on('tenant')->with(['location:id,name', 'batch:id,lot_number', 'opener:id,name'])
                    ->where('item_id', $item->id)->whereNull('finished_at')
                    ->whereIn('location_id', $this->locations($this->branchId)->pluck('id')->all() ?: [0])->orderBy('opened_at')->get() : collect(),
                'lifespan' => $item->byBox() ? app(BoxTracking::class)->lifespan($item) : [],
            ];
        }

        return view('livewire.tenant.inventory.stock-browser', [
            'items' => $paged,
            'detail' => $detail,
            'categories' => InventoryCategory::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'locs' => $this->locations($this->branchId),
            'canCount' => $this->can('inventory.count'),
            'canManage' => $this->can('inventory.manage'),
            'canControlled' => $this->can('inventory.controlled'),
        ]);
    }
}
