<?php

namespace App\Reports;

/**
 * All available reports, discovered from app/Reports/Definitions.
 */
final class ReportRegistry
{
    private static ?array $reports = null;

    /** @return array<string, Report> */
    public static function all(): array
    {
        if (self::$reports === null) {
            $r = [];
            foreach (glob(__DIR__ . '/Definitions/*.php') as $file) {
                $class = __NAMESPACE__ . '\\Definitions\\' . basename($file, '.php');
                if (class_exists($class) && is_subclass_of($class, Report::class)) {
                    $obj = new $class();
                    $r[$obj->key()] = $obj;
                }
            }
            // Most-used first within each category; anything new goes to the end.
            $order = ['revenue_summary', 'payments_by_method', 'outstanding_invoices', 'insurance_claims', 'revenue_by_service', 'revenue_by_doctor', 'cashier_shifts', 'cancellations',
                      'visits_summary', 'wait_times', 'doctor_activity', 'appointments', 'queue_outcomes', 'new_patients', 'follow_ups', 'observation_usage', 'inventory_stock', 'inventory_movements',
                      'top_diagnoses', 'prescribing', 'lab_activity', 'imaging_activity', 'referrals', 'medical_certificates', 'vaccinations', 'specialty_activity',
                      'purchase_orders', 'supplier_spend', 'goods_received', 'outstanding_deliveries'];
            uksort($r, fn ($a, $b) => (array_search($a, $order, true) === false ? 999 : array_search($a, $order, true)) <=> (array_search($b, $order, true) === false ? 999 : array_search($b, $order, true)));
            self::$reports = $r;
        }
        return self::$reports;
    }

    public static function find(string $key): ?Report
    {
        return self::all()[$key] ?? null;
    }

    public static function categories(): array
    {
        return [
            Report::FINANCIAL   => 'Financial',
            Report::OPERATIONAL => 'Operations',
            Report::CLINICAL    => 'Clinical activity',
            Report::PURCHASING  => 'Purchasing',
        ];
    }
}
