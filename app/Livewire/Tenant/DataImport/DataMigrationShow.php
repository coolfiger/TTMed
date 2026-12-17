<?php

namespace App\Livewire\Tenant\DataImport;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\ImportTypes;
use App\DataImport\MigrationService;
use App\Models\Tenant\DataMigration;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The checklist for moving a whole centre: one step per kind of data, each with its files and a running reconciliation. */
#[Layout('layouts.app-workspace')]
class DataMigrationShow extends Component
{
    use WithFileUploads;

    #[Locked] public int $migrationId;
    public ?string $uploadType = null;
    public $file = null;
    public string $addType = '';
    public string $message = '';
    public string $error = '';

    public function mount(int $id): void
    {
        $this->authorizeAccess();
        $this->migrationId = DataMigration::findOrFail($id)->id;
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    private function authorizeAccess(): void
    {
        abort_unless($this->user()?->hasPermission('data.import'), 403);
    }

    private function migration(): DataMigration
    {
        return DataMigration::findOrFail($this->migrationId);
    }

    private function run(callable $fn): void
    {
        $this->authorizeAccess();
        $this->reset('message', 'error');
        try {
            $fn(app(MigrationService::class), $this->migration());
        } catch (ImportException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function openUpload(string $type): void
    {
        $this->authorizeAccess();
        abort_unless(in_array($type, $this->migration()->stepTypes(), true), 404);
        abort_unless(ImportTypes::allowed($this->user(), ImportTypes::get($type)), 403);
        $this->uploadType = $this->uploadType === $type ? null : $type;
        $this->reset('file', 'error');
    }

    public function submitFile(ImportEngine $engine)
    {
        $this->authorizeAccess();
        $this->error = '';
        $this->validate(['file' => 'required|file|max:20480|extensions:csv,txt,xlsx'], [
            'file.extensions' => 'Upload a .csv or .xlsx file.', 'file.max' => 'The file is larger than 20 MB. Split it into smaller files.',
        ]);
        $m = $this->migration();
        $path = $this->file->getRealPath();
        try {
            $imp = $engine->start($this->user(), (string) $this->uploadType, $path, $this->file->getClientOriginalName(), $m->source_name, $m);
        } catch (ImportException $e) {
            $this->error = $e->getMessage();
            return null;
        } finally {
            @unlink($path);
            $this->file = null;
        }
        return $this->redirectRoute('tenant.data-import.show', ['id' => $imp->id], navigate: false);
    }

    public function skip(string $type): void
    {
        $this->run(fn (MigrationService $s, DataMigration $m) => $s->setSkipped($m, $this->user(), $type, true));
    }

    public function unskip(string $type): void
    {
        $this->run(fn (MigrationService $s, DataMigration $m) => $s->setSkipped($m, $this->user(), $type, false));
    }

    public function addStep(): void
    {
        $this->run(function (MigrationService $s, DataMigration $m) {
            if ($this->addType && ImportTypes::has($this->addType) && ImportTypes::allowed($this->user(), ImportTypes::get($this->addType))) $s->addStep($m, $this->user(), $this->addType);
            $this->addType = '';
        });
    }

    public function complete(): void
    {
        $this->run(function (MigrationService $s, DataMigration $m) {
            $s->complete($m, $this->user());
            $this->message = 'Migration marked complete. The reconciliation stays here for your records.';
        });
    }

    public function reopen(): void
    {
        $this->run(fn (MigrationService $s, DataMigration $m) => $s->reopen($m, $this->user()));
    }

    public function abandon(): void
    {
        $this->run(function (MigrationService $s, DataMigration $m) {
            $s->abandon($m, $this->user());
            $this->message = 'Migration abandoned. Open imports were cancelled; anything already imported stays in TTMed.';
        });
    }

    public function render(MigrationService $service)
    {
        $m = $this->migration();
        $recon = $service->reconciliation($m);
        $totals = $service->totals($m, $recon);
        $user = $this->user();
        $allowed = collect(ImportTypes::all())->filter(fn ($t) => ImportTypes::allowed($user, $t))->keys()->all();
        $addable = collect(ImportTypes::all())->filter(fn ($t) => ImportTypes::allowed($user, $t))->reject(fn ($t, $k) => in_array($k, $m->stepTypes(), true))->map->label()->all();
        return view('livewire.tenant.data-import.data-migration-show', compact('m', 'recon', 'totals', 'allowed', 'addable'));
    }
}
