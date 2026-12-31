<?php

namespace App\Livewire\Tenant\Labs;

use App\Labs\LabException;
use App\Labs\LabWorkflow;
use App\Models\Tenant\LabPanel;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Order labs" for one patient: search tests, one-click panels, running price, collect now or
 * schedule for a date. Used on the doctor's and nurse's screens and on the Labs page.
 *
 * <livewire:tenant.labs.order-labs :patient-id="$id" :encounter-id="$encounterId" />
 */
class OrderLabs extends Component
{
    #[Locked] public int $patientId;
    #[Locked] public ?int $encounterId = null;

    public string $search = '';
    public array $testIds = [];
    public array $panelIds = [];
    public string $when = 'now';          // now, date
    public string $scheduledFor = '';
    public string $priority = 'routine';
    public string $clinicalNotes = '';
    public string $instructions = '';
    public bool $repeat = false;
    public int $repeatEvery = 3;
    public string $repeatUnit = 'month';
    public ?int $repeatTimes = null;
    public string $error = '';
    public ?string $placed = null;
    public ?int $placedOrderId = null;

    public function mount(int $patientId, ?int $encounterId = null): void
    {
        abort_unless(LabWorkflow::canOrder(Auth::guard('tenant')->user()), 403);
        $this->patientId = Patient::on('tenant')->findOrFail($patientId)->id;
        $this->encounterId = $encounterId;
        $this->scheduledFor = today()->addDay()->toDateString();
    }

    public function toggleTest(int $id): void
    {
        $this->testIds = in_array($id, $this->testIds, true) ? array_values(array_diff($this->testIds, [$id])) : [...$this->testIds, $id];
        $this->placed = null;
    }

    public function togglePanel(int $id): void
    {
        $this->panelIds = in_array($id, $this->panelIds, true) ? array_values(array_diff($this->panelIds, [$id])) : [...$this->panelIds, $id];
        $this->placed = null;
    }

    public function place(LabWorkflow $labs): void
    {
        $this->error = '';
        $user = Auth::guard('tenant')->user();
        abort_unless(LabWorkflow::canOrder($user), 403);
        $this->validate([
            'priority' => 'in:routine,stat',
            'when' => 'in:now,date',
            'scheduledFor' => 'required_if:when,date|nullable|date',
            'clinicalNotes' => 'nullable|string|max:2000',
            'instructions' => 'nullable|string|max:2000',
            'repeatEvery' => 'required_if:repeat,true|integer|min:1|max:52',
            'repeatUnit' => 'in:week,month',
            'repeatTimes' => 'nullable|integer|min:1|max:99',
        ], [], ['scheduledFor' => 'collection date', 'repeatEvery' => 'how often', 'repeatTimes' => 'number of times']);
        try {
            $order = $labs->order($user, Patient::on('tenant')->findOrFail($this->patientId), $this->testIds, $this->panelIds,
                $this->encounterId, $this->when === 'date' ? $this->scheduledFor : null, $this->priority, $this->clinicalNotes, $this->instructions);
        } catch (LabException $e) {
            $this->error = $e->getMessage();
            return;
        }
        $this->placed = $order->order_number . ($order->scheduled_for ? ' scheduled for ' . $order->scheduled_for->format('l j M') : ' placed');
        if ($this->repeat) {
            try {
                $standing = app(\App\Labs\StandingOrders::class)->create($user, Patient::on('tenant')->findOrFail($this->patientId), $this->testIds, $this->panelIds,
                    $this->repeatEvery, $this->repeatUnit, \App\Labs\StandingOrders::next($order->scheduled_for ?? today(), $this->repeatEvery, $this->repeatUnit),
                    $this->repeatTimes ? $this->repeatTimes - 1 : null, $this->clinicalNotes, $this->instructions);
                $order->update(['standing_order_id' => $standing->id]);
                $this->placed .= '. Repeats every ' . ($this->repeatEvery === 1 ? $this->repeatUnit : "{$this->repeatEvery} {$this->repeatUnit}s")
                    . ', next due ' . $standing->next_due->format('j M Y');
            } catch (LabException $e) {
                $this->error = 'The order was placed, but the repeat could not be set up: ' . $e->getMessage();
            }
        }
        $this->placedOrderId = $order->id;
        $this->reset('testIds', 'panelIds', 'search', 'clinicalNotes', 'instructions', 'priority', 'when', 'repeat', 'repeatTimes');
        $this->dispatch('lab-ordered', orderId: $order->id);
    }

    public function collectNow(LabWorkflow $labs): void
    {
        $this->error = '';
        $order = \App\Models\Tenant\LabOrder::on('tenant')->where('patient_id', $this->patientId)->findOrFail($this->placedOrderId);
        try {
            $labs->collect(Auth::guard('tenant')->user(), $order);
        } catch (LabException $e) {
            $this->error = $e->getMessage();
            return;
        }
        $this->placed = $order->order_number . ': specimen collected and charged to the visit.';
        $this->placedOrderId = null;
        $this->dispatch('lab-ordered', orderId: $order->id);
    }

    public function render()
    {
        $q = trim($this->search);
        $tests = LabTest::on('tenant')->with('service:id,price')->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->orderBy('category_id')->orderBy('name')->limit($q === '' ? 0 : 25)->get();
        $panels = LabPanel::on('tenant')->with('service:id,price')->where('is_active', true)->orderBy('name')
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))->get();
        $chosenTests = LabTest::on('tenant')->with('service:id,price')->whereIn('id', $this->testIds)->get();
        $chosenPanels = LabPanel::on('tenant')->with('service:id,price')->whereIn('id', $this->panelIds)->get();
        $chosen = $chosenPanels->map(fn ($p) => ['kind' => 'panel', 'id' => $p->id, 'name' => $p->name, 'price' => (int) $p->service?->price, 'in_house' => $p->isInHouse(), 'fasting' => $p->fasting])
            ->concat($chosenTests->map(fn ($t) => ['kind' => 'test', 'id' => $t->id, 'name' => $t->name, 'price' => (int) $t->service?->price, 'in_house' => $t->isInHouse(), 'fasting' => $t->fasting]));
        return view('livewire.tenant.labs.order-labs', [
            'tests' => $tests, 'panels' => $panels, 'chosen' => $chosen,
            'total' => $chosen->sum('price'), 'unpriced' => $chosen->where('price', 0)->count(),
            'fasting' => $chosen->contains('fasting', true),
            'canCollect' => LabWorkflow::canCollect(Auth::guard('tenant')->user()),
            'patient' => Patient::on('tenant')->find($this->patientId, ['id', 'first_name', 'last_name', 'patient_number']),
        ]);
    }
}
