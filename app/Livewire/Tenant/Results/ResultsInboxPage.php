<?php

namespace App\Livewire\Tenant\Results;

use App\Labs\LabException;
use App\Results\ResultsInbox;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The doctor's results inbox: lab results and imaging reports waiting for review. */
#[Layout('layouts.app-workspace')]
class ResultsInboxPage extends Component
{
    #[Url] public string $show = 'mine';     // mine, everyone, reviewed
    public ?string $open = null;
    public string $message = '';
    public string $error = '';

    public function mount(): void
    {
        abort_unless(ResultsInbox::canUse(Auth::guard('tenant')->user()), 403);
    }

    public function review(string $kind, int $id, ResultsInbox $inbox): void
    {
        $this->reset('message', 'error');
        try {
            $inbox->quickReview(Auth::guard('tenant')->user(), $kind, $id);
            $this->message = 'Marked as reviewed.';
        } catch (LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function reviewAllNormal(ResultsInbox $inbox): void
    {
        $this->reset('message', 'error');
        $n = $inbox->reviewAllNormal(Auth::guard('tenant')->user());
        $this->message = $n ? "{$n} normal lab " . ($n === 1 ? 'order' : 'orders') . ' marked as reviewed.' : 'There were no all-normal lab results to review.';
    }

    public function render(ResultsInbox $inbox)
    {
        $u = Auth::guard('tenant')->user();
        $items = $inbox->items($u, $this->show === 'everyone', $this->show === 'reviewed');
        return view('livewire.tenant.results.results-inbox', [
            'items' => $items,
            'mine' => $this->show === 'mine' ? $items->count() : $inbox->counts($u)['count'],
            'normalCount' => $this->show === 'mine' ? $items->where('kind', 'lab')->where('abnormal', 0)->where('partial', false)->count() : 0,
        ]);
    }
}
