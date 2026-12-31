<?php

namespace App\Livewire\Tenant\Labs;

use App\Labs\LabResults;
use App\Labs\LabWorkflow;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabResult;
use App\Models\Tenant\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A patient's lab results over time: each test's latest value, its trend, and every order. */
#[Layout('layouts.app-workspace')]
class PatientLabResults extends Component
{
    #[Locked] public int $patientId;
    public ?string $openTest = null;

    public function mount(int $id): void
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u && ($u->hasPermission('patients.view') || LabWorkflow::canOrder($u) || LabResults::canEnter($u) || LabResults::canReview($u)), 403);
        $this->patientId = Patient::on('tenant')->findOrFail($id)->id;
    }

    public function setStanding(int $id, string $status): void
    {
        $s = \App\Models\Tenant\LabStandingOrder::on('tenant')->where('patient_id', $this->patientId)->findOrFail($id);
        try {
            app(\App\Labs\StandingOrders::class)->setStatus(Auth::guard('tenant')->user(), $s, $status);
        } catch (\App\Labs\LabException $e) {
            $this->addError('standing', $e->getMessage());
        }
    }

    public function render()
    {
        $results = LabResult::on('tenant')->where('patient_id', $this->patientId)->orderByDesc('result_datetime')->get();
        $tests = $results->groupBy(fn ($r) => $r->test_code ?: $r->test_name)->map(function ($rs, $code) {
            $hist = $rs->sortBy('result_datetime')->values();
            $nums = $hist->map(fn ($r) => preg_match('/-?\d+(?:\.\d+)?/', (string) $r->value, $m) ? (float) $m[0] : null)->filter(fn ($n) => $n !== null)->values();
            return ['code' => $code, 'name' => $rs->first()->test_name, 'latest' => $rs->first(), 'count' => $rs->count(), 'history' => $hist, 'numbers' => $nums];
        })->sortBy('name')->values();
        return view('livewire.tenant.labs.patient-lab-results', [
            'patient' => Patient::on('tenant')->find($this->patientId),
            'tests' => $tests,
            'orders' => LabOrder::on('tenant')->with('items')->where('patient_id', $this->patientId)->latest('id')->limit(30)->get(),
            'standing' => \App\Models\Tenant\LabStandingOrder::on('tenant')->with('orderedBy:id,name')->where('patient_id', $this->patientId)->where('status', '!=', 'ended')->get(),
            'canOrder' => LabWorkflow::canOrder(Auth::guard('tenant')->user()),
        ]);
    }
}
