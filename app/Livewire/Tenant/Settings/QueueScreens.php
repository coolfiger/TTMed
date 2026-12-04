<?php

namespace App\Livewire\Tenant\Settings;

use App\Models\Tenant\Branch;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Settings → Queue Screens: the waiting-room display link for each branch of this centre. */
#[Layout('layouts.app-workspace')]
class QueueScreens extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.view'), 403);
    }

    public function render()
    {
        $branches = Branch::on('tenant')->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'is_main', 'is_active', 'screen_code']);

        return view('livewire.tenant.settings.queue-screens', [
            'branches'  => $branches,
            'canEdit'   => Auth::guard('tenant')->user()?->hasPermission('branches.manage'),
        ]);
    }
}
