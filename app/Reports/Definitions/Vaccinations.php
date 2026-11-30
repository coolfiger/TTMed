<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class Vaccinations extends Report
{
    public function key(): string { return 'vaccinations'; }
    public function title(): string { return 'Vaccinations given'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Doses given by vaccine and dose number — useful for stock ordering and immunisation returns.'; }

    public function run(ReportFilters $f): array
    {
        $rows = $this->onDates($this->branch($this->db()->table('patient_vaccinations'), $f, 'patient_vaccinations.branch_id'), $f, 'patient_vaccinations.administered_on')
            ->join('vaccine_catalog', 'vaccine_catalog.id', '=', 'patient_vaccinations.vaccine_catalog_id')
            ->selectRaw('vaccine_catalog.name AS vaccine, patient_vaccinations.dose_number AS dose, COUNT(*) AS n, COUNT(DISTINCT patient_vaccinations.patient_id) AS p')
            ->groupBy('vaccine_catalog.name', 'patient_vaccinations.dose_number')->orderBy('vaccine_catalog.name')->orderBy('patient_vaccinations.dose_number')->get()
            ->map(fn ($r) => ['vaccine' => $r->vaccine, 'dose' => 'Dose ' . $r->dose, 'given' => (int) $r->n, 'patients' => (int) $r->p])->all();
        $byVaccine = collect($rows)->groupBy('vaccine')->map(fn ($g) => $g->sum('given'));
        return [
            'cards' => [self::card('Doses given', array_sum(array_column($rows, 'given'))), self::card('Vaccines used', $byVaccine->count())],
            'columns' => ['vaccine' => ['label' => 'Vaccine'], 'dose' => ['label' => 'Dose'], 'given' => ['label' => 'Doses given', 'type' => 'int'], 'patients' => ['label' => 'Patients', 'type' => 'int']],
            'rows' => $rows,
            'chart' => $byVaccine->count() ? ['type' => 'bar', 'horizontal' => true, 'labels' => $byVaccine->keys()->all(), 'series' => [['label' => 'Doses', 'data' => $byVaccine->values()->all()]]] : null,
        ];
    }
}
