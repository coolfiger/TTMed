<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class InsuranceClaims extends Report
{
    public function key(): string { return 'insurance_claims'; }
    public function title(): string { return 'Insurance claims by insurer'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Claims submitted, approved and paid for each insurer, and what each insurer still owes.'; }

    public function run(ReportFilters $f): array
    {
        $claims = $this->between($this->branch($this->db()->table('insurance_claims')
                ->join('invoices', 'invoices.id', '=', 'insurance_claims.invoice_id'), $f, 'invoices.branch_id'), $f, 'insurance_claims.created_at')
            ->leftJoin('insurance_providers', 'insurance_providers.id', '=', 'insurance_claims.insurance_provider_id')
            ->get(['insurance_providers.name AS insurer', 'insurance_claims.status', 'insurance_claims.claimed_amount', 'insurance_claims.approved_amount', 'insurance_claims.paid_amount']);

        $rows = [];
        foreach ($claims->groupBy(fn ($c) => $c->insurer ?? 'Unknown insurer') as $insurer => $list) {
            $claimed = (int) $list->sum('claimed_amount'); $paid = (int) $list->sum('paid_amount');
            $rows[] = ['insurer' => $insurer, 'claims' => $list->count(),
                       'pending' => $list->whereIn('status', ['draft', 'submitted', 'pending'])->count(),
                       'rejected' => $list->whereIn('status', ['rejected', 'denied'])->count(),
                       'claimed' => $claimed, 'approved' => (int) $list->sum('approved_amount'), 'paid' => $paid,
                       'owed' => max(0, (int) $list->whereNotIn('status', ['rejected', 'denied', 'cancelled'])->sum(fn ($c) => ($c->approved_amount ?: $c->claimed_amount) - $c->paid_amount))];
        }
        usort($rows, fn ($a, $b) => $b['owed'] <=> $a['owed']);
        $owed = array_sum(array_column($rows, 'owed'));

        return [
            'cards' => [self::card('Claims', array_sum(array_column($rows, 'claims'))), self::card('Claimed', array_sum(array_column($rows, 'claimed')), null, 'normal', 'money'),
                        self::card('Paid by insurers', array_sum(array_column($rows, 'paid')), null, 'normal', 'money'),
                        self::card('Still owed', $owed, null, $owed ? 'warn' : 'normal', 'money')],
            'columns' => ['insurer' => ['label' => 'Insurer'], 'claims' => ['label' => 'Claims', 'type' => 'int'], 'pending' => ['label' => 'Pending', 'type' => 'int'],
                          'rejected' => ['label' => 'Rejected', 'type' => 'int'], 'claimed' => ['label' => 'Claimed', 'type' => 'money'], 'approved' => ['label' => 'Approved', 'type' => 'money'],
                          'paid' => ['label' => 'Paid', 'type' => 'money'], 'owed' => ['label' => 'Still owed', 'type' => 'money']],
            'rows' => $rows,
            'chart' => $rows ? ['type' => 'bar', 'money' => true, 'labels' => array_column($rows, 'insurer'), 'series' => [['label' => 'Claimed', 'data' => array_column($rows, 'claimed')], ['label' => 'Paid', 'data' => array_column($rows, 'paid')]]] : null,
            'notes' => ['Still owed = approved (or claimed, if not yet approved) minus paid, excluding rejected and cancelled claims.'],
        ];
    }
}
