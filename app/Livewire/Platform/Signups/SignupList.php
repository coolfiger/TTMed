<?php

namespace App\Livewire\Platform\Signups;

use App\Models\Platform\SignupRequest;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Platform → Sign-ups: free trials and demo requests from the website. */
#[Layout('layouts.platform')]
class SignupList extends Component
{
    use WithPagination;

    #[Url] public string $show = 'open';
    #[Url] public string $type = '';
    #[Url] public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $q = SignupRequest::query()->latest('id');
        match ($this->show) {
            'open' => $q->whereIn('status', ['new', 'contacted']),
            'all' => $q->where('status', '!=', 'spam'),
            default => array_key_exists($this->show, SignupRequest::STATUSES) ? $q->where('status', $this->show) : null,
        };
        if (isset(SignupRequest::TYPES[$this->type])) $q->where('type', $this->type);
        if (($t = trim($this->search)) !== '') {
            $q->where(fn ($w) => $w->where('centre_name', 'like', "%{$t}%")->orWhere('contact_name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%"));
        }
        $counts = SignupRequest::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        return view('livewire.platform.signups.signup-list', ['rows' => $q->paginate(25), 'counts' => $counts]);
    }
}
