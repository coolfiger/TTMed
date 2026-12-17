<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\DB;

class VitalsType extends PatientHistoryType
{
    private const MEASURES = ['systolic_bp', 'diastolic_bp', 'pulse_rate', 'respiratory_rate', 'oxygen_saturation', 'temperature',
        'weight_kg', 'height_cm', 'blood_glucose', 'pain_score', 'head_circumference_cm'];

    public function key(): string { return 'vitals'; }
    public function label(): string { return 'Vital signs'; }
    public function description(): string { return 'Past readings: blood pressure, pulse, temperature, weight, height, sugar and more, with the date taken.'; }
    protected function noun(int $n): string { return $n === 1 ? 'set of vital signs' : 'sets of vital signs'; }

    public function settings(): array
    {
        // Past readings never clash with what is on file unless they share a date and time.
        return ['existing_history' => ['When a patient already has vital signs on file', [
            'append' => 'Add the older readings to their history', 'ask' => 'Ask me for each patient', 'skip' => "Skip that patient's rows",
        ], 'append']];
    }

    protected function itemColumns(): array
    {
        return [
            'recorded_at' => ['Date taken', true, 'Date, or date and time (2023-05-02 14:30)', '2023-05-02 14:30', ['date', 'visit_date', 'reading_date', 'datetime', 'taken_at']],
            'blood_pressure' => ['Blood pressure', false, 'As 120/80, or use the two columns below', '128/84', ['bp']],
            'systolic_bp' => ['Systolic', false, '', '', ['systolic', 'sbp']],
            'diastolic_bp' => ['Diastolic', false, '', '', ['diastolic', 'dbp']],
            'pulse_rate' => ['Pulse', false, 'Beats per minute', '76', ['pulse', 'heart_rate', 'hr']],
            'respiratory_rate' => ['Breathing rate', false, 'Breaths per minute', '16', ['resp', 'rr', 'respirations']],
            'oxygen_saturation' => ['Oxygen (SpO2 %)', false, '', '98', ['spo2', 'o2_sat', 'oxygen', 'sats']],
            'temperature' => ['Temperature (°C)', false, 'Fahrenheit readings (over 90) are converted', '36.8', ['temp']],
            'weight_kg' => ['Weight (kg)', false, '', '72.5', ['weight', 'wt']],
            'height_cm' => ['Height (cm)', false, '', '168', ['height', 'ht']],
            'blood_glucose' => ['Blood sugar (mmol/L)', false, '', '6.2', ['glucose', 'blood_sugar', 'rbs', 'fbs', 'cbg']],
            'pain_score' => ['Pain (0–10)', false, '', '', ['pain']],
            'head_circumference_cm' => ['Head circumference (cm)', false, 'Babies and young children', '', ['head_circumference', 'hc', 'ofc']],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        $at = $ctx->values->dateTime($in['recorded_at'] ?? '', 'Date taken') ?? throw new RowError('Date taken is required.');
        $sys = $in['systolic_bp'] ?? '';
        $dia = $in['diastolic_bp'] ?? '';
        if (trim($in['blood_pressure'] ?? '') !== '') {
            if (!preg_match('#^\s*(\d{2,3})\s*/\s*(\d{2,3})\s*$#', $in['blood_pressure'], $m)) throw new RowError("Blood pressure '{$in['blood_pressure']}' should look like 120/80.");
            [$sys, $dia] = [$m[1], $m[2]];
        }
        $temp = Values::decimal($in['temperature'] ?? '', 'Temperature', 25, 113);
        $note = null;
        if ($temp !== null && $temp > 45) {
            if ($temp < 90) throw new RowError("Temperature {$temp} looks wrong.");
            $temp = round(($temp - 32) * 5 / 9, 1);
            $note = 'Temperature converted from °F.';
        }
        $d = [
            'recorded_at' => $at,
            'systolic_bp' => Values::int($sys, 'Systolic', 40, 300), 'diastolic_bp' => Values::int($dia, 'Diastolic', 20, 200),
            'pulse_rate' => Values::int($in['pulse_rate'] ?? '', 'Pulse', 20, 250), 'respiratory_rate' => Values::int($in['respiratory_rate'] ?? '', 'Breathing rate', 4, 80),
            'oxygen_saturation' => Values::int($in['oxygen_saturation'] ?? '', 'Oxygen', 50, 100), 'temperature' => $temp,
            'weight_kg' => Values::decimal($in['weight_kg'] ?? '', 'Weight', 0.3, 400), 'height_cm' => Values::decimal($in['height_cm'] ?? '', 'Height', 20, 250),
            'blood_glucose' => Values::decimal($in['blood_glucose'] ?? '', 'Blood sugar', 0.5, 60), 'pain_score' => Values::int($in['pain_score'] ?? '', 'Pain', 0, 10),
            'head_circumference_cm' => Values::decimal($in['head_circumference_cm'] ?? '', 'Head circumference', 20, 70),
            'notes' => trim(implode(' ', array_filter([Values::longText($in['notes'] ?? '', 1000), $note]))) ?: null,
        ];
        if ($d['systolic_bp'] && $d['diastolic_bp'] && $d['diastolic_bp'] >= $d['systolic_bp']) throw new RowError('Diastolic pressure is higher than systolic.');
        if (!array_filter(array_intersect_key($d, array_flip(self::MEASURES)), fn ($v) => $v !== null)) throw new RowError('The row has a date but no readings.');
        if ($d['weight_kg'] && $d['height_cm']) $d['bmi'] = round($d['weight_kg'] / (($d['height_cm'] / 100) ** 2), 1);
        return $d;
    }

    protected function signature(array $d): string { return substr($d['recorded_at'], 0, 16); }

    protected function findSame(int $patientId, array $d): ?int
    {
        $id = DB::connection('tenant')->table('vital_signs')->where('patient_id', $patientId)
            ->whereBetween('recorded_at', [substr($d['recorded_at'], 0, 16) . ':00', substr($d['recorded_at'], 0, 16) . ':59'])->value('id');
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('vital_signs')->where('patient_id', $patientId)->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        $values = array_filter($this->strip($d), fn ($v) => $v !== null);
        $values['notes'] = trim('Imported from ' . ($ctx->source->name ?? 'previous system') . '. ' . ($values['notes'] ?? ''));
        return $this->insertRow('vital_signs', $values + $this->ref($row, $ctx) + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        $bits = [\Carbon\Carbon::parse($d['recorded_at'])->format('d M Y H:i')];
        if ($d['systolic_bp']) $bits[] = "BP {$d['systolic_bp']}/{$d['diastolic_bp']}";
        if ($d['pulse_rate']) $bits[] = "pulse {$d['pulse_rate']}";
        if ($d['temperature']) $bits[] = "{$d['temperature']}°C";
        if ($d['weight_kg']) $bits[] = "{$d['weight_kg']} kg";
        if ($d['blood_glucose']) $bits[] = "sugar {$d['blood_glucose']}";
        return implode(' · ', $bits);
    }
}
