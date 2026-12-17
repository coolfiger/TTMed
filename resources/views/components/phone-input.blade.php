@props(['model', 'country' => null, 'small' => false])
@php
    $prefix = \App\Support\PhoneNumber::prefixLabel($country);
    $pad = $small ? 'px-2 py-1.5' : 'px-3 py-2';
@endphp
<div class="flex mt-1 rounded-md shadow-sm" data-phone-input>
    <span class="inline-flex items-center rounded-l-md border border-r-0 border-slate-300 bg-slate-50 {{ $pad }} text-sm text-slate-600 font-mono whitespace-nowrap" data-phone-prefix
          title="{{ $prefix ? 'Added in front of a local number. For a number from another country, type it in full with its code.' : 'Type the full number with its country code, starting with +' }}">{{ $prefix ?? '+' }}</span>
    <input wire:model="{{ $model }}" type="tel" inputmode="tel" autocomplete="off" maxlength="30"
           placeholder="{{ \App\Support\PhoneNumber::placeholder($country) }}"
           {{ $attributes->merge(['class' => "block w-full min-w-0 rounded-r-md border border-slate-300 $pad text-sm focus:border-blue-500 focus:outline-none"]) }}>
</div>
@error($model)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
