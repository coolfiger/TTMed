<?php

namespace App\Livewire\Tenant\Settings;

use App\Models\Tenant\Specialty;
use Livewire\Attributes\Rule;
use Livewire\Component;

class SpecialtySettings extends Component
{
    #[Rule('required|string|max:120')]
    public string $newName = '';

    public ?int $editingId = null;

    #[Rule('required|string|max:120')]
    public string $editingName = '';

    public function addSpecialty(): void
    {
        $this->validateOnly('newName');

        $name = trim($this->newName);

        if (Specialty::where('name', $name)->exists()) {
            $this->addError('newName', 'That specialty already exists.');
            return;
        }

        Specialty::create(['name' => $name, 'is_active' => true]);
        $this->newName = '';
        session()->flash('success', "'{$name}' added.");
    }

    public function startEdit(int $id): void
    {
        $s = Specialty::findOrFail($id);
        $this->editingId   = $id;
        $this->editingName = $s->name;
    }

    public function saveEdit(): void
    {
        $this->validateOnly('editingName');

        $s    = Specialty::findOrFail($this->editingId);
        $name = trim($this->editingName);

        if (Specialty::where('name', $name)->where('id', '!=', $this->editingId)->exists()) {
            $this->addError('editingName', 'That name is already taken.');
            return;
        }

        $s->update(['name' => $name]);
        $this->cancelEdit();
        session()->flash('success', 'Specialty updated.');
    }

    public function cancelEdit(): void
    {
        $this->editingId   = null;
        $this->editingName = '';
    }

    public function toggleActive(int $id): void
    {
        $s = Specialty::findOrFail($id);
        $s->update(['is_active' => !$s->is_active]);
    }

    public function delete(int $id): void
    {
        Specialty::findOrFail($id)->delete();
        session()->flash('success', 'Specialty removed.');
    }

    public function render()
    {
        return view('livewire.tenant.settings.specialty-settings', [
            'specialties' => Specialty::orderBy('name')->get(),
        ])->layout('layouts.app-workspace', ['title' => 'Specialties']);
    }
}
