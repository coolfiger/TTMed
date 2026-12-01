<?php

namespace App\Integrations\Records;

use Carbon\CarbonImmutable;

/**
 * Maps HL7 v2.x messages (ADT A01/A04/A08/A28/A31, ORU R01, VXU V04) to TTMed records.
 * Segments used: PID (demographics), AL1 (allergies), DG1 (diagnoses), OBX (vitals/results),
 * RXA (immunisations), PV1 (visits).
 */
class Hl7v2Mapper
{
    private string $fs = '|';
    private string $cs = '^';
    private string $rs = '~';

    public function __construct(private array $opts = []) {}

    /** @return string[] individual messages */
    public static function messages(string $content): array
    {
        $content = str_replace(["\r\n", "\n"], "\r", trim($content, "\x0b\x1c\r\n "));
        $content = str_replace(["\x0b", "\x1c"], '', $content);
        $parts = preg_split('/(?=MSH\|)/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $msgs = array_values(array_filter(array_map('trim', $parts), fn ($m) => str_starts_with($m, 'MSH')));
        if (!$msgs) throw new RecordFormatException('No HL7 v2 messages (MSH segments) found in the file.');
        return $msgs;
    }

    /** @return Normalised[] */
    public function map(string $message): array
    {
        $segments = array_values(array_filter(explode("\r", $message), fn ($s) => trim($s) !== ''));
        $msh = $segments[0] ?? '';
        if (!str_starts_with($msh, 'MSH') || strlen($msh) < 8) throw new RecordFormatException('Message does not start with MSH.');
        $this->fs = $msh[3];
        $enc = substr($msh, 4, 4);
        $this->cs = $enc[0] ?? '^';
        $this->rs = $enc[1] ?? '~';
        $controlId = $this->field($msh, 10) ?: substr(sha1($message), 0, 16);

        $out = [];
        $patientId = null;
        $n = 0;
        foreach ($segments as $seg) {
            $n++;
            $type = substr($seg, 0, 3);
            if ($type === 'PID') {
                [$patientId, $p] = $this->pid($seg);
                if ($patientId) $out[] = new Normalised('patient', $patientId, $patientId, $p);
                continue;
            }
            if (!$patientId) continue;
            $key = fn (string $what) => $patientId . ':' . $what;

            if ($type === 'AL1' && ($allergen = $this->text($this->field($seg, 3)))) {
                $sev = ['SV' => 'severe', 'MO' => 'moderate', 'MI' => 'mild'][strtoupper($this->comp($this->field($seg, 4), 0))] ?? null;
                $out[] = new Normalised('allergy', $key('AL1:' . mb_strtolower($allergen)), $patientId, array_filter([
                    'allergen' => mb_substr($allergen, 0, 150), 'severity' => $sev,
                    'reaction' => $this->text($this->field($seg, 5)) ?: null, 'is_active' => true,
                ], fn ($v) => $v !== null));
            } elseif ($type === 'DG1' && ($dx = $this->text($this->field($seg, 3)) ?: $this->field($seg, 4))) {
                $out[] = new Normalised('condition', $key('DG1:' . mb_strtolower($dx)), $patientId, array_filter([
                    'condition_name' => mb_substr($dx, 0, 200), 'diagnosed_date' => $this->date($this->field($seg, 5)), 'status' => 'active',
                ], fn ($v) => $v !== null));
            } elseif ($type === 'OBX') {
                if ($r = $this->obx($seg, $patientId, $controlId . ':' . $n)) $out[] = $r;
            } elseif ($type === 'RXA' && ($vac = $this->text($this->field($seg, 5)))) {
                $when = $this->datetime($this->field($seg, 3));
                $out[] = new Normalised('immunization', $key('RXA:' . $vac . ':' . $when), $patientId, array_filter([
                    'occurred_at' => $when, 'title' => mb_substr($vac, 0, 255),
                    'detail' => ($lot = $this->field($seg, 15)) ? 'Lot ' . $lot : null,
                ], fn ($v) => $v !== null));
            } elseif ($type === 'PV1' && ($when = $this->datetime($this->field($seg, 44)))) {
                $doc = $this->field($seg, 7);
                $out[] = new Normalised('encounter', $key('PV1:' . ($this->field($seg, 19) ?: $when)), $patientId, array_filter([
                    'occurred_at' => $when,
                    'title' => ['I' => 'Inpatient admission', 'O' => 'Outpatient visit', 'E' => 'Emergency visit'][$this->field($seg, 2)] ?? 'Visit',
                    'detail' => ($loc = $this->comp($this->field($seg, 3), 0)) ? 'Location: ' . $loc : null,
                    'performer' => $doc ? trim($this->comp($doc, 2) . ' ' . $this->comp($doc, 1)) ?: null : null,
                    'facility' => $this->comp($this->field($msh, 4), 0) ?: null,
                ], fn ($v) => $v !== null));
            }
        }
        return $out;
    }

    private function pid(string $seg): array
    {
        $ids = explode($this->rs, $this->field($seg, 3));
        $mrn = null; $nid = null;
        $nidAuthority = $this->opts['national_id_system'] ?? null;
        foreach ($ids as $rep) {
            $val = $this->comp($rep, 0);
            $type = strtoupper($this->comp($rep, 4));
            $auth = $this->comp($rep, 3);
            if ($val === '') continue;
            if (in_array($type, ['NI', 'NNTTO', 'SB'], true) || ($nidAuthority && $auth === $nidAuthority)) $nid ??= $val;
            elseif ($type === 'MR' || $type === 'PI') $mrn ??= $val;
        }
        $mrn ??= $this->comp($ids[0] ?? '', 0) ?: ($this->field($seg, 2) ?: null);
        $nid ??= $this->field($seg, 19) ?: null;

        $name = explode($this->rs, $this->field($seg, 5))[0];
        $addr = explode($this->rs, $this->field($seg, 11))[0];
        $phone = $this->comp(explode($this->rs, $this->field($seg, 13))[0], 0);

        return [$mrn, array_filter([
            'last_name'     => $this->comp($name, 0) ?: null,
            'first_name'    => $this->comp($name, 1) ?: null,
            'middle_name'   => $this->comp($name, 2) ?: null,
            'date_of_birth' => $this->date($this->field($seg, 7)),
            'gender'        => ['M' => 'M', 'F' => 'F', 'O' => 'O'][strtoupper($this->field($seg, 8))] ?? null,
            'address'       => trim($this->comp($addr, 0) . ($this->comp($addr, 1) ? ', ' . $this->comp($addr, 1) : '')) ?: null,
            'city'          => $this->comp($addr, 2) ?: null,
            'phone_primary' => $phone ?: null,
            'national_id'   => $nid,
            'is_deceased'   => strtoupper($this->field($seg, 30)) === 'Y' ? true : null,
        ], fn ($v) => $v !== null)];
    }

    private function obx(string $seg, string $patientId, string $ref): ?Normalised
    {
        $id = $this->field($seg, 3);
        $code = $this->comp($id, 0);
        $value = $this->field($seg, 5);
        $unit = $this->comp($this->field($seg, 6), 0);
        $when = $this->datetime($this->field($seg, 14));
        if ($value === '') return null;

        if (($f = VitalCodes::field($code)) && $when) {
            $v = VitalCodes::convert($f, $value, $unit);
            return $v === null ? null : new Normalised('vital', $patientId . ':' . $when . ':' . $code, $patientId, ['recorded_at' => $when, $f => $v]);
        }
        $title = $this->comp($id, 1) ?: $code;
        if (!$title) return null;
        $flag = $this->field($seg, 8);
        $range = $this->field($seg, 7);
        return new Normalised('observation', $patientId . ':OBX:' . ($when ?? $ref) . ':' . $code, $patientId, array_filter([
            'occurred_at' => $when,
            'title'       => mb_substr($title, 0, 255),
            'detail'      => implode(' · ', array_filter([trim(str_replace($this->cs, ' ', $value) . ' ' . $unit), $flag ? "($flag)" : null, $range ? "ref $range" : null])),
        ], fn ($v) => $v !== null && $v !== ''));
    }

    private function field(string $seg, int $i): string
    {
        // MSH-1 is the separator itself, so MSH field numbering is shifted by one.
        $parts = explode($this->fs, $seg);
        $idx = str_starts_with($seg, 'MSH') ? $i - 1 : $i;
        return trim($parts[$idx] ?? '');
    }

    private function comp(string $field, int $i): string
    {
        return trim(explode($this->cs, $field)[$i] ?? '');
    }

    /** CE/CWE: prefer the text component, fall back to the code. */
    private function text(string $field): string
    {
        return $this->comp($field, 1) ?: $this->comp($field, 0);
    }

    private function date(string $v): ?string
    {
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})/', $v, $m)) return null;
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
    }

    private function datetime(string $v): ?string
    {
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})?(\d{2})?/', $v, $m)) return null;
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
        return sprintf('%s-%s-%s %s:%s:00', $m[1], $m[2], $m[3], $m[4] ?? '00' ?: '00', $m[5] ?? '00' ?: '00');
    }
}
