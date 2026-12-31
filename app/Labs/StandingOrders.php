<?php

namespace App\Labs;

use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabStandingOrder;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Standing lab orders: the same tests on a schedule (HbA1c every 3 months, INR every 2 weeks).
 * Each time one comes due, a scheduled order is created ahead of time so it shows in the Labs
 * worklist, under the doctor who set it up. Nothing is charged until the specimen is taken.
 */
class StandingOrders
{
    /** How many days ahead of the due date the order appears as "Scheduled". */
    public const LEAD_DAYS = 14;

    public function __construct(private LabWorkflow $labs, private AuditService $audit) {}

    public function create(User $user, Patient $patient, array $testIds, array $panelIds, int $every, string $unit, CarbonInterface $firstDue,
                           ?int $times = null, ?string $notes = null, ?string $instructions = null): LabStandingOrder
    {
        if (!LabWorkflow::canOrder($user)) throw new LabException('Your role can\'t order lab tests.');
        if (!in_array($unit, ['week', 'month'], true) || $every < 1 || $every > ($unit === 'week' ? 52 : 24)) throw new LabException('Choose how often: every 1 to 52 weeks or 1 to 24 months.');
        if (!$testIds && !$panelIds) throw new LabException('Choose at least one test.');
        $s = LabStandingOrder::on('tenant')->create([
            'patient_id' => $patient->id, 'ordered_by' => $user->id, 'branch_id' => $user->branch_id ?? $patient->branch_id,
            'test_ids' => array_values(array_map('intval', $testIds)), 'panel_ids' => array_values(array_map('intval', $panelIds)),
            'every' => $every, 'unit' => $unit, 'next_due' => $firstDue->toDateString(), 'remaining' => $times && $times > 0 ? min($times, 99) : null,
            'status' => 'active', 'clinical_notes' => $notes ? mb_substr($notes, 0, 2000) : null, 'patient_instructions' => $instructions ? mb_substr($instructions, 0, 2000) : null,
        ]);
        $this->audit->logTenant('lab.standing_created', 'Patient', $patient->id, null, ['standing_order' => $s->id, 'what' => $s->describe(), 'first_due' => $s->next_due->toDateString()],
            'Standing lab order: ' . $s->describe());
        return $s;
    }

    public static function next(CarbonInterface $from, int $every, string $unit): Carbon
    {
        $d = Carbon::parse($from);
        return $unit === 'week' ? $d->addWeeks($every) : $d->addMonthsNoOverflow($every);
    }

    /** Create the orders coming due in the next LEAD_DAYS. Safe to run any number of times. */
    public function generate(): int
    {
        $made = 0;
        $due = LabStandingOrder::on('tenant')->where('status', 'active')->whereDate('next_due', '<=', today()->addDays(self::LEAD_DAYS))->get();
        foreach ($due as $s) {
            // One open order at a time: don't stack orders if the last one was never collected.
            $open = LabOrder::on('tenant')->where('standing_order_id', $s->id)->where('status', LabOrder::STATUS_PENDING)->exists();
            if ($open) continue;
            $doctor = User::on('tenant')->where('is_active', true)->find($s->ordered_by);
            $patient = Patient::on('tenant')->where('is_active', true)->find($s->patient_id);
            if (!$doctor || !$patient || !LabWorkflow::canOrder($doctor)) {
                $s->update(['status' => 'paused']);
                continue;
            }
            $date = $s->next_due->isBefore(today()) ? today() : $s->next_due;
            try {
                $order = $this->labs->order($doctor, $patient, $s->test_ids ?? [], $s->panel_ids ?? [], null, $date->toDateString(), 'routine',
                    $s->clinical_notes, $s->patient_instructions);
            } catch (LabException) {
                $s->update(['status' => 'paused']); // tests switched off: someone needs to look at it
                continue;
            }
            $order->update(['standing_order_id' => $s->id]);
            $remaining = $s->remaining !== null ? $s->remaining - 1 : null;
            $s->update(['last_order_id' => $order->id, 'next_due' => self::next($s->next_due, $s->every, $s->unit)->toDateString(),
                'remaining' => $remaining, 'status' => $remaining === 0 ? 'ended' : 'active']);
            $made++;
        }
        return $made;
    }

    public function setStatus(User $user, LabStandingOrder $s, string $status): void
    {
        if (!LabWorkflow::canOrder($user)) throw new LabException('Your role can\'t change standing orders.');
        if (!in_array($status, ['active', 'paused', 'ended'], true) || $s->status === 'ended') throw new LabException('This standing order has ended.');
        $s->update(['status' => $status]);
        $this->audit->logTenant('lab.standing_' . $status, 'Patient', $s->patient_id, null, ['standing_order' => $s->id], 'Standing lab order ' . $status . ': ' . $s->describe());
    }
}
