<?php

namespace App\Labs;

use App\Billing\ChargeException;
use App\Billing\ChargeService;
use App\Models\Tenant\Encounter;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabOrderItem;
use App\Models\Tenant\LabPanel;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Services\BillingService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lab orders from ordering to the specimen leaving the centre.
 *
 *   Ordered (now, or scheduled for a date) → specimen collected → [outside-lab tests] sent to the lab
 *
 * In-house tests stay with the centre after collection; outside-lab tests are then sent to the
 * lab the centre uses. The charge for each test is added when its specimen is collected (never
 * at ordering), onto the patient's visit if they have one open today, or onto a lab bill if not.
 * Staff can still change those charges at checkout.
 */
class LabWorkflow
{
    public function __construct(private ChargeService $charges, private BillingService $billing, private AuditService $audit) {}

    public static function canOrder(?User $u): bool
    {
        return (bool) $u?->hasPermission('lab.orders.create');
    }

    public static function canCollect(?User $u): bool
    {
        return (bool) $u && ($u->hasPermission('lab.specimens.collect') || $u->hasPermission('lab.results.enter'));
    }

    /**
     * @param array<int> $testIds
     * @param array<int> $panelIds
     */
    public function order(User $user, Patient $patient, array $testIds, array $panelIds = [], ?int $encounterId = null,
                          ?string $scheduledFor = null, string $priority = 'routine', ?string $clinicalNotes = null,
                          ?string $patientInstructions = null): LabOrder
    {
        if (!self::canOrder($user)) throw new LabException('Your role can\'t order lab tests.');
        $tests = LabTest::on('tenant')->where('is_active', true)->whereIn('id', array_unique(array_map('intval', $testIds)))->get();
        $panels = LabPanel::on('tenant')->where('is_active', true)->whereIn('id', array_unique(array_map('intval', $panelIds)))->get();
        if ($tests->isEmpty() && $panels->isEmpty()) throw new LabException('Choose at least one test.');

        $date = null;
        if ($scheduledFor) {
            $date = Carbon::parse($scheduledFor)->startOfDay();
            if ($date->isBefore(today())) throw new LabException('The collection date can\'t be in the past.');
            if ($date->isAfter(today()->addYear())) throw new LabException('Schedule within the next year.');
        }
        $encounter = $encounterId ? Encounter::on('tenant')->where('patient_id', $patient->id)->find($encounterId) : null;
        if ($encounterId && !$encounter) throw new LabException('That visit doesn\'t belong to this patient.');
        $fasting = $tests->contains('fasting', true) || $panels->contains('fasting', true);

        $order = DB::connection('tenant')->transaction(function () use ($user, $patient, $tests, $panels, $encounter, $date, $priority, $clinicalNotes, $patientInstructions, $fasting) {
            $order = LabOrder::on('tenant')->create([
                'order_number' => $this->nextNumber(),
                'patient_id' => $patient->id,
                'encounter_id' => $encounter?->id,
                'ordered_by' => $user->id,
                'branch_id' => $encounter?->branch_id ?? $user->branch_id ?? $patient->branch_id,
                'status' => LabOrder::STATUS_PENDING,
                'order_type' => $priority === 'stat' ? 'stat' : ($fasting ? 'fasting' : 'routine'),
                'fasting' => $fasting,
                'scheduled_for' => $date && $date->isAfter(today()) ? $date->toDateString() : null,
                'clinical_notes' => $clinicalNotes ? mb_substr(trim($clinicalNotes), 0, 2000) : null,
                'patient_instructions' => $patientInstructions ? mb_substr(trim($patientInstructions), 0, 2000) : null,
                'ordered_at' => now(),
            ]);
            foreach ($panels as $p) {
                LabOrderItem::on('tenant')->create(['lab_order_id' => $order->id, 'lab_panel_id' => $p->id, 'test_name' => $p->name,
                    'test_code' => $p->code, 'service_id' => $p->service_id, 'performed_by' => $p->performed_by, 'partner_id' => $p->partner_id]);
            }
            foreach ($tests as $t) {
                LabOrderItem::on('tenant')->create(['lab_order_id' => $order->id, 'lab_test_id' => $t->id, 'test_name' => $t->name,
                    'test_code' => $t->code, 'loinc_code' => $t->loinc_code, 'service_id' => $t->service_id,
                    'performed_by' => $t->performed_by, 'partner_id' => $t->partner_id]);
            }
            return $order;
        });

        $this->audit->logTenant('lab.ordered', 'Patient', $patient->id, null, [
            'order' => $order->order_number, 'tests' => $order->items()->pluck('test_name')->all(),
            'scheduled_for' => $order->scheduled_for?->toDateString(), 'priority' => $order->order_type,
        ], "Lab order {$order->order_number}");
        return $order->load('items');
    }

    /** Record the specimen as taken and add the charges. */
    public function collect(User $user, LabOrder $order): LabOrder
    {
        if (!self::canCollect($user)) throw new LabException('Your role can\'t record specimen collection.');
        if ($order->status !== LabOrder::STATUS_PENDING) throw new LabException('This order has already been collected or cancelled.');

        DB::connection('tenant')->transaction(function () use ($user, $order) {
            $order->update(['status' => LabOrder::STATUS_SPECIMEN_COLLECTED, 'collected_at' => now(), 'collected_by' => $user->id]);
            $this->charge($user, $order->fresh('items'));
        });
        $order->refresh();
        $this->audit->logTenant('lab.collected', 'Patient', $order->patient_id, null,
            ['order' => $order->order_number, 'billed_to' => $order->invoice_id ? 'lab bill' : 'visit #' . $order->encounter_id], "Specimen collected for {$order->order_number}");
        return $order;
    }

    /** Outside-lab tests leave the centre. */
    public function send(User $user, LabOrder $order, ?int $partnerId): LabOrder
    {
        if (!self::canCollect($user)) throw new LabException('Your role can\'t send specimens.');
        if ($order->status !== LabOrder::STATUS_SPECIMEN_COLLECTED) throw new LabException('Collect the specimen before sending it.');
        if (!$order->hasExternal()) throw new LabException('All the tests on this order are done in-house.');
        if ($partnerId && !DB::connection('tenant')->table('lab_partners')->where('id', $partnerId)->where('is_active', true)->exists()) {
            throw new LabException('Choose one of your outside labs.');
        }
        $order->update(['status' => LabOrder::STATUS_SENT_TO_LAB, 'sent_to_lab_at' => now(), 'sent_by' => $user->id,
            'partner_id' => $partnerId ?: $order->partner_id]);
        $this->audit->logTenant('lab.sent', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'partner_id' => $partnerId], "Sent {$order->order_number} to the lab");
        return $order->fresh();
    }

    /** Only before the specimen is taken: nothing has been charged yet, so nothing needs undoing. */
    public function cancel(User $user, LabOrder $order, string $reason): LabOrder
    {
        if (!self::canOrder($user) && !self::canCollect($user)) throw new LabException('Your role can\'t cancel lab orders.');
        if ($order->status !== LabOrder::STATUS_PENDING) {
            throw new LabException('The specimen has already been taken, so this order can\'t be cancelled here. Remove the charge at checkout if the test won\'t be done.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) throw new LabException('Give a short reason for cancelling.');
        $order->update(['status' => LabOrder::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => mb_substr($reason, 0, 255)]);
        $this->audit->logTenant('lab.cancelled', 'Patient', $order->patient_id, null, ['order' => $order->order_number, 'reason' => $reason], "Cancelled {$order->order_number}");
        return $order->fresh();
    }

    /** Today's open visit, or the order's own visit if it is today; null means a lab-only bill. */
    private function visitFor(LabOrder $order): ?Encounter
    {
        $open = Encounter::on('tenant')->where('patient_id', $order->patient_id)->whereDate('encounter_date', today())
            ->whereNotIn('status', ['completed', 'cancelled', 'no_show'])->latest('id')->first();
        if ($open) return $open;
        $own = $order->encounter_id ? Encounter::on('tenant')->find($order->encounter_id) : null;
        return $own && $own->encounter_date?->isToday() && !in_array($own->status, ['cancelled', 'no_show'], true) ? $own : null;
    }

    private function charge(User $user, LabOrder $order): void
    {
        $items = $order->items->filter(fn ($i) => $i->service_id && !$i->charge_id && !$i->invoice_item_id);
        if ($items->isEmpty()) return;
        $visit = ChargeService::canCharge($user) ? $this->visitFor($order) : null;

        if ($visit) {
            if (!$order->encounter_id) $order->update(['encounter_id' => $visit->id]);
            foreach ($items as $item) {
                try {
                    $c = $this->charges->add($user, $visit->id, $item->service_id, 1, 'lab', [], null,
                        mb_substr($item->test_name, 0, 255), 'lab_order_item', $item->id);
                    $item->update(['charge_id' => $c->id]);
                } catch (ChargeException) {
                    // The price-list item was switched off: the test is still recorded; staff add the charge by hand.
                }
            }
            return;
        }

        $inv = $order->invoice_id ? \App\Models\Tenant\Invoice::on('tenant')->find($order->invoice_id) : null;
        if (!$inv || !$inv->isDraft()) {
            $inv = $this->billing->createInvoice($order->patient_id, (int) ($order->branch_id ?? $user->branch_id), $user->id, null,
                Patient::on('tenant')->find($order->patient_id)?->insurance_provider_id, "Lab order {$order->order_number}");
            $order->update(['invoice_id' => $inv->id]);
        }
        foreach ($items as $item) {
            $line = $this->billing->addServiceItem($inv, $item->service_id);
            $line->update(['description' => mb_substr($item->test_name, 0, 255)]);
            $item->update(['invoice_item_id' => $line->id]);
        }
    }

    private function nextNumber(): string
    {
        $prefix = 'LAB-' . now()->format('Ymd') . '-';
        $last = LabOrder::on('tenant')->where('order_number', 'like', $prefix . '%')->orderByDesc('order_number')->value('order_number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        return $prefix . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /** Status shown to staff, which depends on where the tests are done. */
    public static function stage(LabOrder $o): string
    {
        return match (true) {
            $o->status === LabOrder::STATUS_CANCELLED => 'cancelled',
            $o->status === LabOrder::STATUS_PENDING && $o->scheduled_for && $o->scheduled_for->isAfter(today()) => 'scheduled',
            $o->status === LabOrder::STATUS_PENDING => 'to_collect',
            $o->status === LabOrder::STATUS_SPECIMEN_COLLECTED && $o->hasExternal() => 'to_send',
            $o->status === LabOrder::STATUS_SPECIMEN_COLLECTED => 'in_house',
            in_array($o->status, [LabOrder::STATUS_SENT_TO_LAB, LabOrder::STATUS_PROCESSING], true) => 'at_lab',
            in_array($o->status, [LabOrder::STATUS_PARTIAL_RESULTS, LabOrder::STATUS_RESULTS_RECEIVED], true) => 'results_in',
            $o->status === LabOrder::STATUS_RESULTS_REVIEWED => 'reviewed',
            default => 'other',
        };
    }

    public const STAGES = [
        'to_collect' => 'To collect',
        'scheduled' => 'Scheduled',
        'to_send' => 'Collected, to send out',
        'in_house' => 'Being done in-house',
        'at_lab' => 'At the outside lab',
        'results_in' => 'Results in, to review',
        'reviewed' => 'Reviewed',
        'cancelled' => 'Cancelled',
    ];
}
