<?php

namespace App\Livewire\Tenant\Specialty;

use App\Models\Tenant\Patient;
use App\Models\Tenant\SpecialtyRecord;
use App\Services\SpecialtyRecordService;
use App\Specialties\ChartBuilder;
use App\Specialties\SpecialtyModule;
use App\Specialties\SpecialtyRegistry;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One specialty module for one patient.
 *  mode 'tab'     → patient file tab (history, charts, new records)
 *  mode 'consult' → consultation screen panel (records linked to the active encounter)
 * Locked props stop the browser from switching patient, module or encounter.
 */
class SpecialtyPanel extends Component
{
    #[Locked] public int $patientId;
    #[Locked] public string $moduleKey;
    #[Locked] public ?int $encounterId = null;
    #[Locked] public string $mode = 'tab';

    // Form state
    public ?string $formKey = null;
    public array $data = [];
    #[Locked] public ?int $editingId = null;
    #[Locked] public ?int $amendingId = null;
    public string $amendReason = '';

    // UI state
    public ?int $viewingId = null;
    public bool $showCharts = false;
    public bool $showAll = false;
    public string $flash = '';
    public string $error = '';

    public function mount(int $patientId, string $moduleKey, ?int $encounterId = null, string $mode = 'tab'): void
    {
        $this->patientId   = $patientId;
        $this->moduleKey   = $moduleKey;
        $this->encounterId = $encounterId;
        $this->mode        = in_array($mode, ['tab', 'consult'], true) ? $mode : 'tab';
        $this->showCharts  = $this->mode === 'tab';

        abort_unless($this->module() !== null, 404);
        abort_unless(SpecialtyRegistry::canView(Auth::guard('tenant')->user()), 403);
        $this->patient(); // 404 if the patient is not in this tenant
    }

    private function module(): ?SpecialtyModule
    {
        return SpecialtyRegistry::find($this->moduleKey);
    }

    private function patient(): Patient
    {
        return Patient::on('tenant')->findOrFail($this->patientId);
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function canRecord(): bool
    {
        return SpecialtyRegistry::userHasModule($this->user(), $this->moduleKey);
    }

    /** Records are always looked up within this patient + module. */
    private function record(int $id): SpecialtyRecord
    {
        return SpecialtyRecord::on('tenant')
            ->where('patient_id', $this->patientId)
            ->where('module_key', $this->moduleKey)
            ->findOrFail($id);
    }

    // ── Form lifecycle ───────────────────────────────────────────────

    public function startForm(string $formKey): void
    {
        $this->resetMessages();
        if (!$this->canRecord()) { $this->error = 'This module is not enabled for your account.'; return; }
        $form = $this->module()->form($formKey);
        if (!$form) return;

        $this->formKey = $formKey;
        $this->editingId = $this->amendingId = null;
        $this->amendReason = '';
        $this->data = $this->defaults($form);
        $this->viewingId = null;
    }

    public function editDraft(int $id): void
    {
        $this->resetMessages();
        $r = $this->record($id);
        if (!$r->isEditable() || $r->recorded_by !== $this->user()->id) { $this->error = 'Only the author can edit an unsigned draft.'; return; }
        $this->formKey = $r->form_key;
        $this->data = $r->data ?? [];
        $this->editingId = $r->id;
        $this->amendingId = null;
        $this->viewingId = null;
    }

    public function startAmend(int $id): void
    {
        $this->resetMessages();
        if (!$this->canRecord()) { $this->error = 'This module is not enabled for your account.'; return; }
        $r = $this->record($id);
        if (!$r->isSigned() || $r->superseded_by_id) { $this->error = 'Only the current signed version can be amended.'; return; }
        $this->formKey = $r->form_key;
        $this->data = $r->data ?? [];
        $this->amendingId = $r->id;
        $this->editingId = null;
        $this->amendReason = '';
        $this->viewingId = null;
    }

    public function cancelForm(): void
    {
        $this->reset(['formKey', 'data', 'editingId', 'amendingId', 'amendReason']);
        $this->resetValidation();
    }

    public function addRow(string $key): void
    {
        $field = collect($this->module()->fields($this->formKey ?? ''))->firstWhere('key', $key);
        if (!$field || $field['type'] !== 'repeater') return;
        $rows = $this->data[$key] ?? [];
        // Initialise every sub-key so the row serialises as a JS object (an empty PHP array
        // becomes a JS array, and Livewire would drop the named keys typed into it).
        if (count($rows) < ($field['max_items'] ?? 20)) $rows[] = array_fill_keys(array_column($field['fields'], 'key'), null);
        $this->data[$key] = $rows;
    }

    public function removeRow(string $key, int $index): void
    {
        $rows = $this->data[$key] ?? [];
        unset($rows[$index]);
        $this->data[$key] = array_values($rows);
    }

    public function save(bool $sign = false): void
    {
        $this->resetMessages();
        $module = $this->module();
        if (!$this->formKey || !$module->form($this->formKey)) return;

        $rules = $module->rules($this->formKey);
        // Hidden conditional fields are not required.
        foreach ($module->fields($this->formKey) as $f) {
            if (!empty($f['show_if']) && !self::visible($f, $this->data)) {
                $rules["data.{$f['key']}"] = array_map(fn ($r) => $r === 'required' ? 'nullable' : $r, $rules["data.{$f['key']}"] ?? []);
                unset($this->data[$f['key']]);
            }
        }
        if ($this->amendingId) $rules['amendReason'] = ['required', 'string', 'min:5', 'max:500'];
        $this->validate($rules, [], $module->attributeNames($this->formKey) + ['amendReason' => 'amendment reason']);

        $service = app(SpecialtyRecordService::class);
        try {
            if ($this->amendingId) {
                $record = $service->amend($this->record($this->amendingId), $this->user(), $this->data, $this->amendReason);
                $this->flash = 'Amendment signed. The original record is kept and marked as amended.';
            } else {
                $draft = $this->editingId ? $this->record($this->editingId) : null;
                $record = $service->save($this->user(), $this->patient(), $this->moduleKey, $this->formKey, $this->data,
                    $this->mode === 'consult' ? $this->encounterId : ($draft?->encounter_id), $draft, $sign);
                $this->flash = $sign ? 'Record signed.' : 'Draft saved. Sign it to finalise.';
            }
        } catch (\Illuminate\Auth\Access\AuthorizationException|\InvalidArgumentException|\LogicException $e) {
            $this->error = $e->getMessage();
            return;
        }

        $this->cancelForm();
        $this->viewingId = $record->id;
        $this->dispatch('specialty-record-saved', patientId: $this->patientId);
    }

    public function sign(int $id): void
    {
        $this->resetMessages();
        try {
            app(SpecialtyRecordService::class)->sign($this->record($id), $this->user());
            $this->flash = 'Record signed.';
            $this->dispatch('specialty-record-saved', patientId: $this->patientId);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function discard(int $id): void
    {
        $this->resetMessages();
        try {
            app(SpecialtyRecordService::class)->discardDraft($this->record($id), $this->user());
            $this->viewingId = null;
            $this->flash = 'Draft discarded.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function view(int $id): void
    {
        $this->record($id); // scope check
        $this->viewingId = $id;
        $this->cancelForm();
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    private function resetMessages(): void
    {
        $this->flash = $this->error = '';
    }

    // ── Helpers ─────────────────────────────────────────────────────

    private function defaults(array $form): array
    {
        $d = [];
        foreach ($form['fields'] as $f) {
            $def = $f['default'] ?? null;
            if ($def === 'today') {
                $d[$f['key']] = now()->toDateString();
            } elseif (is_string($def) && str_starts_with($def, 'last:')) {
                [$fk, $field] = explode('.', substr($def, 5), 2);
                $last = SpecialtyRecord::on('tenant')->where('patient_id', $this->patientId)->where('module_key', $this->moduleKey)
                    ->where('form_key', $fk)->whereNull('superseded_by_id')->latest('recorded_at')->first();
                if ($last && isset($last->data[$field])) $d[$f['key']] = $last->data[$field];
            } elseif ($def !== null) {
                $d[$f['key']] = $def;
            }
        }
        return $d;
    }

    public static function visible(array $field, array $data): bool
    {
        foreach ($field['show_if'] ?? [] as $key => $values) {
            if (!in_array((string) ($data[$key] ?? ''), array_map('strval', $values), true)) return false;
        }
        return true;
    }

    public function render()
    {
        $module = $this->module();
        $query = SpecialtyRecord::on('tenant')
            ->with(['attendingDoctor:id,name', 'signedBy:id,name', 'recordedBy:id,name'])
            ->where('patient_id', $this->patientId)
            ->where('module_key', $this->moduleKey)
            ->orderByDesc('recorded_at')->orderByDesc('id');
        $records = $query->get();

        $form = $this->formKey ? $module->form($this->formKey) : null;
        $liveKeys = [];
        if ($form) {
            foreach ($form['fields'] as $f) {
                foreach (array_keys($f['show_if'] ?? []) as $k) $liveKeys[$k] = true;
            }
        }

        $encounterRecords = $this->mode === 'consult' && $this->encounterId
            ? $records->where('encounter_id', $this->encounterId) : collect();

        return view('livewire.tenant.specialty.specialty-panel', [
            'module'           => $module,
            'records'          => $records,
            'encounterRecords' => $encounterRecords,
            'form'             => $form,
            'liveKeys'         => $liveKeys,
            'viewing'          => $this->viewingId ? $records->firstWhere('id', $this->viewingId) : null,
            'amending'         => $this->amendingId ? $records->firstWhere('id', $this->amendingId) : null,
            'charts'           => $this->showCharts ? ChartBuilder::build($module, $records) : [],
            'canRecord'        => $this->canRecord(),
            'userId'           => $this->user()->id,
        ]);
    }
}
