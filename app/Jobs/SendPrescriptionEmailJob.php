<?php

namespace App\Jobs;

use App\Models\Tenant\Prescription;
use App\Models\Tenant\PrescriptionDeliveryLog;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPrescriptionEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        private readonly int    $prescriptionId,
        private readonly int    $deliveryLogId,
        private readonly string $recipientEmail,
        private readonly string $tenantUuid,
    ) {}

    public function handle(TenantContext $tenantContext, CentreSettingsService $settings): void
    {
        $log = PrescriptionDeliveryLog::on('tenant')->find($this->deliveryLogId);

        if (!$log) {
            return;
        }

        $prescription = Prescription::on('tenant')
            ->with(['patient', 'doctor.staffProfile', 'items'])
            ->find($this->prescriptionId);

        if (!$prescription || !$prescription->isIssued()) {
            $log->update(['status' => 'failed', 'error_message' => 'Prescription not found or not issued.']);
            return;
        }

        // Sent through the platform's SMTP2GO account from noreply@ttmed.app, in the centre's name,
        // with replies going to the centre (Platform → Settings, Settings → General).
        $fromName = trim((string) $settings->get('centre_name', '')) ?: (app(\App\Tenancy\TenantContext::class)->get()?->name ?? 'TTMed');

        $log->update(['status' => 'sent', 'dispatched_at' => now()]);

        try {
            Mail::send([], [], function ($message) use ($prescription, $fromName) {
                app(\App\Platform\PlatformMail::class)->asCentre($message);
                $message
                    ->to($this->recipientEmail)
                    ->subject("Prescription {$prescription->prescription_number}")
                    ->attach($prescription->pdf_path, [
                        'as'   => "Prescription_{$prescription->prescription_number}.pdf",
                        'mime' => 'application/pdf',
                    ])
                    ->html(
                        "Dear " . e($prescription->patient->full_name) . ",<br><br>" .
                        "Please find your prescription attached.<br><br>" .
                        "Regards,<br>" . e($fromName)
                    );
            });

            $log->update(['status' => 'sent', 'dispatched_at' => now()]);
        } catch (\Exception $e) {
            Log::error("SendPrescriptionEmailJob failed: {$e->getMessage()}");
            $log->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
        }
    }

    public function failed(\Throwable $e): void
    {
        $log = PrescriptionDeliveryLog::on('tenant')->find($this->deliveryLogId);
        $log?->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
    }
}
