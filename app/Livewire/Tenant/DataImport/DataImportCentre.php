<?php

namespace App\Livewire\Tenant\DataImport;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\ImportTypes;
use App\Models\Tenant\DataImport;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Start an import (pick a type, download its template, upload the file) and see every past import. */
#[Layout('layouts.app-workspace')]
class DataImportCentre extends Component
{
    use WithFileUploads, WithPagination;

    #[Url] public string $type = '';
    public $file = null;
    public string $sourceName = '';
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeAccess();
        $groups = ImportTypes::forUser($this->user());
        if (!$this->type || !collect($groups)->flatMap(fn ($g) => $g)->has($this->type)) {
            $this->type = array_key_first(array_merge(...array_values($groups)) ?: []) ?? '';
        }
        $this->sourceName = DataImport::whereNotNull('source_name')->latest('id')->value('source_name') ?? '';
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    private function authorizeAccess(): void
    {
        abort_unless($this->user()?->hasPermission('data.import'), 403);
    }

    public function updatedType(): void
    {
        $this->reset('file', 'error');
    }

    public function submitFile(ImportEngine $engine)
    {
        $this->authorizeAccess();
        $this->error = '';
        $this->validate(['file' => 'required|file|max:20480|extensions:csv,txt,xlsx', 'type' => 'required|string'], [
            'file.extensions' => 'Upload a .csv or .xlsx file.', 'file.max' => 'The file is larger than 20 MB. Split it into smaller files.',
        ]);
        $path = $this->file->getRealPath();
        try {
            $imp = $engine->start($this->user(), $this->type, $path, $this->file->getClientOriginalName(), $this->sourceName);
        } catch (ImportException $e) {
            $this->error = $e->getMessage();
            return null;
        } finally {
            // The upload holds patient data: never leave it in temporary storage.
            @unlink($path);
            $this->file = null;
        }
        return $this->redirectRoute('tenant.data-import.show', ['id' => $imp->id], navigate: false);
    }

    public function render()
    {
        $groups = ImportTypes::forUser($this->user());
        $current = $this->type && ImportTypes::has($this->type) && ImportTypes::allowed($this->user(), ImportTypes::get($this->type)) ? ImportTypes::get($this->type) : null;
        $imports = DataImport::with('creator:id,name')->latest('id')->paginate(15);
        return view('livewire.tenant.data-import.data-import-centre', compact('groups', 'current', 'imports'));
    }
}
