<?php

namespace App\Results;

use App\Imaging\ImagingReview;
use App\Labs\LabException;
use App\Labs\LabResults;
use App\Models\Tenant\ImagingOrder;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\User;
use Illuminate\Support\Collection;

/**
 * Everything waiting for a doctor's review in one list: lab results and imaging reports.
 * Critical first, then abnormal, then whatever has waited longest.
 *
 * "Mine" is what the doctor ordered. "Everyone" lets a doctor cover for an absent colleague.
 */
class ResultsInbox
{
    public function __construct(private LabResults $labs, private ImagingReview $imaging) {}

    public static function canUse(?User $u): bool
    {
        return LabResults::canReview($u) || ImagingReview::canReview($u);
    }

    /** @return Collection<int, array> */
    public function items(User $u, bool $everyone = false, bool $reviewed = false): Collection
    {
        $out = collect();
        if (LabResults::canReview($u)) {
            $q = LabOrder::on('tenant')->with(['patient', 'results', 'orderedBy:id,name', 'reviewedBy:id,name']);
            if ($reviewed) $q->where('status', LabOrder::STATUS_RESULTS_REVIEWED)->where('reviewed_by', $u->id)->where('reviewed_at', '>=', now()->subDays(14));
            else {
                $q->whereIn('status', [LabOrder::STATUS_RESULTS_RECEIVED, LabOrder::STATUS_PARTIAL_RESULTS]);
                if (!$everyone) $q->where('ordered_by', $u->id);
            }
            foreach ($q->limit(300)->get() as $o) {
                $abnormal = $o->results->where('flag', '!=', 'normal');
                $out->push([
                    'kind' => 'lab', 'key' => 'lab-' . $o->id, 'id' => $o->id, 'patient' => $o->patient,
                    'title' => $o->results->pluck('test_name')->unique()->take(6)->implode(', ') ?: $o->order_number,
                    'detail' => $abnormal->map(fn ($r) => $r->test_name . ' ' . $r->value . ($r->value_unit ? ' ' . $r->value_unit : '') . ' (' . (LabResults::FLAGS[$r->flag] ?? $r->flag) . ')')->take(6)->implode('; '),
                    'critical' => $o->results->contains('is_critical', true), 'abnormal' => $abnormal->count(),
                    'partial' => $o->status === LabOrder::STATUS_PARTIAL_RESULTS,
                    'received_at' => $o->results_received_at ?? $o->updated_at, 'ordered_by' => $o->orderedBy?->name,
                    'reviewed_at' => $o->reviewed_at, 'reviewed_by' => $o->reviewedBy?->name,
                    'url' => route('tenant.labs.order', $o->id), 'number' => $o->order_number,
                ]);
            }
        }
        if (ImagingReview::canReview($u)) {
            $q = ImagingOrder::on('tenant')->with(['patient', 'report']);
            if ($reviewed) $q->where('status', 'report_reviewed')->where('reviewed_by', $u->id)->where('reviewed_at', '>=', now()->subDays(14));
            else {
                $q->where('status', 'report_available');
                if (!$everyone) $q->where('ordered_by', $u->id);
            }
            $names = User::on('tenant')->whereIn('id', (clone $q)->pluck('ordered_by')->merge((clone $q)->pluck('reviewed_by'))->filter()->unique())->pluck('name', 'id');
            foreach ($q->limit(300)->get() as $o) {
                $r = $o->report;
                $out->push([
                    'kind' => 'imaging', 'key' => 'img-' . $o->id, 'id' => $o->id, 'patient' => $o->patient,
                    'title' => trim(($o->modality ? (ImagingOrder::MODALITIES[$o->modality] ?? $o->modality) : 'Imaging') . ' ' . $o->body_part),
                    'detail' => trim((string) ($r?->is_critical ? ($r->critical_finding ?: $r->impression) : $r?->impression)),
                    'critical' => (bool) $r?->is_critical, 'abnormal' => 0, 'partial' => false,
                    'received_at' => $o->report_received_at ?? $r?->report_datetime ?? $o->updated_at, 'ordered_by' => $names[$o->ordered_by] ?? null,
                    'reviewed_at' => $o->reviewed_at, 'reviewed_by' => $names[$o->reviewed_by] ?? null,
                    'url' => route('tenant.imaging.index') . '?search=' . urlencode((string) $o->order_number), 'number' => $o->order_number,
                ]);
            }
        }
        if ($reviewed) return $out->sortByDesc(fn ($i) => $i['reviewed_at'])->values();
        // Critical (oldest first), then abnormal (oldest first), then the rest (oldest first).
        return $out->sortBy(fn ($i) => sprintf('%d%015d', $i['critical'] ? 0 : ($i['abnormal'] ? 1 : 2), $i['received_at']?->getTimestamp() ?? 0))->values();
    }

    /** What the menu badge and the doctor's screen show: this doctor's waiting items. */
    public function counts(?User $u): array
    {
        if (!self::canUse($u)) return ['count' => 0, 'critical' => 0];
        $items = $this->items($u);
        return ['count' => $items->count(), 'critical' => $items->where('critical', true)->count()];
    }

    /** Review straight from the inbox. Only results with nothing abnormal: those need opening first. */
    public function quickReview(User $u, string $kind, int $id): void
    {
        if ($kind === 'lab') {
            $o = LabOrder::on('tenant')->with('results')->findOrFail($id);
            if ($o->results->contains(fn ($r) => $r->flag !== 'normal')) throw new LabException('This order has abnormal results. Open it to review them.');
            if ($o->status !== LabOrder::STATUS_RESULTS_RECEIVED) throw new LabException('Some results are still to come. Open the order to review what is in.');
            $this->labs->review($u, $o, null);
            return;
        }
        $o = ImagingOrder::on('tenant')->with('report')->findOrFail($id);
        if ($o->report?->is_critical) throw new LabException('This report has a critical finding. Open it to review it.');
        if ($o->status !== 'report_available') throw new LabException('There is no new report to review.');
        $this->imaging->markReviewed($u, $o);
    }

    /** Every complete lab order of this doctor's with all results normal. Returns how many. */
    public function reviewAllNormal(User $u): int
    {
        $n = 0;
        foreach ($this->items($u)->where('kind', 'lab')->where('abnormal', 0)->where('partial', false) as $i) {
            $this->quickReview($u, 'lab', $i['id']);
            $n++;
        }
        return $n;
    }
}
