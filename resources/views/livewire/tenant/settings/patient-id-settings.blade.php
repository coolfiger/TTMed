@php
    $in = 'w-16 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-center';
    $card = 'bg-white rounded-xl border border-slate-200 p-5 space-y-4';
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Patient IDs</h1>
            <p class="text-xs mt-0.5 opacity-50">How TTMed numbers new patients, and which ID numbers are accepted</p>
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5">
        <form wire:submit="saveNumbers" class="max-w-4xl mb-5 {{ $card }}" data-patient-numbers>
            <div>
                <p class="font-semibold text-slate-800">Patient number</p>
                <p class="text-xs text-slate-500 mt-0.5">The number TTMed gives each new patient, on their file, labels and receipts. Changing it only affects patients registered or imported from now on. Existing patients keep their numbers.</p>
            </div>
            @if($numberSaved)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $numberSaved }}</div>@endif
            @error('numberPrefix')<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $message }}</div>@enderror
            @error('numberLength')<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $message }}</div>@enderror
            <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
                <label class="text-sm text-slate-600">
                    <span class="block text-xs font-medium mb-1">Prefix (letters and numbers, up to 6)</span>
                    <input wire:model.live.debounce.300ms="numberPrefix" type="text" maxlength="6" class="w-28 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm uppercase" data-number-prefix>
                </label>
                <label class="text-sm text-slate-600">
                    <span class="block text-xs font-medium mb-1">Digits (4 to 10)</span>
                    <input wire:model.live.debounce.300ms="numberLength" type="number" min="4" max="10" class="{{ $in }}" data-number-length>
                </label>
                <p class="text-sm text-slate-700 pb-1.5">Next new patient: <span class="font-mono font-semibold text-slate-900" data-next-number>{{ $nextNumber ?? '—' }}</span></p>
            </div>
            <p class="text-xs text-slate-500">Numbers keep counting from {{ number_format($numbering['last_number']) }}, the last one given out, and any number already taken is skipped, so two patients never share one.</p>
            <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save patient number</button>
        </form>

        <form wire:submit="save" class="max-w-4xl space-y-5">
            @if($saved)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $saved }}</div>@endif
            @if($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>@endif

            <div class="{{ $card }}">
                <p class="font-semibold text-slate-800">Is an ID required?</p>
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model.live="required" class="mt-0.5 rounded">
                    <span>Every patient must have an ID number<span class="block text-xs text-slate-500">Each number can belong to one patient only, whatever this setting.</span></span>
                </label>
                @if($required)
                    <label class="flex flex-wrap items-center gap-2 text-sm text-slate-700">
                        Except patients under <input wire:model="optionalUnder" type="number" min="0" max="25" class="{{ $in }}"> years old
                        <span class="w-full text-xs text-slate-500">Children usually have no ID card. Worked out from the date of birth; with no date of birth an ID is required. Enter 0 to require an ID for everyone.</span>
                    </label>
                @endif
            </div>

            <div class="{{ $card }}">
                <div>
                    <p class="font-semibold text-slate-800">Length and characters</p>
                    <p class="text-xs text-slate-500 mt-0.5">Spaces and symbols are never allowed. Ticking "Foreign resident" on a patient uses the last row instead of the Trinidad and Tobago rules.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach($kinds as $k => $label)
                        <div class="py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                            <p class="w-full lg:w-44 text-sm font-medium text-slate-800">{{ $label }}</p>
                            <label class="text-sm text-slate-600 flex items-center gap-1.5">Shortest <input wire:model="rules.{{ $k }}.min" type="number" min="1" max="30" class="{{ $in }}"></label>
                            <label class="text-sm text-slate-600 flex items-center gap-1.5">Longest <input wire:model="rules.{{ $k }}.max" type="number" min="1" max="30" class="{{ $in }}"></label>
                            <select wire:model="rules.{{ $k }}.chars" aria-label="{{ $label }} characters" class="w-56 text-sm border border-slate-300 rounded-lg pl-2 pr-8 py-1.5">
                                @foreach ($charOptions as $cv => $cl)<option value="{{ $cv }}">{{ $cl }}</option>@endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-slate-500">Defaults: National ID 11 digits. Passport 6 to 9 letters or numbers (current passports are two letters and six digits, e.g. TA123456). Driver's permit 6 digits, sometimes with a letter at the end (733149F); the letter is ignored when checking for duplicates, so 733149 and 733149F are the same permit. Foreign 4 to 20 letters or numbers.</p>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
                <button type="button" wire:click="resetDefaults" class="text-sm text-slate-500 hover:text-slate-700">Restore defaults</button>
            </div>
        </form>
    </div>
</div>
