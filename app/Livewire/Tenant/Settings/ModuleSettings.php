<?php

namespace App\Livewire\Tenant\Settings;

use App\Integrations\Modules;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Settings → Integrations → Modules: one switch per integration for this centre. */
class ModuleSettings extends Component
{
    public string $message = '';
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeManage();
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
    }

    public function toggle(string $key, AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        abort_unless(isset(Modules::ALL[$key]), 404);

        $on = !Modules::enabled($key);
        if ($on && ($why = Modules::blocker($key))) {
            $this->error = Modules::ALL[$key]['label'] . ': ' . $why;
            return;
        }
        $row = Modules::set($key, $on);
        $audit->logTenant('integration.module_' . ($on ? 'enabled' : 'disabled'), 'integration_config', $row->id, null, ['module' => $key]);
        $this->message = Modules::ALL[$key]['label'] . ($on ? ' switched on.' : ' switched off.');
        // Let the parent page refresh the Lab/RIS/PACS forms so a later save there can't undo this.
        $this->dispatch('module-toggled', key: $key);
    }

    public function render()
    {
        $groups = [];
        foreach (Modules::ALL as $key => $m) $groups[$m['group']][$key] = $m;
        return view('livewire.tenant.settings.module-settings', [
            'groups'   => $groups,
            'states'   => Modules::states(),
            'blockers' => array_map(fn ($k) => Modules::blocker($k), array_combine(array_keys(Modules::ALL), array_keys(Modules::ALL))),
        ]);
    }
}
