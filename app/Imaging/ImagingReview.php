<?php

namespace App\Imaging;

use App\Models\Tenant\DocumentInboundLog;
use App\Models\Tenant\ImagingOrder;
use App\Models\Tenant\ImagingReport;
use App\Models\Tenant\User;
use App\Services\AuditService;

/** A doctor confirming they have read an imaging report. Used by the Imaging screen and the results inbox. */
class ImagingReview
{
    public function __construct(private AuditService $audit) {}

    public static function canReview(?User $u): bool
    {
        return (bool) $u?->hasPermission('imaging.review');
    }

    public function markReviewed(User $user, ImagingOrder $order): void
    {
        abort_unless(self::canReview($user), 403);
        $order->update(['status' => 'report_reviewed', 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
        $order->report?->update(['reviewed_by' => $user->id, 'reviewed_at' => now()]);
        DocumentInboundLog::on('tenant')->where('reference_type', ImagingReport::class)->where('reference_id', $order->report?->id)
            ->whereNotIn('status', ['reviewed'])->update(['status' => 'reviewed', 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
        $this->audit->logTenant(action: 'imaging.report.reviewed', resourceType: 'imaging_order', resourceId: $order->id,
            newValues: ['patient_id' => $order->patient_id], description: "Imaging order #{$order->order_number} marked reviewed");
    }
}
