<?php

namespace App\Email;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\EncounterInstruction;
use App\Models\Tenant\FollowUp;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Patient;
use App\Models\Tenant\Prescription;
use App\Models\Tenant\QueueEntry;
use App\Models\Tenant\User;
use App\Platform\PlatformMail;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails to patients, in the centre's name, through the platform's SMTP2GO account.
 *
 * Sent straight away (not queued), so the person pressing the button sees whether it went.
 * Every attempt is written to document_emails and the audit log. Patient information goes
 * only in PDF attachments and the message body, never in a link.
 */
class PatientMailer
{
    public function __construct(
        private PatientDocuments $documents,
        private CentreSettingsService $settings,
        private PlatformMail $mail,
        private AuditService $audit,
    ) {}

    public function allowed(User $user, string $type): bool
    {
        $perms = PatientDocuments::TYPES[$type][1] ?? null;
        return $perms !== null && $user->hasAnyPermission($perms);
    }

    /** Email one document to a patient (or another address the staff member typed in). */
    public function sendDocument(User $user, string $type, int $id, string $to, ?string $note = null): void
    {
        if (!$this->allowed($user, $type)) throw new EmailException('Your role can\'t email this document.');
        $to = strtolower(trim($to));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new EmailException('Enter a valid email address.');
        $doc = $this->documents->build($type, $id);

        $subject = $doc['title'] . ' from ' . $this->centreName();
        $html = view('mail.patient.document', $this->common() + [
            'patient' => $doc['patient'], 'title' => $doc['title'], 'label' => PatientDocuments::label($type),
            'note' => trim((string) $note) ?: null,
        ])->render();
        $this->deliver($to, $doc['patient']?->full_name, $subject, $html, [[$doc['filename'], $doc['pdf']]], [
            'document_type' => $type, 'document_id' => $id, 'patient_id' => $doc['patient']?->id,
            'encounter_id' => $doc['encounter_id'], 'trigger' => 'manual', 'sent_by' => $user->id,
        ], throw: true);
    }

    /**
     * The thank-you after checkout: next appointment or follow-up, the invoice, and the doctor's
     * prescription and care instructions, as the centre has chosen in Settings → Email.
     * Never throws: checkout must not fail because an email couldn't go.
     */
    public function afterCheckout(QueueEntry $entry, ?int $userId = null): ?string
    {
        try {
            if (!$this->settings->get('email.checkout_thanks', true)) return null;
            $patient = Patient::on('tenant')->find($entry->patient_id);
            $to = strtolower(trim((string) $patient?->email));
            if (!$patient || !filter_var($to, FILTER_VALIDATE_EMAIL)) return null;
            if (!$entry->encounter_id) return null;
            $already = DB::connection('tenant')->table('document_emails')
                ->where('document_type', 'visit_summary')->where('encounter_id', $entry->encounter_id)->where('status', 'sent')->exists();
            if ($already) return null;

            $attachments = [];
            $sections = [];

            $invoices = Invoice::on('tenant')->where('encounter_id', $entry->encounter_id)->whereNotIn('status', ['draft', 'cancelled', 'void'])->orderBy('id')->get();
            if ($this->settings->get('email.checkout_attach_invoice', true)) {
                foreach ($invoices as $inv) {
                    try {
                        $d = $this->documents->build('invoice', $inv->id);
                        $attachments[] = [$d['filename'], $d['pdf']];
                    } catch (EmailException) {}
                }
            }
            $sections['paid'] = $invoices->sum('amount_paid');
            $sections['due'] = $invoices->sum('amount_due');

            $rx = Prescription::on('tenant')->with('items')->where('encounter_id', $entry->encounter_id)->where('status', 'issued')->latest('id')->first();
            if ($rx && $this->settings->get('email.checkout_attach_prescription', true)) {
                try {
                    $d = $this->documents->build('prescription', $rx->id);
                    $attachments[] = [$d['filename'], $d['pdf']];
                } catch (EmailException) {}
                $sections['medicines'] = $rx->items->map(fn ($i) => trim(implode(' ', array_filter([$i->medication_name, $i->strength])))
                    . ($i->dose || $i->frequency ? ': ' . trim(implode(' ', array_filter([$i->dose, $i->frequency, $i->duration ? "for {$i->duration} " . ($i->duration_unit ?? '') : null]))) : '')
                    . ($i->instructions ? ". {$i->instructions}" : ''))->all();
            }
            if ($this->settings->get('email.checkout_include_instructions', true)) {
                $ins = EncounterInstruction::on('tenant')->where('encounter_id', $entry->encounter_id)->first();
                $sections['instructions'] = collect($ins?->lines ?? [])->map(fn ($l) => trim((string) $l))->filter()->values()->all();
            }

            $sections['appointments'] = Appointment::on('tenant')->with('doctor.staffProfile', 'branch')
                ->where('patient_id', $patient->id)->whereDate('appointment_date', '>=', today())
                ->whereIn('status', ['scheduled', 'confirmed'])
                ->orderBy('appointment_date')->orderBy('appointment_time')->limit(3)->get();
            $sections['follow_up'] = $sections['appointments']->isEmpty()
                ? FollowUp::on('tenant')->where('patient_id', $patient->id)->whereDate('target_date', '>=', today())->where('status', 'pending')->orderBy('target_date')->first()
                : null;

            $subject = 'Thank you for visiting ' . $this->centreName();
            $html = view('mail.patient.visit-summary', $this->common() + $sections + [
                'patient' => $patient, 'attachmentNames' => array_column($attachments, 0),
                'message' => trim((string) $this->settings->get('email.checkout_message', '')),
            ])->render();
            $this->deliver($to, $patient->full_name, $subject, $html, $attachments, [
                'document_type' => 'visit_summary', 'document_id' => $entry->id, 'patient_id' => $patient->id,
                'encounter_id' => $entry->encounter_id, 'trigger' => 'checkout', 'sent_by' => $userId,
            ]);
            return $to;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    public function centreName(): string
    {
        return trim((string) $this->settings->get('centre_name', '')) ?: (app(\App\Tenancy\TenantContext::class)->get()?->name ?? 'Your medical centre');
    }

    private function common(): array
    {
        return [
            'centre' => $this->centreName(),
            'centrePhone' => \App\Support\PhoneNumber::display((string) $this->settings->get('centre_phone', '')),
            'centreEmail' => (string) $this->settings->get('centre_email', ''),
            'centreAddress' => (string) $this->settings->get('centre_address', ''),
            'logoUrl' => app(\App\Branding\Branding::class)->centreUrl('document'),
        ];
    }

    private function deliver(string $to, ?string $name, string $subject, string $html, array $attachments, array $log, bool $throw = false): void
    {
        $row = $log + ['recipient' => $to, 'subject' => mb_substr($subject, 0, 200), 'attachments' => json_encode(array_column($attachments, 0)), 'created_at' => now()];
        try {
            Mail::html($html, function ($m) use ($to, $name, $subject, $attachments) {
                $this->mail->asCentre($m)->to($to, $name)->subject($subject);
                foreach ($attachments as [$file, $bytes]) $m->attachData($bytes, $file, ['mime' => 'application/pdf']);
            });
        } catch (\Throwable $e) {
            Log::error("Patient email failed ({$log['document_type']}): " . $e->getMessage());
            DB::connection('tenant')->table('document_emails')->insert($row + ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            if ($throw) throw new EmailException('The email could not be sent. Try again in a minute; if it keeps failing, ask TTMed support to check the mail settings.');
            return;
        }
        DB::connection('tenant')->table('document_emails')->insert($row + ['status' => 'sent']);
        $this->audit->logTenant('email.' . $log['document_type'] . '_sent', 'patient', $log['patient_id'], null,
            ['to' => $to, 'document_id' => $log['document_id'], 'attachments' => array_column($attachments, 0), 'trigger' => $log['trigger']],
            'Emailed ' . strtolower(PatientDocuments::label($log['document_type'])) . " to {$to}");
    }
}
