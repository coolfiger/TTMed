<?php

namespace App\Livewire\Tenant\Settings;

use App\Patients\PatientIdentity;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Settings → Patient IDs: whether an ID is required, and the length and characters allowed for each kind. */
#[Layout('layouts.app-workspace')]
class PatientIdSettings extends Component
{
    public bool $required = true;
    public int $optionalUnder = PatientIdentity::DEFAULT_OPTIONAL_UNDER;
    public array $rules = [];
    public string $saved = '';

    public const KINDS = ['national_id' => 'National ID', 'drivers_permit' => "Driver's permit", 'passport' => 'Passport', 'foreign' => 'Foreign resident (any document)'];

    public function mount(CentreSettingsService $s): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->required = (bool) $s->get('patient_id.required', true);
        $this->optionalUnder = (int) $s->get('patient_id.optional_under', PatientIdentity::DEFAULT_OPTIONAL_UNDER);
        foreach (array_keys(self::KINDS) as $k) {
            $r = PatientIdentity::rule($k === 'foreign' ? 'national_id' : $k, $k === 'foreign');
            $this->rules[$k] = ['min' => $r['min'], 'max' => $r['max'], 'chars' => $r['chars']];
        }
    }

    public function resetDefaults(): void
    {
        foreach (PatientIdentity::DEFAULT_RULES as $k => $r) $this->rules[$k] = $r;
        $this->required = true;
        $this->optionalUnder = PatientIdentity::DEFAULT_OPTIONAL_UNDER;
        $this->saved = 'Defaults restored. Press Save to keep them.';
    }

    public function save(CentreSettingsService $s, AuditService $audit): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->saved = '';
        $v = ['required' => 'boolean', 'optionalUnder' => 'required|integer|min:0|max:25'];
        foreach (array_keys(self::KINDS) as $k) {
            $v["rules.$k.min"] = 'required|integer|min:1|max:30';
            $v["rules.$k.max"] = "required|integer|min:1|max:30|gte:rules.$k.min";
            $v["rules.$k.chars"] = 'required|in:' . implode(',', array_keys(PatientIdentity::CHARS));
        }
        $names = [];
        foreach (self::KINDS as $k => $label) { $names["rules.$k.min"] = "$label shortest"; $names["rules.$k.max"] = "$label longest"; }
        $this->validate($v, ['gte' => ':attribute must be at least the shortest length.'], $names + ['optionalUnder' => 'age']);

        $before = ['required' => (bool) $s->get('patient_id.required', true), 'optional_under' => (int) $s->get('patient_id.optional_under', PatientIdentity::DEFAULT_OPTIONAL_UNDER)];
        $s->set('patient_id.required', $this->required ? '1' : '0', 'boolean');
        $s->set('patient_id.optional_under', (string) $this->optionalUnder, 'integer');
        foreach ($this->rules as $k => $r) {
            $before[$k] = PatientIdentity::rule($k === 'foreign' ? 'national_id' : $k, $k === 'foreign');
            $s->set("patient_id.$k.min", (string) (int) $r['min'], 'integer');
            $s->set("patient_id.$k.max", (string) (int) $r['max'], 'integer');
            $s->set("patient_id.$k.chars", (string) $r['chars'], 'string');
        }
        $audit->logTenant('settings.patient_ids_updated', null, null, $before,
            ['required' => $this->required, 'optional_under' => $this->optionalUnder] + $this->rules, 'Changed patient ID rules');
        $this->saved = 'Saved. New and edited patients now follow these rules.';
    }

    public function render()
    {
        return view('livewire.tenant.settings.patient-id-settings', ['kinds' => self::KINDS, 'charOptions' => PatientIdentity::CHARS]);
    }
}
