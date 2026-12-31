<?php

namespace App\Livewire\Platform\ClaimForms;

use App\ClaimForms\ClaimFormException;
use App\ClaimForms\ClaimFormLibrary;
use App\Models\Platform\ClaimForm;
use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** TTMed's insurance claim form library: every insurer's form, its live version and when it was last checked. */
#[Layout('layouts.platform')]
class ClaimFormList extends Component
{
    public string $search = '';
    public bool $adding = false;
    public array $new = ['insurer' => '', 'title' => 'Health Insurance Claim Form', 'kind' => 'health', 'source_url' => ''];
    public int $checkDays = 180;
    public string $error = '';

    public function mount(PlatformSettings $s): void
    {
        $this->checkDays = (int) $s->get('claim_forms.check_days', 180);
    }

    public function add(ClaimFormLibrary $lib)
    {
        $this->error = '';
        try {
            $form = $lib->createForm($this->new, Auth::guard('platform')->id());
        } catch (ClaimFormException $e) {
            $this->error = $e->getMessage();
            return null;
        }
        return $this->redirectRoute('platform.claim-forms.show', $form->id);
    }

    public function saveCheckDays(PlatformSettings $s): void
    {
        $this->validate(['checkDays' => 'required|integer|min:14|max:730'], [], ['checkDays' => 'reminder']);
        $s->set('claim_forms.check_days', (string) $this->checkDays);
        session()->flash('status', 'Saved.');
    }

    public function render()
    {
        $q = ClaimForm::query()->with(['current'])->withCount(['revisions as drafts_count' => fn ($r) => $r->where('status', 'draft')]);
        if (trim($this->search) !== '') {
            $s = '%' . trim($this->search) . '%';
            $q->where(fn ($w) => $w->where('insurer', 'like', $s)->orWhere('title', 'like', $s));
        }
        return view('livewire.platform.claim-forms.claim-form-list', ['forms' => $q->orderBy('insurer')->orderBy('title')->get()]);
    }
}
