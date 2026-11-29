{{--
    Renders specialty form fields.
    Vars: $fields (array), $path ('data' or 'data.key.N'), $values (array of current values), $liveKeys (keys that drive show_if)
--}}
@php
    $span = fn ($f) => match ((int) ($f['cols'] ?? 1)) { 2 => 'sm:col-span-2', 3 => 'sm:col-span-3', 4 => 'sm:col-span-4', default => '' };
    $input = 'w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500';
@endphp
<div class="grid grid-cols-1 sm:grid-cols-4 gap-x-4 gap-y-3">
@foreach($fields as $f)
    @continue(!\App\Livewire\Tenant\Specialty\SpecialtyPanel::visible($f, $values))
    @php
        $model = $path . '.' . $f['key'];
        $wire  = isset($liveKeys[$f['key']]) ? 'wire:model.live' : 'wire:model.blur';
        $id    = 'sp-' . str_replace('.', '-', $model);
    @endphp

    @if($f['type'] === 'section')
        <div class="sm:col-span-4 pt-3 first:pt-0 border-t border-slate-100 first:border-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $f['label'] }}</p>
            @if(!empty($f['help']))<p class="text-xs text-slate-400 mt-0.5">{{ $f['help'] }}</p>@endif
        </div>
        @continue
    @endif

    <div class="{{ $span($f) }}" wire:key="{{ $id }}">
        @if($f['type'] !== 'repeater')
            <label for="{{ $id }}" class="block text-xs font-medium text-slate-600 mb-1">
                {{ $f['label'] }}@if(!empty($f['required']))<span class="text-red-500"> *</span>@endif
                @if(!empty($f['unit']))<span class="text-slate-400 font-normal"> ({{ $f['unit'] }})</span>@endif
            </label>
        @endif

        @switch($f['type'])
            @case('textarea')
                <textarea id="{{ $id }}" {{ $wire }}="{{ $model }}" rows="3" class="{{ $input }}"></textarea>
                @break
            @case('number')
                <input id="{{ $id }}" type="number" {{ $wire }}="{{ $model }}" step="{{ $f['step'] ?? 'any' }}"
                       @if(isset($f['min'])) min="{{ $f['min'] }}" @endif @if(isset($f['max'])) max="{{ $f['max'] }}" @endif class="{{ $input }}">
                @break
            @case('date')
                <input id="{{ $id }}" type="date" {{ $wire }}="{{ $model }}" class="{{ $input }}">
                @break
            @case('time')
                <input id="{{ $id }}" type="time" {{ $wire }}="{{ $model }}" class="{{ $input }}">
                @break
            @case('select')
                <select id="{{ $id }}" {{ $wire === 'wire:model.blur' ? 'wire:model' : $wire }}="{{ $model }}" class="{{ $input }}">
                    <option value="">—</option>
                    @foreach($f['options'] as $v => $label)<option value="{{ $v }}">{{ $label }}</option>@endforeach
                </select>
                @break
            @case('radio')
                <div class="flex flex-wrap gap-x-4 gap-y-1 pt-1">
                    @foreach($f['options'] as $v => $label)
                        <label class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                            <input type="radio" {{ $wire === 'wire:model.blur' ? 'wire:model' : $wire }}="{{ $model }}" value="{{ $v }}" class="text-blue-600 focus:ring-blue-500">{{ $label }}
                        </label>
                    @endforeach
                </div>
                @break
            @case('checks')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-4 gap-y-1">
                    @foreach($f['options'] as $v => $label)
                        <label class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                            <input type="checkbox" wire:model="{{ $model }}" value="{{ $v }}" class="rounded text-blue-600 focus:ring-blue-500">{{ $label }}
                        </label>
                    @endforeach
                </div>
                @break
            @case('repeater')
                <div class="rounded-lg border border-slate-200">
                    <div class="flex items-center justify-between px-3 py-2 bg-slate-50 border-b border-slate-200 rounded-t-lg">
                        <p class="text-xs font-semibold text-slate-600">{{ $f['label'] }}</p>
                        <button type="button" wire:click="addRow('{{ $f['key'] }}')" class="text-xs font-medium text-blue-600 hover:text-blue-800">+ Add</button>
                    </div>
                    @forelse($values[$f['key']] ?? [] as $i => $row)
                        <div class="p-3 border-b border-slate-100 last:border-0" wire:key="{{ $id }}-{{ $i }}">
                            <div class="flex items-start gap-3">
                                <span class="text-xs font-semibold text-slate-400 pt-6">{{ $i + 1 }}</span>
                                <div class="flex-1">
                                    @include('livewire.tenant.specialty.partials.fields', ['fields' => $f['fields'], 'path' => $model . '.' . $i, 'values' => is_array($row) ? $row : [], 'liveKeys' => []])
                                </div>
                                <button type="button" wire:click="removeRow('{{ $f['key'] }}', {{ $i }})" class="text-xs text-red-500 hover:text-red-700 pt-6">Remove</button>
                            </div>
                        </div>
                    @empty
                        <p class="px-3 py-3 text-xs text-slate-400">None recorded.</p>
                    @endforelse
                </div>
                @break
            @default
                <input id="{{ $id }}" type="text" {{ $wire }}="{{ $model }}" maxlength="500" class="{{ $input }}">
        @endswitch

        @if(!empty($f['help']) && $f['type'] !== 'repeater')<p class="mt-0.5 text-xs text-slate-400">{{ $f['help'] }}</p>@endif
        @error($model)<p class="mt-0.5 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
@endforeach
</div>
