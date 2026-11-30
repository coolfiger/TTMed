<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class Cancellations extends Report
{
    public function key(): string { return 'cancellations'; }
    public function title(): string { return 'Cancelled invoices & voided payments'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Every cancelled invoice and voided payment, with who did it and why — a control report for owners.'; }
    public function identifiesPatients(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $users = $this->userNames();
        $inv = $this->between($this->branch($this->db()->table('invoices'), $f, 'invoices.branch_id'), $f, 'invoices.cancelled_at')
            ->leftJoin('patients', 'patients.id', '=', 'invoices.patient_id')
            ->whereNotNull('invoices.cancelled_at')
            ->get(['invoices.cancelled_at AS at', 'invoices.invoice_number AS ref', 'invoices.total AS amount', 'invoices.cancelled_by AS by', 'invoices.cancellation_reason AS reason', 'patients.patient_number']);
        $pay = $this->between($this->branch($this->db()->table('payments'), $f, 'payments.branch_id'), $f, 'payments.voided_at')
            ->leftJoin('patients', 'patients.id', '=', 'payments.patient_id')
            ->where('payments.voided', true)
            ->get(['payments.voided_at AS at', 'payments.payment_reference AS ref', 'payments.amount', 'payments.voided_by AS by', 'payments.void_reason AS reason', 'patients.patient_number']);

        $rows = [];
        foreach ($inv as $r) $rows[] = ['at' => $r->at, 'type' => 'Invoice cancelled', 'ref' => $r->ref, 'patient_no' => $r->patient_number, 'amount' => (int) $r->amount, 'by' => $users[$r->by] ?? '—', 'reason' => $r->reason];
        foreach ($pay as $r) $rows[] = ['at' => $r->at, 'type' => 'Payment voided', 'ref' => $r->ref, 'patient_no' => $r->patient_number, 'amount' => (int) $r->amount, 'by' => $users[$r->by] ?? '—', 'reason' => $r->reason];
        usort($rows, fn ($a, $b) => strcmp($a['at'], $b['at']));
        $noReason = count(array_filter($rows, fn ($r) => !trim((string) $r['reason'])));

        return [
            'cards' => [self::card('Invoices cancelled', count($inv)), self::card('Value cancelled', (int) $inv->sum('amount'), null, 'normal', 'money'),
                        self::card('Payments voided', count($pay)), self::card('Value voided', (int) $pay->sum('amount'), null, 'normal', 'money'),
                        self::card('Missing a reason', $noReason, null, $noReason ? 'alert' : 'normal')],
            'columns' => ['at' => ['label' => 'When', 'type' => 'datetime'], 'type' => ['label' => 'Type'], 'ref' => ['label' => 'Reference'], 'patient_no' => ['label' => 'Patient no.'],
                          'amount' => ['label' => 'Amount', 'type' => 'money'], 'by' => ['label' => 'By'], 'reason' => ['label' => 'Reason']],
            'rows' => $rows,
        ];
    }
}
