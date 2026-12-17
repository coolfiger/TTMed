<?php

namespace App\DataImport;

use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataMigration;
use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * Guided migration of a whole centre from its previous system. A migration is a checklist of
 * import steps in dependency order (insurers and patients before their history, suppliers and
 * items before stock). Each step can take several files. The reconciliation adds up, per step,
 * how many rows came in and what happened to each, so nothing is lost without a reason.
 */
class MigrationService
{
    /** Patients first, then the files that refer to them. */
    public const DEPENDS_ON = [
        'patients' => ['insurance_providers'],
        'allergies' => ['patients'], 'conditions' => ['patients'], 'medications' => ['patients'], 'surgeries' => ['patients'],
        'family_history' => ['patients'], 'vitals' => ['patients'], 'visits' => ['patients'], 'immunisations' => ['patients'],
        'lab_results' => ['patients'], 'inventory_items' => ['suppliers'], 'opening_stock' => ['inventory_items'],
    ];

    public function __construct(private AuditService $audit) {}

    public function create(User $user, string $name, string $sourceName, array $types, ?string $notes = null): DataMigration
    {
        $this->require($user);
        $sourceName = Values::text($sourceName, 120) ?? throw new ImportException("Enter the previous system's name.");
        $name = Values::text($name, 150) ?? "Move from {$sourceName}";
        // Keep the recommended order whatever order the boxes were ticked in.
        $order = array_keys(ImportTypes::all());
        $types = array_values(array_filter($order, fn ($k) => in_array($k, $types, true)));
        if (!$types) throw new ImportException('Choose at least one kind of data to bring across.');

        $m = DataMigration::create([
            'name' => $name, 'source_name' => $sourceName, 'status' => 'in_progress', 'created_by' => $user->id,
            'steps' => array_map(fn ($t) => ['type' => $t, 'skipped' => false], $types), 'notes' => Values::longText($notes, 2000),
        ]);
        $this->audit->logTenant('data_migration.created', 'data_migration', $m->id, null, ['source' => $sourceName, 'steps' => $types]);
        return $m;
    }

    public function setSkipped(DataMigration $m, User $user, string $type, bool $skipped): void
    {
        $this->require($user);
        $this->open($m);
        $steps = $m->steps;
        foreach ($steps as &$s) {
            if ($s['type'] !== $type) continue;
            if ($skipped && $m->imports()->where('type', $type)->whereIn('status', ['mapping', 'checking', 'review', 'importing'])->exists()) {
                throw new ImportException('Finish or cancel the open import for this step first.');
            }
            $s['skipped'] = $skipped;
        }
        unset($s);
        $m->update(['steps' => $steps]);
        $this->audit->logTenant('data_migration.step_' . ($skipped ? 'skipped' : 'restored'), 'data_migration', $m->id, null, ['type' => $type]);
    }

    public function addStep(DataMigration $m, User $user, string $type): void
    {
        $this->require($user);
        $this->open($m);
        if (!ImportTypes::has($type) || in_array($type, $m->stepTypes(), true)) return;
        $order = array_keys(ImportTypes::all());
        $types = array_merge($m->stepTypes(), [$type]);
        usort($types, fn ($a, $b) => array_search($a, $order) <=> array_search($b, $order));
        $old = collect($m->steps)->keyBy('type');
        $m->update(['steps' => array_map(fn ($t) => ['type' => $t, 'skipped' => (bool) ($old[$t]['skipped'] ?? false)], $types)]);
    }

    /**
     * Per step: status and the totals across its imports (cancelled imports are left out).
     *
     * @return array<string, array>
     */
    public function reconciliation(DataMigration $m): array
    {
        $imports = $m->imports()->with('creator:id,name')->orderBy('id')->get()->groupBy('type');
        $out = [];
        foreach ($m->steps ?? [] as $step) {
            $type = $step['type'];
            $list = $imports[$type] ?? collect();
            $live = $list->where('status', '!=', 'cancelled');
            $sum = fn (string $k) => $live->sum(fn (DataImport $i) => $i->count($k));
            $open = $live->filter->isOpen();
            $row = [
                'type' => $type, 'label' => ImportTypes::has($type) ? ImportTypes::get($type)->label() : $type,
                'skipped' => !empty($step['skipped']), 'imports' => $list,
                'files' => $live->count(), 'rows' => $live->sum('total_rows'),
                'imported' => $sum('imported'), 'linked' => $sum('linked'), 'duplicate' => $sum('duplicate'),
                'skipped_rows' => $sum('skipped'), 'errors' => $sum('error'), 'failed' => $sum('failed'),
                'open' => $open->count(), 'open_import' => $open->first(),
            ];
            // Rows in open imports are not settled yet; everything else must be accounted for.
            $settled = $live->reject->isOpen();
            $row['unaccounted'] = $settled->sum(fn (DataImport $i) => max(0, $i->total_rows - $i->count('imported') - $i->count('linked')
                - $i->count('duplicate') - $i->count('skipped') - $i->count('error') - $i->count('failed') - $i->count('ready') - $i->count('decide')));
            $row['not_imported'] = $settled->where('status', 'completed')->sum(fn (DataImport $i) => $i->count('ready') + $i->count('decide'));
            $row['status'] = match (true) {
                $row['skipped'] => 'skipped',
                $row['open'] > 0 => 'in_progress',
                $live->where('status', 'completed')->isNotEmpty() => ($row['errors'] + $row['failed'] > 0 ? 'done_with_problems' : 'done'),
                default => 'not_started',
            };
            $row['waiting_for'] = collect(self::DEPENDS_ON[$type] ?? [])
                ->filter(fn ($d) => in_array($d, $m->stepTypes(), true))
                ->reject(fn ($d) => in_array($out[$d]['status'] ?? null, ['done', 'done_with_problems', 'skipped'], true))
                ->map(fn ($d) => ImportTypes::get($d)->label())->values()->all();
            $out[$type] = $row;
        }
        return $out;
    }

    /** Totals across the whole migration, plus how many patients are now tied to their old-system IDs. */
    public function totals(DataMigration $m, array $recon): array
    {
        $t = ['steps' => count($recon), 'finished' => 0, 'rows' => 0, 'imported' => 0, 'linked' => 0, 'duplicate' => 0, 'skipped_rows' => 0, 'errors' => 0, 'failed' => 0];
        foreach ($recon as $r) {
            if (in_array($r['status'], ['done', 'done_with_problems', 'skipped'], true)) $t['finished']++;
            foreach (['rows', 'imported', 'linked', 'duplicate', 'skipped_rows', 'errors', 'failed'] as $k) $t[$k] += $r[$k];
        }
        $source = ExternalRecordSource::on('tenant')->where('kind', 'import')->whereRaw('LOWER(name) = ?', [mb_strtolower($m->source_name)])->first();
        $t['patients_linked'] = $source ? ExternalPatientLink::on('tenant')->where('source_id', $source->id)->count() : 0;
        return $t;
    }

    public function complete(DataMigration $m, User $user): void
    {
        $this->require($user);
        $this->open($m);
        $recon = $this->reconciliation($m);
        $openSteps = collect($recon)->filter(fn ($r) => $r['open'] > 0)->pluck('label');
        if ($openSteps->isNotEmpty()) throw new ImportException('Finish or cancel the open imports first: ' . $openSteps->implode(', ') . '.');
        $pending = collect($recon)->where('status', 'not_started')->pluck('label');
        if ($pending->isNotEmpty()) throw new ImportException('Import or mark as not needed: ' . $pending->implode(', ') . '.');
        $m->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $user->id]);
        $this->audit->logTenant('data_migration.completed', 'data_migration', $m->id, null, $this->totals($m, $recon));
    }

    public function abandon(DataMigration $m, User $user): void
    {
        $this->require($user);
        $this->open($m);
        DB::connection('tenant')->transaction(function () use ($m, $user) {
            foreach ($m->imports()->whereIn('status', ['mapping', 'checking', 'review'])->get() as $imp) app(ImportEngine::class)->cancel($imp, $user);
            $m->update(['status' => 'abandoned', 'completed_at' => now(), 'completed_by' => $user->id]);
        });
        $this->audit->logTenant('data_migration.abandoned', 'data_migration', $m->id, null, null);
    }

    public function reopen(DataMigration $m, User $user): void
    {
        $this->require($user);
        if ($m->status !== 'completed') return;
        $m->update(['status' => 'in_progress', 'completed_at' => null, 'completed_by' => null]);
        $this->audit->logTenant('data_migration.reopened', 'data_migration', $m->id, null, null);
    }

    /** Reconciliation as CSV, one line per step plus a total. */
    public function reportCsv(DataMigration $m, User $user): string
    {
        $this->require($user);
        $recon = $this->reconciliation($m);
        $t = $this->totals($m, $recon);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ["Migration: {$m->name}", "From: {$m->source_name}", 'Status: ' . (DataMigration::STATUSES[$m->status] ?? $m->status), 'Report date: ' . now()->format('Y-m-d H:i')], ',', '"', '');
        fputcsv($fh, [], ',', '"', '');
        $head = ['Data', 'Step status', 'Files', 'Rows in files', 'Imported', 'Linked to existing', 'Already in TTMed', 'Skipped', 'Errors', 'Failed', 'Checked but not imported', 'Still open'];
        fputcsv($fh, $head, ',', '"', '');
        $label = ['skipped' => 'Not needed', 'in_progress' => 'In progress', 'done' => 'Done', 'done_with_problems' => 'Done, with rows to fix', 'not_started' => 'Not started'];
        foreach ($recon as $r) {
            fputcsv($fh, [$r['label'], $label[$r['status']], $r['files'], $r['rows'], $r['imported'], $r['linked'], $r['duplicate'], $r['skipped_rows'],
                $r['errors'], $r['failed'], $r['not_imported'], $r['open'] ? 'yes' : ''], ',', '"', '');
        }
        fputcsv($fh, ['Total', "{$t['finished']} of {$t['steps']} steps finished", '', $t['rows'], $t['imported'], $t['linked'], $t['duplicate'], $t['skipped_rows'], $t['errors'], $t['failed'], '', ''], ',', '"', '');
        fputcsv($fh, [], ',', '"', '');
        fputcsv($fh, ["Patients linked to their {$m->source_name} ID", $t['patients_linked']], ',', '"', '');
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        $this->audit->logTenant('data_migration.report_downloaded', 'data_migration', $m->id, null, null);
        return $csv;
    }

    private function open(DataMigration $m): void
    {
        if (!$m->isOpen()) throw new ImportException('This migration is closed.');
    }

    private function require(User $user): void
    {
        if (!$user->hasPermission('data.import')) throw new ImportException('You do not have permission to import data.');
    }
}
