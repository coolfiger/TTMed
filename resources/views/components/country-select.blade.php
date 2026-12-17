@props(['model', 'value' => null, 'small' => false])
@php
    $list = \App\Support\PhoneNumber::countries();
    $current = trim((string) $value);
@endphp
<select wire:model.live="{{ $model }}" {{ $attributes->merge(['class' => 'mt-1 block w-full rounded-md border border-slate-300 bg-white ' . ($small ? 'px-2 py-1.5' : 'px-3 py-2') . ' text-sm focus:border-blue-500 focus:outline-none']) }}>
    @foreach($list as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
    @if($current !== '' && !in_array($current, $list, true) && $current !== 'Other')<option value="{{ $current }}">{{ $current }}</option>@endif
    <option value="Other">Other country</option>
</select>
