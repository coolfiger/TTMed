<?php

namespace App\Livewire\Tenant\Documents;

use App\Documents\PatientFiles;
use App\Models\Tenant\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Compare files": pick any two files from this patient's record (X-rays from different visits,
 * scanned reports, lab results) and view them side by side with zoom and pan.
 * The file list is built server-side with each file type's permission; viewing goes through
 * the authenticated patient-file route.
 */
class FileCompare extends Component
{
    #[Locked] public int $patientId;
    public bool $open = false;
    public array $preselect = [];

    public function mount(int $patientId): void
    {
        abort_unless(PatientFiles::canCompare(Auth::guard('tenant')->user()), 403);
        $this->patientId = Patient::findOrFail($patientId)->id;
    }

    #[On('open-file-compare')]
    public function openFor(int $patientId, array $select = []): void
    {
        if ($patientId !== $this->patientId) return;   // another patient's viewer on the page
        $this->preselect = array_values(array_slice(array_filter($select, 'is_string'), 0, 2));
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
        $this->preselect = [];
    }

    public function render(PatientFiles $files)
    {
        $list = $this->open ? $files->list(Auth::guard('tenant')->user(), $this->patientId) : collect();
        $keys = $list->pluck('key')->all();
        return view('livewire.tenant.documents.file-compare', [
            'files' => $list->values()->all(),
            'chosen' => array_values(array_intersect($this->preselect, $keys)),
        ]);
    }
}
