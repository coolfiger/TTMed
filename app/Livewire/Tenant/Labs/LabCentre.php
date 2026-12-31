<?php

namespace App\Livewire\Tenant\Labs;

use App\Labs\LabException;
use App\Labs\LabWorkflow;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabPartner;
use App\Models\Tenant\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Labs (menu): the worklist. Orders by stage, which differs for in-house and outside-lab tests:
 * to collect → (in-house: being done here) or (outside: to send → at the lab) → results in.
 */
#[Layout('layouts.app-workspace')]
class LabCentre extends Component
{
    use WithPagination;

    #[Url] public string $stage = 'to_collect';
    #[Url] public string $search = '';
    public bool $mine = false;

    public ?int $newPatientId = null;
    public string $patientSearch = '';
    public bool $showNew = false;

    public ?int $sendingId = null;
    public string $partnerId = '';
    public ?int $cancellingId = null;
    public string $cancelReason = '';
    public string $message = '';
    public string $error = '';

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function mount(): void
    {
        $u = $this->user();
        abort_unless($u && (LabWorkflow::canOrder($u) || LabWorkflow::canCollect($u) || $u->hasPermission('lab.results.acknowledge')), 403);
        // Standing orders coming due show up even if the nightly job hasn't run yet.
        try {
            app(\App\Labs\StandingOrders::class)->generate();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function updatingStage(): void { $this->resetPage(); }
    public function updatingSearch(): void { $this->resetPage(); }

    #[On('lab-ordered')]
    public function refreshAfterOrder(): void
    {
        $this->message = 'Lab order saved.';
    }

    public function startNew(): void
    {
        abort_unless(LabWorkflow::canOrder($this->user()), 403);
        $this->showNew = !$this->showNew;
        $this->reset('newPatientId', 'patientSearch');
    }

    public function pickPatient(int $id): void
    {
        $this->newPatientId = Patient::on('tenant')->findOrFail($id)->id;
    }

    private function order(int $id): LabOrder
    {
        return LabOrder::on('tenant')->with('items')->findOrFail($id);
    }

    public function collect(int $id, LabWorkflow $labs): void
    {
        $this->reset('message', 'error');
        try {
            $o = $labs->collect($this->user(), $this->order($id));
            $this->message = "{$o->order_number}: specimen collected" . ($o->invoice_id ? ' and added to a lab bill for reception.' : ' and charged to the visit.');
        } catch (LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function startSend(int $id): void
    {
        $this->sendingId = $this->sendingId === $id ? null : $id;
        $o = $this->order($id);
        $this->partnerId = (string) ($o->partner_id ?: ($o->items->firstWhere('partner_id')?->partner_id ?? LabPartner::on('tenant')->where('is_active', true)->value('id') ?? ''));
    }

    public function send(LabWorkflow $labs): void
    {
        $this->reset('message', 'error');
        try {
            $o = $labs->send($this->user(), $this->order((int) $this->sendingId), $this->partnerId !== '' ? (int) $this->partnerId : null);
            $this->message = "{$o->order_number} marked as sent" . ($o->partner_id ? ' to ' . LabPartner::on('tenant')->find($o->partner_id)?->name : '') . '.';
            $this->sendingId = null;
        } catch (LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function startCancel(int $id): void
    {
        $this->cancellingId = $this->cancellingId === $id ? null : $id;
        $this->cancelReason = '';
    }

    public function cancel(LabWorkflow $labs): void
    {
        $this->reset('message', 'error');
        try {
            $o = $labs->cancel($this->user(), $this->order((int) $this->cancellingId), $this->cancelReason);
            $this->message = "{$o->order_number} cancelled.";
            $this->cancellingId = null;
        } catch (LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** Orders that belong in a stage, as a query (stages depend on dates and on where tests are done). */
    private function stageQuery(string $stage)
    {
        $q = LabOrder::on('tenant')->with(['items', 'patient:id,first_name,last_name,patient_number', 'orderedBy:id,name', 'partner:id,name']);
        $branch = $this->user()->branch_id;
        if ($branch) $q->where(fn ($w) => $w->where('branch_id', $branch)->orWhereNull('branch_id'));
        $external = fn ($w) => $w->where('performed_by', '!=', 'in_house');
        return match ($stage) {
            'to_collect' => $q->where('status', 'pending')->where(fn ($w) => $w->whereNull('scheduled_for')->orWhereDate('scheduled_for', '<=', today())),
            'scheduled' => $q->where('status', 'pending')->whereDate('scheduled_for', '>', today()),
            'to_send' => $q->where('status', 'specimen_collected')->whereHas('items', $external),
            'in_house' => $q->where('status', 'specimen_collected')->whereDoesntHave('items', $external),
            'at_lab' => $q->whereIn('status', ['sent_to_lab', 'processing']),
            'results_in' => $q->whereIn('status', ['partial_results', 'results_received']),
            'reviewed' => $q->where('status', 'results_reviewed'),
            'cancelled' => $q->where('status', 'cancelled'),
            'overdue' => $q->whereIn('status', ['specimen_collected', 'sent_to_lab', 'processing'])->where('collected_at', '<=', now()->subHours(12)),
            default => $q,
        };
    }

    public function render()
    {
        $counts = [];
        foreach (array_keys(LabWorkflow::STAGES) as $s) {
            if (!in_array($s, ['reviewed', 'cancelled'], true)) $counts[$s] = $this->stageQuery($s)->count();
        }
        $overdueIds = $this->stageQuery('overdue')->with('items.test')->get()->filter(fn ($o) => \App\Labs\LabResults::isOverdue($o))->pluck('id');
        $counts['overdue'] = $overdueIds->count();
        $q = $this->stage === 'overdue'
            ? $this->stageQuery('all')->whereIn('id', $overdueIds)
            : $this->stageQuery(array_key_exists($this->stage, LabWorkflow::STAGES) ? $this->stage : 'all');
        $q->with('results:id,lab_order_id,is_critical');
        if ($this->mine) $q->where('ordered_by', $this->user()->id);
        if (($t = trim($this->search)) !== '') {
            $q->where(fn ($w) => $w->where('order_number', 'like', "%{$t}%")
                ->orWhereHas('patient', fn ($p) => $p->search($t)));
        }
        $q->orderByRaw($this->stage === 'scheduled' ? 'scheduled_for asc' : "CASE WHEN order_type = 'stat' THEN 0 ELSE 1 END")->orderBy('id', $this->stage === 'to_collect' ? 'asc' : 'desc');

        $patients = $this->showNew && !$this->newPatientId && mb_strlen(trim($this->patientSearch)) >= 2
            ? Patient::on('tenant')->search(trim($this->patientSearch))->where('is_active', true)->limit(8)->get(['id', 'first_name', 'last_name', 'patient_number', 'date_of_birth'])
            : collect();

        $u = $this->user();
        return view('livewire.tenant.labs.lab-centre', [
            'orders' => $q->paginate(25), 'counts' => $counts, 'patients' => $patients,
            'partners' => LabPartner::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canOrder' => LabWorkflow::canOrder($u), 'canCollect' => LabWorkflow::canCollect($u),
            'canManage' => $u->hasPermission('lab.catalogue.manage') || $u->hasPermission('settings.manage'),
        ]);
    }
}
