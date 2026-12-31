<?php

namespace App\Labs;

use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabPartner;
use App\Models\Tenant\LabResult;
use App\Services\AuditService;
use App\Services\Hl7MessageService;
use App\Services\LabOrderService;
use Illuminate\Support\Facades\DB;

/**
 * Results sent electronically by an outside lab, each lab on its own signed feed.
 *
 * A message is accepted only for an order that was sent to that lab (or an outside-lab order
 * not yet tied to one). Each result is matched to the order's test by our code, LOINC code or
 * name, flagged with our reference ranges and critical limits when the lab didn't flag it, and
 * stored like a result typed in by staff. Every message is logged; one that can't be matched is
 * kept so staff can match it by hand.
 */
class LabFeed
{
    public function __construct(private Hl7MessageService $hl7, private LabOrderService $orders, private LabResults $results, private AuditService $audit) {}

    /** @return array{status: string, order: ?LabOrder, count: int, error: ?string} */
    public function receive(LabPartner $partner, string $format, string $raw): array
    {
        try {
            $parsed = $format === 'fhir_r4'
                ? $this->orders->parseFhir(json_decode($raw, true, 64, JSON_THROW_ON_ERROR))
                : $this->hl7->parseOruR01($raw);
        } catch (\Throwable $e) {
            return $this->log($partner, $format, 'error', null, null, 0, 'The message could not be read: ' . mb_substr($e->getMessage(), 0, 200), $raw);
        }
        $ref = trim((string) ($parsed['order']['placer_order_number'] ?? ''));
        $order = $ref !== '' ? LabOrder::on('tenant')->with('items')->where('order_number', $ref)->first() : null;
        if (!$order) return $this->log($partner, $format, 'unmatched', null, $ref, count($parsed['results'] ?? []), "No order {$ref} in TTMed.", $raw);
        if ($order->partner_id && $order->partner_id !== $partner->id) {
            return $this->log($partner, $format, 'rejected', $order, $ref, 0, "Order {$ref} was sent to a different lab.", $raw);
        }
        if (!$order->hasExternal() || in_array($order->status, [LabOrder::STATUS_PENDING, LabOrder::STATUS_CANCELLED], true)) {
            return $this->log($partner, $format, 'rejected', $order, $ref, 0, "Order {$ref} isn't waiting for an outside lab's results.", $raw);
        }
        $count = $this->store($order, $partner, $parsed['results'] ?? [], $format, $raw, $parsed['performer'] ?? null);
        if (!$order->partner_id) $order->update(['partner_id' => $partner->id]);
        return $this->log($partner, $format, 'matched', $order, $ref, $count, null, $raw);
    }

    /** Match an unmatched message to an order by hand (for example the lab used its own reference). */
    public function matchManually(int $messageId, LabOrder $order, int $userId): array
    {
        $msg = DB::connection('tenant')->table('lab_inbound_messages')->where('id', $messageId)->whereIn('status', ['unmatched', 'rejected'])->first()
            ?? throw new LabException('That message has already been dealt with.');
        $partner = LabPartner::on('tenant')->findOrFail($msg->partner_id);
        $parsed = $msg->format === 'fhir_r4' ? $this->orders->parseFhir(json_decode($msg->raw, true)) : $this->hl7->parseOruR01($msg->raw);
        if (in_array($order->status, [LabOrder::STATUS_PENDING, LabOrder::STATUS_CANCELLED], true)) throw new LabException('Choose an order whose specimen has been taken.');
        $count = $this->store($order->load('items'), $partner, $parsed['results'] ?? [], $msg->format, $msg->raw, $parsed['performer'] ?? null);
        DB::connection('tenant')->table('lab_inbound_messages')->where('id', $messageId)
            ->update(['status' => 'matched', 'lab_order_id' => $order->id, 'results_count' => $count, 'matched_by' => $userId, 'error' => null]);
        $this->audit->logTenant('lab.feed_matched', 'Patient', $order->patient_id, null, ['message' => $messageId, 'order' => $order->order_number], 'Lab feed message matched by hand');
        return ['count' => $count];
    }

    private function store(LabOrder $order, LabPartner $partner, array $incoming, string $format, string $raw, ?string $performer): int
    {
        $rows = $this->results->rows($order);
        $reviewed = $order->status === LabOrder::STATUS_RESULTS_REVIEWED;
        $count = 0;
        $critical = [];
        DB::connection('tenant')->transaction(function () use ($order, $partner, $incoming, $format, $raw, $performer, $rows, $reviewed, &$count, &$critical) {
            foreach ($incoming as $r) {
                $value = trim((string) ($r['value'] ?? ''));
                if ($value === '') continue;
                $code = mb_strtolower(trim((string) ($r['test_code'] ?? '')));
                $loinc = trim((string) ($r['loinc_code'] ?? ''));
                $name = mb_strtolower(trim((string) ($r['test_name'] ?? '')));
                $row = $rows->first(fn ($x) => $x['test'] && (($code !== '' && mb_strtolower($x['test']->code) === $code)
                    || ($loinc !== '' && $x['test']->loinc_code === $loinc) || ($name !== '' && mb_strtolower($x['test']->name) === $name)));
                $test = $row['test'] ?? null;
                $flag = ($r['flag'] ?? 'normal') !== 'normal' ? $r['flag'] : LabResults::flag($test, $value);
                $data = [
                    'value' => mb_substr($value, 0, 500), 'value_unit' => mb_substr((string) ($r['unit'] ?? $test?->unit ?? ''), 0, 30) ?: null,
                    'reference_range' => mb_substr((string) (($r['reference_range'] ?? '') ?: (LabResults::referenceRange($test) ?? '')), 0, 100) ?: null,
                    'flag' => array_key_exists($flag, LabResults::FLAGS) ? $flag : 'abnormal',
                    'is_critical' => !empty($r['is_critical']) || str_starts_with($flag, 'critical'),
                    'performing_lab' => mb_substr($performer ?: $partner->name, 0, 150),
                    'result_datetime' => $r['result_datetime'] ?? now(),
                    'source' => $format, 'raw_message' => $raw,
                ];
                $existing = $row['result'] ?? null;
                if ($existing) {
                    if ($existing->value === $data['value']) continue;
                    if ($reviewed) $data += ['previous_value' => trim($existing->value . ' ' . $existing->value_unit), 'amended_at' => now(), 'amend_reason' => "Corrected result from {$partner->name}"];
                    $existing->update($data);
                } else {
                    LabResult::on('tenant')->create($data + [
                        'lab_order_id' => $order->id, 'lab_order_item_id' => $row['item']->id ?? null, 'patient_id' => $order->patient_id,
                        'lab_test_id' => $test?->id, 'test_name' => $test?->name ?? ($r['test_name'] ?: $r['test_code'] ?: 'Result'),
                        'test_code' => $test?->code ?? ($r['test_code'] ?? null), 'loinc_code' => $loinc ?: $test?->loinc_code,
                    ]);
                }
                if ($data['is_critical']) $critical[] = ($test?->name ?? $r['test_name'] ?? 'Result') . " {$value}";
                $count++;
            }
            if ($count) {
                $complete = $this->results->rows($order->fresh())->every(fn ($x) => $x['result'] !== null);
                $order->update(['status' => $reviewed ? LabOrder::STATUS_RESULTS_REVIEWED : ($complete ? LabOrder::STATUS_RESULTS_RECEIVED : LabOrder::STATUS_PARTIAL_RESULTS),
                    'results_received_at' => $order->results_received_at ?? now()]);
            }
        });
        if ($count) {
            $this->audit->logTenant('lab.results_received', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'from' => $partner->name, 'count' => $count, 'critical' => $critical],
                "Results from {$partner->name} for {$order->order_number}" . ($critical ? ' (critical: ' . implode(', ', $critical) . ')' : ''));
        }
        return $count;
    }

    private function log(LabPartner $partner, string $format, string $status, ?LabOrder $order, ?string $ref, int $count, ?string $error, string $raw): array
    {
        DB::connection('tenant')->table('lab_inbound_messages')->insert([
            'partner_id' => $partner->id, 'format' => $format, 'status' => $status, 'lab_order_id' => $order?->id,
            'order_reference' => $ref ? mb_substr($ref, 0, 60) : null, 'results_count' => $count, 'error' => $error,
            'raw' => in_array($status, ['unmatched', 'rejected', 'error'], true) ? $raw : null, 'created_at' => now(),
        ]);
        $partner->forceFill(['last_received_at' => now(), 'last_feed_error' => $error ? mb_substr($error, 0, 255) : null])->save();
        return ['status' => $status, 'order' => $order, 'count' => $count, 'error' => $error];
    }
}
