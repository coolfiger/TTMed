<?php

namespace App\Livewire\Tenant\Labs;

use App\Models\Tenant\LabPanel;
use App\Models\Tenant\LabPartner;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\LabTestCategory;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Settings → Lab tests & prices: each test and panel's price (its price-list item), whether it
 * is done in-house or sent to an outside lab (which changes its workflow), the usual outside
 * lab, fasting, turnaround and whether it can be ordered. Plus the centre's outside labs.
 */
#[Layout('layouts.app-workspace')]
class LabCatalogueSettings extends Component
{
    #[Url] public string $tab = 'tests';
    #[Url] public string $search = '';
    #[Url] public string $category = '';
    #[Url] public string $filter = '';   // unpriced, in_house, external, inactive

    /** id => price in dollars as typed */
    public array $prices = [];
    public string $message = '';
    public string $error = '';

    // New test / outside lab
    public bool $adding = false;
    public array $new = ['name' => '', 'category_id' => '', 'specimen_type' => 'Blood', 'unit' => '', 'performed_by' => 'external', 'price' => ''];
    public array $partner = ['id' => null, 'name' => '', 'phone' => '', 'email' => '', 'address' => '', 'account_number' => ''];

    private function guard(): void
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u && ($u->hasPermission('lab.catalogue.manage') || $u->hasPermission('settings.manage')), 403);
    }

    public function mount(): void
    {
        $this->guard();
        $this->labelSize = (string) app(\App\Services\CentreSettingsService::class)->get('lab.label_size', '50x25');
    }

    private function model(string $kind, int $id): LabTest|LabPanel
    {
        return $kind === 'panel' ? LabPanel::on('tenant')->with('service')->findOrFail($id) : LabTest::on('tenant')->with('service')->findOrFail($id);
    }

    public function savePrice(string $kind, int $id): void
    {
        $this->guard();
        $this->reset('message', 'error');
        $m = $this->model($kind, $id);
        $raw = trim((string) ($this->prices["{$kind}-{$id}"] ?? ''));
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', str_replace(',', '', $raw))) {
            $this->error = "Enter a price like 150 or 150.00 for {$m->name}.";
            return;
        }
        $cents = (int) round((float) str_replace(',', '', $raw) * 100);
        $old = (int) $m->service?->price;
        if (!$m->service) {
            $this->error = "{$m->name} isn't linked to the price list.";
            return;
        }
        $m->service->update(['price' => $cents]);
        app(AuditService::class)->logTenant('lab.price_changed', 'Service', $m->service_id, ['price' => $old], ['price' => $cents], "Price of {$m->name}");
        $this->message = "{$m->name}: TT$" . number_format($cents / 100, 2) . '.';
        unset($this->prices["{$kind}-{$id}"]);
    }

    public function setField(string $kind, int $id, string $field, $value): void
    {
        $this->guard();
        $this->reset('message', 'error');
        abort_unless(in_array($field, ['performed_by', 'partner_id', 'fasting', 'is_active', 'turnaround_hours'], true), 400);
        $m = $this->model($kind, $id);
        $value = match ($field) {
            'performed_by' => in_array($value, ['in_house', 'external'], true) ? $value : 'external',
            'partner_id' => $value !== '' && LabPartner::on('tenant')->whereKey((int) $value)->exists() ? (int) $value : null,
            'fasting', 'is_active' => (bool) $value,
            'turnaround_hours' => $value === '' ? null : max(1, min(720, (int) $value)),
        };
        if ($kind === 'panel' && $field === 'turnaround_hours') return;
        $old = $m->{$field};
        $m->update([$field => $value]);
        if ($field === 'is_active' && $m->service) $m->service->update(['is_active' => $value]);
        app(AuditService::class)->logTenant('lab.catalogue_changed', $kind === 'panel' ? 'LabPanel' : 'LabTest', $m->id, [$field => $old], [$field => $value], $m->name);
    }

    public function addTest(): void
    {
        $this->guard();
        $this->reset('message', 'error');
        $this->validate([
            'new.name' => 'required|string|min:2|max:150',
            'new.category_id' => 'nullable|integer',
            'new.specimen_type' => 'nullable|string|max:50',
            'new.unit' => 'nullable|string|max:30',
            'new.performed_by' => 'required|in:in_house,external',
            'new.price' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
        ], [], ['new.name' => 'test name', 'new.price' => 'price']);
        $db = DB::connection('tenant');
        $code = 'C' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $this->new['name']), 0, 10)) . random_int(10, 99);
        DB::connection('tenant')->transaction(function () use ($db, $code) {
            $svc = $db->table('services')->insertGetId(['category_id' => $db->table('service_categories')->where('code', 'laboratory')->value('id'), 'kind' => 'lab',
                'code' => 'LAB-' . $code, 'name' => $this->new['name'], 'price' => (int) round((float) ($this->new['price'] ?: 0) * 100), 'cost' => 0,
                'tax_rate' => 0, 'taxable' => false, 'is_active' => true, 'is_default' => false, 'sort_order' => 500, 'created_at' => now(), 'updated_at' => now()]);
            LabTest::on('tenant')->create(['name' => trim($this->new['name']), 'code' => $code, 'category_id' => $this->new['category_id'] ?: null,
                'specimen_type' => $this->new['specimen_type'] ?: null, 'unit' => $this->new['unit'] ?: null, 'performed_by' => $this->new['performed_by'],
                'service_id' => $svc, 'is_active' => true, 'is_system' => false]);
        });
        app(AuditService::class)->logTenant('lab.test_added', null, null, null, ['name' => $this->new['name']], 'Added lab test');
        $this->message = "Added {$this->new['name']}.";
        $this->reset('new', 'adding');
    }

    public function editPartner(?int $id = null): void
    {
        $this->guard();
        $p = $id ? LabPartner::on('tenant')->findOrFail($id) : null;
        $this->partner = $p ? $p->only(['id', 'name', 'phone', 'email', 'address', 'account_number']) : ['id' => null, 'name' => '', 'phone' => '', 'email' => '', 'address' => '', 'account_number' => ''];
        $this->adding = true;
    }

    public function savePartner(): void
    {
        $this->guard();
        $this->validate([
            'partner.name' => 'required|string|max:150', 'partner.phone' => 'nullable|string|max:30', 'partner.email' => 'nullable|email|max:150',
            'partner.address' => 'nullable|string|max:255', 'partner.account_number' => 'nullable|string|max:50',
        ], [], ['partner.name' => 'lab name']);
        $data = collect($this->partner)->except('id')->map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v)->all();
        $p = $this->partner['id'] ? tap(LabPartner::on('tenant')->findOrFail($this->partner['id']))->update($data) : LabPartner::on('tenant')->create($data + ['is_active' => true]);
        app(AuditService::class)->logTenant('lab.partner_saved', 'LabPartner', $p->id, null, ['name' => $p->name]);
        $this->message = "Saved {$p->name}.";
        $this->adding = false;
    }

    public ?string $newSecret = null;
    public ?int $secretFor = null;
    public array $matchOrder = [];
    public string $labelSize = '50x25';

    public function setFeed(int $id, bool $on, string $format = 'hl7_v2'): void
    {
        $this->guard();
        $p = LabPartner::on('tenant')->findOrFail($id);
        $p->update(['feed_enabled' => $on, 'feed_format' => in_array($format, ['hl7_v2', 'fhir_r4'], true) ? $format : 'hl7_v2']);
        if ($on && !$p->feed_secret) $this->newSecret($id);
        app(AuditService::class)->logTenant('lab.feed_' . ($on ? 'enabled' : 'disabled'), 'LabPartner', $p->id, null, ['format' => $p->feed_format], "Results feed for {$p->name}");
    }

    /** A new signing secret, shown once. Giving it to the lab replaces the old one. */
    public function newSecret(int $id): void
    {
        $this->guard();
        $p = LabPartner::on('tenant')->findOrFail($id);
        $secret = bin2hex(random_bytes(24));
        $p->update(['feed_secret' => $secret]);
        $this->newSecret = $secret;
        $this->secretFor = $p->id;
        app(AuditService::class)->logTenant('lab.feed_secret_changed', 'LabPartner', $p->id, null, null, "New feed secret for {$p->name}");
    }

    public function matchMessage(int $messageId): void
    {
        $this->guard();
        $this->reset('message', 'error');
        $num = trim((string) ($this->matchOrder[$messageId] ?? ''));
        $order = \App\Models\Tenant\LabOrder::on('tenant')->where('order_number', $num)->first();
        if (!$order) {
            $this->error = "There's no order {$num}.";
            return;
        }
        try {
            $r = app(\App\Labs\LabFeed::class)->matchManually($messageId, $order, Auth::guard('tenant')->id());
            $this->message = "Matched to {$order->order_number}: {$r['count']} results added.";
        } catch (\App\Labs\LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveLabelSize(): void
    {
        $this->guard();
        abort_unless(array_key_exists($this->labelSize, \App\Labs\LabPrint::LABEL_SIZES), 400);
        app(\App\Services\CentreSettingsService::class)->set('lab.label_size', $this->labelSize);
        $this->message = 'Label size saved.';
    }

    public function togglePartner(int $id): void
    {
        $this->guard();
        $p = LabPartner::on('tenant')->findOrFail($id);
        $p->update(['is_active' => !$p->is_active]);
    }

    public function render()
    {
        $apply = function ($q) {
            if (($t = trim($this->search)) !== '') $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%"));
            match ($this->filter) {
                'unpriced' => $q->whereHas('service', fn ($s) => $s->where('price', 0)),
                'in_house' => $q->where('performed_by', 'in_house'),
                'external' => $q->where('performed_by', 'external'),
                'inactive' => $q->where('is_active', false),
                default => null,
            };
            return $q;
        };
        $tests = $this->tab === 'tests'
            ? $apply(LabTest::on('tenant')->with(['service:id,price', 'category:id,name']))
                ->when($this->category !== '', fn ($q) => $q->where('category_id', (int) $this->category))->orderBy('category_id')->orderBy('name')->get()
            : collect();
        $panels = $this->tab === 'panels' ? $apply(LabPanel::on('tenant')->with(['service:id,price', 'tests:id,name']))->orderBy('name')->get() : collect();
        $unpriced = LabTest::on('tenant')->where('is_active', true)->whereHas('service', fn ($s) => $s->where('price', 0))->count()
            + LabPanel::on('tenant')->where('is_active', true)->whereHas('service', fn ($s) => $s->where('price', 0))->count();
        return view('livewire.tenant.labs.lab-catalogue-settings', [
            'tests' => $tests, 'panels' => $panels, 'unpriced' => $unpriced,
            'categories' => LabTestCategory::on('tenant')->orderBy('sort_order')->get(['id', 'name']),
            'partners' => LabPartner::on('tenant')->orderBy('name')->get(),
            'messages' => $this->tab === 'partners' ? DB::connection('tenant')->table('lab_inbound_messages')->orderByDesc('id')->limit(25)
                ->get(['id', 'partner_id', 'format', 'status', 'lab_order_id', 'order_reference', 'results_count', 'error', 'created_at']) : collect(),
        ]);
    }
}
