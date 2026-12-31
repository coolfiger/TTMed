<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Labs\LabFeed;
use App\Models\Tenant\LabPartner;
use Illuminate\Http\Request;

/**
 * POST /api/lab/partners/{partner}/results: an outside lab sends results for orders sent to it.
 * The body is an HL7 v2 ORU^R01 message or a FHIR R4 DiagnosticReport (whichever the lab is set
 * up for), signed with HMAC-SHA256 of the raw body in the X-TTMed-Signature header.
 */
class LabPartnerFeedController extends Controller
{
    public function __invoke(Request $request, int $partner, LabFeed $feed)
    {
        $lab = LabPartner::on('tenant')->where('is_active', true)->find($partner);
        $body = $request->getContent();
        if (!$lab || !$lab->verifies($body, (string) $request->header('X-TTMed-Signature', ''))) {
            return response()->json(['status' => 'unauthorized'], 401);
        }
        if (strlen($body) > 2 * 1024 * 1024) return response()->json(['status' => 'too_large'], 413);
        $r = $feed->receive($lab, $lab->feed_format, $body);
        $code = match ($r['status']) { 'matched' => 200, 'unmatched' => 202, default => 422 };
        return response()->json(['status' => $r['status'], 'results' => $r['count'], 'order' => $r['order']?->order_number, 'error' => $r['error']], $code);
    }
}
