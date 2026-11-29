<?php

namespace App\Livewire\Tenant\Specialty;

use App\Models\Tenant\Patient;
use App\Models\Tenant\SpecialtyRecord;
use App\Specialties\SpecialtyRegistry;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Read-only specialty history for a patient, grouped by module.
 *  mode 'context' → compact sections in the consultation Patient Context panel
 *  mode 'profile' → full list in the patient file "Specialty Records" tab
 * Shows every module that has records for the patient, plus the viewer's own enabled modules.
 */
class SpecialtyHistory extends Component
{
    #[Locked] public int $patientId;
    #[Locked] public string $mode = 'context';

    public ?int $viewingId = null;
    public array $expanded = [];

    public function mount(int $patientId, string $mode = 'context'): void
    {
        $this->patientId = $patientId;
        $this->mode = in_array($mode, ['context', 'profile'], true) ? $mode : 'context';
        abort_unless(SpecialtyRegistry::canView(Auth::guard('tenant')->user()), 403);
        Patient::on('tenant')->findOrFail($patientId);
    }

    #[On('specialty-record-saved')]
    public function refreshHistory(int $patientId = 0): void
    {
        // Re-render; Livewire does this automatically after the event.
    }

    public function view(int $id): void
    {
        SpecialtyRecord::on('tenant')->where('patient_id', $this->patientId)->findOrFail($id);
        $this->viewingId = $id;
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    public function toggle(string $moduleKey): void
    {
        $this->expanded[$moduleKey] = !($this->expanded[$moduleKey] ?? false);
    }

    public function render()
    {
        $records = SpecialtyRecord::on('tenant')
            ->with(['attendingDoctor:id,name', 'signedBy:id,name', 'recordedBy:id,name'])
            ->where('patient_id', $this->patientId)
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->get()
            ->groupBy('module_key');

        $modules = SpecialtyRegistry::all();
        $mine = array_keys(SpecialtyRegistry::forUser(Auth::guard('tenant')->user()));
        $keys = array_values(array_unique(array_merge($mine, $records->keys()->all())));
        $sections = [];
        foreach ($keys as $k) {
            if (!isset($modules[$k])) continue;
            $sections[] = ['module' => $modules[$k], 'records' => $records->get($k, collect())];
        }
        usort($sections, fn ($a, $b) => ($b['records']->first()?->recorded_at?->timestamp ?? 0) <=> ($a['records']->first()?->recorded_at?->timestamp ?? 0));

        $viewing = null;
        if ($this->viewingId) {
            $viewing = $records->flatten()->firstWhere('id', $this->viewingId);
        }

        return view('livewire.tenant.specialty.specialty-history', [
            'sections' => $sections,
            'viewing'  => $viewing,
            'viewingModule' => $viewing ? $modules[$viewing->module_key] ?? null : null,
        ]);
    }
}
