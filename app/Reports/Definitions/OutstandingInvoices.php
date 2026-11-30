<?php

namespace App\Reports\Definitions;

use App\Reports\BillableStatuses;
use App\Reports\Report;
use App\Reports\ReportFilters;

class OutstandingInvoices extends Report
{
    public function key(): string { return 'outstanding_invoices'; }
    public function title(): string { return 'Outstanding invoices (ageing)'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Every unpaid balance as of today, grouped into 0–30, 31–60, 61–90 and over-90-day buckets.'; }
    public function usesDateRange(): bool { return false; }
    public function identifiesPatients(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $insurers = $this->db()->table('insurance_providers')->pluck('name', 'id');
        $rows = $this->branch($this->db()->table('invoices'), $f, 'invoices.branch_id')
            ->leftJoin('patients', 'patients.id', '=', 'invoices.patient_id')
            ->whereNotIn('invoices.status', BillableStatuses::EXCLUDED)
            ->where('invoices.amount_due', '>', 0)
            ->orderBy('invoices.created_at')
            ->get(['invoices.invoice_number', 'invoices.created_at', 'invoices.total', 'invoices.amount_paid', 'invoices.amount_due', 'invoices.insurance_provider_id',
                   'patients.patient_number', 'patients.first_name', 'patients.last_name'])
            ->map(function ($i) use ($insurers) {
                $age = (int) \Carbon\Carbon::parse($i->created_at)->startOfDay()->diffInDays(now()->startOfDay());
                return ['invoice' => $i->invoice_number, 'date' => $i->created_at, 'patient' => trim($i->first_name . ' ' . $i->last_name), 'patient_no' => $i->patient_number,
                        'insurer' => $insurers[$i->insurance_provider_id] ?? 'Self-pay', 'total' => (int) $i->total, 'paid' => (int) $i->amount_paid,
                        'due' => (int) $i->amount_due, 'age' => $age, 'bucket' => $age <= 30 ? '0–30 days' : ($age <= 60 ? '31–60 days' : ($age <= 90 ? '61–90 days' : 'Over 90 days'))];
            })->all();

        $bucket = fn ($b) => array_sum(array_map(fn ($r) => $r['bucket'] === $b ? $r['due'] : 0, $rows));
        return [
            'cards' => [
                self::card('Total outstanding', array_sum(array_column($rows, 'due')), count($rows) . ' invoices', 'normal', 'money'),
                self::card('0–30 days', $bucket('0–30 days'), null, 'normal', 'money'),
                self::card('31–60 days', $bucket('31–60 days'), null, 'warn', 'money'),
                self::card('61–90 days', $bucket('61–90 days'), null, 'warn', 'money'),
                self::card('Over 90 days', $bucket('Over 90 days'), null, $bucket('Over 90 days') ? 'alert' : 'normal', 'money'),
            ],
            'columns' => [
                'invoice' => ['label' => 'Invoice'], 'date' => ['label' => 'Date', 'type' => 'date'], 'patient' => ['label' => 'Patient'],
                'patient_no' => ['label' => 'Patient no.'], 'insurer' => ['label' => 'Insurer'], 'total' => ['label' => 'Total', 'type' => 'money'],
                'paid' => ['label' => 'Paid', 'type' => 'money'], 'due' => ['label' => 'Balance', 'type' => 'money'],
                'age' => ['label' => 'Days', 'type' => 'int'], 'bucket' => ['label' => 'Bucket'],
            ],
            'rows' => $rows,
            'notes' => ['Ageing is calculated as of today, from the invoice date. This report lists patients by name: handle printed and exported copies as confidential.'],
        ];
    }
}
