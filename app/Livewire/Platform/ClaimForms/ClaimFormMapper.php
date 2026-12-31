<?php

namespace App\Livewire\Platform\ClaimForms;

use App\ClaimForms\ClaimFields;
use App\ClaimForms\ClaimFormException;
use App\ClaimForms\ClaimFormLibrary;
use App\Models\Platform\ClaimFormRevision;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Place the boxes on one version of a claim form: what goes where, and how it's written. */
#[Layout('layouts.platform')]
class ClaimFormMapper extends Component
{
    #[Locked] public int $revisionId;

    public function mount(int $id): void
    {
        $this->revisionId = ClaimFormRevision::findOrFail($id)->id;
    }

    /** Called by the editor with the whole layout. Returns the layout as saved. */
    public function save(array $fields, ClaimFormLibrary $lib): array
    {
        try {
            $rev = $lib->saveLayout(ClaimFormRevision::findOrFail($this->revisionId), $fields);
        } catch (ClaimFormException $e) {
            return ['error' => $e->getMessage()];
        }
        return ['fields' => $rev->fields, 'saved_at' => now()->format('H:i:s')];
    }

    public function render()
    {
        $rev = ClaimFormRevision::with('form')->findOrFail($this->revisionId);
        $keys = [];
        foreach (ClaimFields::KEYS as $k => [$label, $group, $sample, $kind]) $keys[$k] = compact('label', 'group', 'sample', 'kind');
        $lists = [];
        foreach (ClaimFields::LIST_KEYS as $k => [$label, $sample, $kind]) $lists[$k] = compact('label', 'sample', 'kind');
        return view('livewire.platform.claim-forms.claim-form-mapper', [
            'rev' => $rev,
            'catalogue' => ['keys' => $keys, 'lists' => $lists, 'types' => ClaimFields::TYPES, 'dates' => ClaimFields::DATE_FORMATS],
        ]);
    }
}
