<?php

namespace App\Livewire\Tenant\Settings;

use App\Patients\PatientIdentity;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use App\Services\PatientNumberService;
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

    // Patient numbers (TTMed's own number for each new patient)
    public string $numberPrefix = 'PT';
    public int $numberLength = 6;
    public string $numberSaved = '';

    public const KINDS = ['national_id' => 'National ID', 'drivers_permit' => "Driver's permit", 'passport' => 'Passport', 'foreign' => 'Foreign resident (any document)'];

    public function mount(CentreSettingsService $s, PatientNumberService $numbers): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $cur = $numbers->current();
        $this->numberPrefix = $cur['prefix'];
        $this->numberLength = $cur['pad_length'];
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

    private function numberRules(): array
    {
        return [
            'numberPrefix' => ['required', 'string', 'min:1', 'max:6', 'regex:/^[A-Za-z0-9]+$/'],
            'numberLength' => 'required|integer|min:4|max:10',
        ];
    }

    public function saveNumbers(PatientNumberService $numbers, AuditService $audit): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->numberSaved = '';
        $this->numberPrefix = strtoupper(trim($this->numberPrefix));
        $this->validate($this->numberRules(), ['numberPrefix.regex' => 'The prefix can only use letters and numbers.'],
            ['numberPrefix' => 'prefix', 'numberLength' => 'number of digits']);
        $before = $numbers->current();
        $numbers->configure($this->numberPrefix, $this->numberLength);
        $audit->logTenant('settings.patient_numbers_updated', null, null,
            ['prefix' => $before['prefix'], 'pad_length' => $before['pad_length']],
            ['prefix' => $this->numberPrefix, 'pad_length' => $this->numberLength], 'Changed patient number format');
        $this->numberSaved = 'Saved. The next new patient gets ' . $numbers->preview() . '. Existing patients keep their numbers.';
    }

    public function render(PatientNumberService $numbers)
    {
        $valid = preg_match('/^[A-Za-z0-9]{1,6}$/', trim($this->numberPrefix)) && $this->numberLength >= 4 && $this->numberLength <= 10;
        return view('livewire.tenant.settings.patient-id-settings', [
            'kinds' => self::KINDS, 'charOptions' => PatientIdentity::CHARS,
            'nextNumber' => $valid ? $numbers->preview(trim($this->numberPrefix), $this->numberLength) : null,
            'numbering' => $numbers->current(),
        ]);
    }
}
