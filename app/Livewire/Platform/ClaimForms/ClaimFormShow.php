<?php

namespace App\Livewire\Platform\ClaimForms;

use App\ClaimForms\ClaimFormException;
use App\ClaimForms\ClaimFormLibrary;
use App\Models\Platform\ClaimForm;
use App\Models\Platform\ClaimFormRevision;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One insurer's claim form: its details and the full history of its versions. */
#[Layout('layouts.platform')]
class ClaimFormShow extends Component
{
    #[Locked] public int $formId;
    public array $details = [];
    public bool $editing = false;
    public ?int $editRev = null;
    public array $revDetails = ['label' => '', 'date' => '', 'note' => ''];
    public string $message = '';
    public string $error = '';

    public function mount(int $id): void
    {
        $form = ClaimForm::findOrFail($id);
        $this->formId = $form->id;
        $this->details = $form->only('insurer', 'title', 'kind', 'source_url', 'notes');
    }

    private function form(): ClaimForm
    {
        return ClaimForm::findOrFail($this->formId);
    }

    private function rev(int $id): ClaimFormRevision
    {
        return ClaimFormRevision::where('claim_form_id', $this->formId)->findOrFail($id);
    }

    private function run(callable $fn, string $ok): void
    {
        $this->reset('message', 'error');
        try {
            $fn();
            $this->message = $ok;
        } catch (ClaimFormException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveDetails(ClaimFormLibrary $lib): void
    {
        $this->run(function () use ($lib) {
            $lib->updateForm($this->form(), $this->details);
            $this->editing = false;
        }, 'Saved.');
    }

    public function toggleActive(): void
    {
        $f = $this->form();
        $f->update(['is_active' => !$f->is_active]);
        app(\App\Services\AuditService::class)->logPlatform('claim_form.' . ($f->is_active ? 'activated' : 'deactivated'), 'ClaimForm', $f->id);
        $this->message = $f->is_active ? 'Centres can use this form again.' : 'Hidden from centres.';
    }

    public function markChecked(ClaimFormLibrary $lib): void
    {
        $this->run(fn () => $lib->markChecked($this->form(), Auth::guard('platform')->id()), 'Noted: checked today, no newer version.');
    }

    public function publish(int $id, ClaimFormLibrary $lib): void
    {
        $this->run(fn () => $lib->publish($this->rev($id), Auth::guard('platform')->id()), 'That version is now live. Centres print it from now on.');
    }

    public function withdraw(int $id, ClaimFormLibrary $lib): void
    {
        $this->run(fn () => $lib->withdraw($this->rev($id)), 'Withdrawn. Centres can no longer print this form until a version is made live.');
    }

    public function copy(int $id, ClaimFormLibrary $lib)
    {
        $copy = $lib->copyAsDraft($this->rev($id), Auth::guard('platform')->id());
        return $this->redirectRoute('platform.claim-forms.map', $copy->id);
    }

    public function deleteDraft(int $id, ClaimFormLibrary $lib): void
    {
        $this->run(fn () => $lib->deleteDraft($this->rev($id)), 'Draft deleted.');
    }

    public function editDetails(int $id): void
    {
        $r = $this->rev($id);
        $this->editRev = $r->id;
        $this->revDetails = ['label' => $r->revision_label, 'date' => $r->revision_date?->toDateString() ?? '', 'note' => (string) $r->change_note];
    }

    public function saveRevDetails(ClaimFormLibrary $lib): void
    {
        $this->run(function () use ($lib) {
            $lib->updateDetails($this->rev((int) $this->editRev), $this->revDetails['label'], $this->revDetails['date'] ?: null, $this->revDetails['note'] ?: null);
            $this->editRev = null;
        }, 'Saved.');
    }

    public function render()
    {
        $form = ClaimForm::with(['revisions.uploader:id,name', 'revisions.publisher:id,name'])->findOrFail($this->formId);
        return view('livewire.platform.claim-forms.claim-form-show', [
            'form' => $form,
            'checkDays' => (int) app(\App\Platform\PlatformSettings::class)->get('claim_forms.check_days', 180),
        ]);
    }
}
