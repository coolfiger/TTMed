<?php

namespace App\Labs;

use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabOrderItem;
use App\Models\Tenant\LabResult;
use App\Models\Tenant\LabResultAttachment;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Lab results: entering them (with automatic flags against the test's reference range and
 * critical limits), attaching the lab's report, and the doctor's review.
 *
 * A panel is entered as its member tests (a lipid profile is four results). Before review a
 * result can be corrected; after review it can only be amended with a reason, and the earlier
 * value is kept, so a reviewed result is never changed silently.
 */
class LabResults
{
    public const FLAGS = ['normal' => 'Normal', 'low' => 'Low', 'high' => 'High', 'abnormal' => 'Abnormal',
        'critical_low' => 'Critical low', 'critical_high' => 'Critical high'];

    public function __construct(private AuditService $audit, private TenantContext $tenants) {}

    public static function canEnter(?User $u): bool
    {
        return (bool) $u?->hasPermission('lab.results.enter');
    }

    public static function canReview(?User $u): bool
    {
        return (bool) $u?->hasPermission('lab.results.acknowledge');
    }

    /**
     * The results an order needs, one row per test (panels expanded), with any result already in.
     *
     * @return Collection<int, array{key: string, item: LabOrderItem, test: ?LabTest, result: ?LabResult}>
     */
    public function rows(LabOrder $order): Collection
    {
        $order->loadMissing(['items.panel.tests', 'items.test', 'results']);
        $rows = collect();
        foreach ($order->items as $item) {
            $tests = $item->lab_panel_id ? ($item->panel?->tests ?? collect()) : collect([$item->test]);
            if ($tests->filter()->isEmpty()) $tests = collect([null]); // an item whose test was deleted: still one row
            foreach ($tests as $test) {
                $result = $order->results->first(fn ($r) => $r->lab_order_item_id === $item->id && ($test ? $r->lab_test_id === $test->id : true));
                $rows->push(['key' => $item->id . '-' . ($test?->id ?? 0), 'item' => $item, 'test' => $test, 'result' => $result]);
            }
        }
        return $rows;
    }

    public static function referenceRange(?LabTest $t): ?string
    {
        if (!$t) return null;
        if ($t->reference_range_low !== null && $t->reference_range_high !== null) return "{$t->reference_range_low}–{$t->reference_range_high}";
        if ($t->reference_range_low !== null) return "above {$t->reference_range_low}";
        if ($t->reference_range_high !== null) return "under {$t->reference_range_high}";
        return $t->reference_range_text;
    }

    /** Flag a value against the test's limits. Words like "reactive" or "detected" are abnormal. */
    public static function flag(?LabTest $t, string $value): string
    {
        $v = trim($value);
        if ($v === '') return 'normal';
        if (preg_match('/^[<>]?\s*(-?\d+(?:\.\d+)?)/', str_replace(',', '', $v), $m) && $t) {
            $n = (float) $m[1];
            $num = fn ($x) => $x !== null && $x !== '' && is_numeric($x) ? (float) $x : null;
            if (($cl = $num($t->critical_low)) !== null && $n < $cl) return 'critical_low';
            if (($ch = $num($t->critical_high)) !== null && $n > $ch) return 'critical_high';
            if (($lo = $num($t->reference_range_low)) !== null && $n < $lo) return 'low';
            if (($hi = $num($t->reference_range_high)) !== null && $n > $hi) return 'high';
            return 'normal';
        }
        $l = mb_strtolower($v);
        if (preg_match('/\b(non[- ]?reactive|not detected|negative|none seen|not seen|no growth|normal|absent)\b/', $l)) return 'normal';
        if (preg_match('/\b(reactive|positive|detected|present|seen|isolated|growth)\b/', $l)) return 'abnormal';
        return 'normal';
    }

    /**
     * Enter or correct results. $values: row key => ['value' => , 'unit' => , 'flag' => (optional override), 'notes' => ].
     * Rows left blank are skipped. Returns the number of results saved.
     */
    public function enter(User $user, LabOrder $order, array $values, ?string $performingLab = null, ?string $amendReason = null): int
    {
        if (!self::canEnter($user)) throw new LabException('Your role can\'t enter lab results.');
        if (in_array($order->status, [LabOrder::STATUS_PENDING, LabOrder::STATUS_CANCELLED], true)) {
            throw new LabException('Record the specimen as taken before entering results.');
        }
        $reviewed = $order->status === LabOrder::STATUS_RESULTS_REVIEWED;
        $rows = $this->rows($order)->keyBy('key');
        $saved = 0;
        $critical = [];

        DB::connection('tenant')->transaction(function () use ($user, $order, $values, $performingLab, $amendReason, $reviewed, $rows, &$saved, &$critical) {
            foreach ($values as $key => $in) {
                $row = $rows[$key] ?? null;
                $value = trim((string) ($in['value'] ?? ''));
                if (!$row || $value === '') continue;
                $value = mb_substr($value, 0, 500);
                $test = $row['test'];
                $flag = array_key_exists($in['flag'] ?? '', self::FLAGS) ? $in['flag'] : self::flag($test, $value);
                $data = [
                    'value' => $value,
                    'value_unit' => mb_substr(trim((string) ($in['unit'] ?? '')) ?: ($test?->unit ?? ''), 0, 30) ?: null,
                    'reference_range' => mb_substr((string) (self::referenceRange($test) ?? ''), 0, 100) ?: null,
                    'flag' => $flag,
                    'is_critical' => str_starts_with($flag, 'critical'),
                    'interpretation_notes' => ($n = trim((string) ($in['notes'] ?? ''))) !== '' ? mb_substr($n, 0, 2000) : null,
                    'performing_lab' => $performingLab ? mb_substr(trim($performingLab), 0, 150) : ($row['result']?->performing_lab),
                ];
                $existing = $row['result'];
                if ($existing) {
                    if ($existing->value === $data['value'] && $existing->flag === $data['flag'] && $existing->interpretation_notes === $data['interpretation_notes']) continue;
                    if ($reviewed) {
                        if (mb_strlen(trim((string) $amendReason)) < 3) throw new LabException('These results have been reviewed. Give a reason for the amendment.');
                        $data += ['previous_value' => $existing->value . ($existing->value_unit ? ' ' . $existing->value_unit : ''),
                            'amended_at' => now(), 'amended_by' => $user->id, 'amend_reason' => mb_substr(trim($amendReason), 0, 255)];
                    }
                    $old = $existing->only(['value', 'flag']);
                    $existing->update($data);
                    $this->audit->logTenant($reviewed ? 'lab.result_amended' : 'lab.result_corrected', 'LabResult', $existing->id, $old, ['value' => $value, 'flag' => $flag],
                        ($test?->name ?? $row['item']->test_name) . ($reviewed ? ": amended ({$amendReason})" : ': corrected before review'));
                } else {
                    LabResult::on('tenant')->create($data + [
                        'lab_order_id' => $order->id, 'lab_order_item_id' => $row['item']->id, 'patient_id' => $order->patient_id,
                        'lab_test_id' => $test?->id, 'test_name' => $test?->name ?? $row['item']->test_name, 'test_code' => $test?->code ?? $row['item']->test_code,
                        'loinc_code' => $test?->loinc_code, 'result_datetime' => now(), 'source' => 'manual', 'entered_by' => $user->id,
                    ]);
                }
                if ($data['is_critical']) $critical[] = ($test?->name ?? $row['item']->test_name) . ' ' . $value;
                $saved++;
            }
            if ($saved) {
                $complete = $this->rows($order->fresh())->every(fn ($r) => $r['result'] !== null);
                $order->update([
                    'status' => $reviewed ? LabOrder::STATUS_RESULTS_REVIEWED : ($complete ? LabOrder::STATUS_RESULTS_RECEIVED : LabOrder::STATUS_PARTIAL_RESULTS),
                    'results_received_at' => $order->results_received_at ?? now(),
                ]);
            }
        });

        if ($saved) {
            $this->audit->logTenant('lab.results_entered', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'count' => $saved, 'critical' => $critical],
                "Results entered for {$order->order_number}" . ($critical ? ' (critical: ' . implode(', ', $critical) . ')' : ''));
        }
        return $saved;
    }

    /** The lab's own report (PDF or photo), kept with the order in the centre's private storage. */
    public function attach(User $user, LabOrder $order, UploadedFile $file): LabResultAttachment
    {
        if (!self::canEnter($user)) throw new LabException('Your role can\'t add lab reports.');
        if ($order->status === LabOrder::STATUS_CANCELLED) throw new LabException('This order was cancelled.');
        $mime = $file->getMimeType();
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) throw new LabException('Upload the report as a PDF, JPG or PNG.');
        if ($file->getSize() > 10 * 1024 * 1024) throw new LabException('The report must be 10 MB or less.');
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime];
        $dir = 'tenants/' . $this->tenants->get()->code . '/lab-reports/' . $order->id;
        $path = Storage::disk('local')->putFileAs($dir, $file, bin2hex(random_bytes(8)) . '.' . $ext);
        $a = LabResultAttachment::on('tenant')->create([
            'lab_order_id' => $order->id, 'patient_id' => $order->patient_id,
            'file_name' => mb_substr(preg_replace('/[^\w.\- ]+/', '', $file->getClientOriginalName()) ?: "lab-report.{$ext}", 0, 255),
            'storage_path' => $path, 'mime_type' => $mime, 'file_size' => $file->getSize(), 'uploaded_by' => $user->id,
        ]);
        if (in_array($order->status, [LabOrder::STATUS_SPECIMEN_COLLECTED, LabOrder::STATUS_SENT_TO_LAB, LabOrder::STATUS_PROCESSING], true)) {
            $order->update(['status' => LabOrder::STATUS_PARTIAL_RESULTS, 'results_received_at' => $order->results_received_at ?? now()]);
        }
        $this->audit->logTenant('lab.report_attached', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'file' => $a->file_name], "Lab report added to {$order->order_number}");
        return $a;
    }

    /** When the lab's report covers everything, mark the order complete without typing each value. */
    public function markComplete(User $user, LabOrder $order): void
    {
        if (!self::canEnter($user)) throw new LabException('Your role can\'t enter lab results.');
        if ($order->status !== LabOrder::STATUS_PARTIAL_RESULTS) throw new LabException('Only orders with some results in can be marked complete.');
        if (!$order->attachments()->exists() && !$order->results()->exists()) throw new LabException('Add the lab\'s report or enter a result first.');
        $order->update(['status' => LabOrder::STATUS_RESULTS_RECEIVED]);
        $this->audit->logTenant('lab.results_complete', 'Patient', $order->patient_id, null, ['order' => $order->order_number], "Results marked complete for {$order->order_number}");
    }

    public function review(User $user, LabOrder $order, ?string $note = null): void
    {
        if (!self::canReview($user)) throw new LabException('Only a doctor can review lab results.');
        if (!in_array($order->status, [LabOrder::STATUS_RESULTS_RECEIVED, LabOrder::STATUS_PARTIAL_RESULTS], true)) {
            throw new LabException('There are no new results to review on this order.');
        }
        $order->update(['status' => LabOrder::STATUS_RESULTS_REVIEWED, 'reviewed_at' => now(), 'reviewed_by' => $user->id,
            'review_note' => ($n = trim((string) $note)) !== '' ? mb_substr($n, 0, 2000) : null]);
        $this->audit->logTenant('lab.reviewed', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'note' => $note], "Results reviewed for {$order->order_number}");
    }

    /**
     * Results waiting for this doctor's review (orders they placed), and how many have a critical value.
     *
     * @return array{count: int, critical: int}
     */
    public static function awaitingReview(?User $u): array
    {
        if (!self::canReview($u)) return ['count' => 0, 'critical' => 0];
        $q = LabOrder::on('tenant')->where('ordered_by', $u->id)->whereIn('status', [LabOrder::STATUS_RESULTS_RECEIVED, LabOrder::STATUS_PARTIAL_RESULTS]);
        return ['count' => (clone $q)->count(), 'critical' => (clone $q)->whereHas('results', fn ($r) => $r->where('is_critical', true))->count()];
    }

    /** Collected or sent, no result yet, and past the slowest test's usual turnaround. */
    public static function isOverdue(LabOrder $o): bool
    {
        if (!in_array($o->status, [LabOrder::STATUS_SPECIMEN_COLLECTED, LabOrder::STATUS_SENT_TO_LAB, LabOrder::STATUS_PROCESSING], true) || !$o->collected_at) return false;
        $hours = $o->items->map(fn ($i) => $i->test?->turnaround_hours ?? ($i->panel ? 48 : 48))->max() ?: 48;
        return $o->collected_at->copy()->addHours($hours + 12)->isPast();
    }

    /** Numeric history of one test for a patient, oldest first, for trend charts. */
    public static function history(int $patientId, string $testCode): Collection
    {
        return LabResult::on('tenant')->where('patient_id', $patientId)->where('test_code', $testCode)
            ->orderBy('result_datetime')->get(['id', 'value', 'value_unit', 'flag', 'result_datetime', 'reference_range'])
            ->map(fn ($r) => ['date' => $r->result_datetime, 'value' => $r->value, 'n' => preg_match('/-?\d+(?:\.\d+)?/', (string) $r->value, $m) ? (float) $m[0] : null,
                'unit' => $r->value_unit, 'flag' => $r->flag, 'range' => $r->reference_range]);
    }
}
