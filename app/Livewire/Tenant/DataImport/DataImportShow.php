<?php

namespace App\Livewire\Tenant\DataImport;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\ImportTypes;
use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** One import: match columns, watch the check, decide what is unclear, import, and see each row's outcome. */
#[Layout('layouts.app-workspace')]
class DataImportShow extends Component
{
    use WithPagination;

    #[Locked] public int $importId;
    #[Url] public string $filter = '';
    #[Url] public string $search = '';

    public array $mapping = [];
    public array $options = [];
    public string $message = '';
    public string $error = '';

    public function mount(int $id): void
    {
        $this->authorizeAccess();
        $imp = DataImport::findOrFail($id);
        abort_unless(ImportTypes::has($imp->type) && ImportTypes::allowed($this->user(), ImportTypes::get($imp->type)), 403);
        $this->importId = $imp->id;
        $this->mapping = array_merge(array_fill_keys(array_keys(ImportTypes::get($imp->type)->columns()), ''), $imp->mapping ?? []);
        $this->options = ($imp->options ?? []) + ['source_name' => $imp->source_name ?? ''];
        if ($this->filter === '') $this->filter = $this->defaultFilter($imp);
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    private function authorizeAccess(): void
    {
        abort_unless($this->user()?->hasPermission('data.import'), 403);
    }

    private function imp(): DataImport
    {
        return DataImport::findOrFail($this->importId);
    }

    private function defaultFilter(DataImport $imp): string
    {
        if ($imp->status === 'review') return $imp->count('undecided') ? 'decide' : ($imp->count('error') ? 'error' : 'ready');
        if ($imp->status === 'completed') return $imp->count('failed') ? 'failed' : 'imported';
        return 'all';
    }

    public function updating($name): void
    {
        if (in_array($name, ['filter', 'search'], true)) $this->resetPage();
    }

    private function run(callable $fn): void
    {
        $this->authorizeAccess();
        $this->reset('message', 'error');
        try {
            $fn(app(ImportEngine::class), $this->imp());
        } catch (ImportException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function check(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            $e->configure($imp, $this->user(), $this->mapping, $this->options);
            $this->filter = 'all';
        });
    }

    /** Called by the browser while checking or importing: processes the next chunk. */
    public function step(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            $before = $imp->status;
            $imp = $e->step($imp, $this->user());
            if ($imp->status !== $before) $this->filter = $this->defaultFilter($imp);
        });
    }

    public function startImport(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            $e->beginImport($imp, $this->user());
            $this->filter = 'all';
        });
    }

    public function recheck(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            $e->configure($imp, $this->user(), $imp->mapping ?? [], ($imp->options ?? []) + ['source_name' => $imp->source_name]);
            $this->filter = 'all';
        });
    }

    public function backToMapping(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            if ($imp->status !== 'review') return;
            $imp->update(['status' => 'mapping']);
        });
    }

    public function decide(int $rowId, string $decision, ?int $targetId = null): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) use ($rowId, $decision, $targetId) {
            $e->decide($imp, $this->user(), [$rowId], $decision, $targetId);
        });
    }

    public function undecide(int $rowId): void
    {
        $this->run(fn (ImportEngine $e, DataImport $imp) => $e->undecide($imp, $this->user(), $rowId));
    }

    public function decidePatient(int $patientId, string $decision): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) use ($patientId, $decision) {
            $n = $e->decideAll($imp, $this->user(), $decision, $patientId);
            $this->message = "{$n} rows for this patient set to " . ($decision === 'skip' ? 'skip.' : 'add.');
        });
    }

    public function decideAll(string $decision, bool $weakOnly = false): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) use ($decision, $weakOnly) {
            $n = $e->decideAll($imp, $this->user(), $decision, null, $weakOnly);
            $this->message = $n ? "{$n} rows updated." : 'No undecided rows matched.';
        });
    }

    public function cancel(): void
    {
        $this->run(function (ImportEngine $e, DataImport $imp) {
            $e->cancel($imp, $this->user());
            $this->message = $imp->fresh()->status === 'cancelled' ? 'Import cancelled. Nothing was written to TTMed.' : 'Import stopped. Rows already imported stay; the rest were not touched.';
        });
    }

    public function render()
    {
        $imp = $this->imp();
        $type = ImportTypes::get($imp->type);
        $rows = collect();
        if (!in_array($imp->status, ['mapping'], true)) {
            $q = DataImportRow::where('import_id', $imp->id)->with('patient:id,patient_number,first_name,last_name')->orderBy('line');
            if ($this->filter === 'undecided') $q->where('status', 'decide')->whereNull('decision');
            elseif ($this->filter && $this->filter !== 'all') $q->where('status', $this->filter);
            if (trim($this->search) !== '') {
                $term = '%' . mb_strtolower(trim($this->search)) . '%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(CAST(raw AS CHAR)) LIKE ?', [$term])->orWhereRaw('LOWER(message) LIKE ?', [$term]));
            }
            $rows = $q->paginate(50);
        }
        $sample = $imp->status === 'mapping' ? (DataImportRow::where('import_id', $imp->id)->orderBy('id')->limit(3)->pluck('raw')->all()) : [];
        $settings = $type->settings();
        return view('livewire.tenant.data-import.data-import-show', compact('imp', 'type', 'rows', 'sample', 'settings'));
    }
}
