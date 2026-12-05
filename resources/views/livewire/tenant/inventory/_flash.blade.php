@if($flash)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $flash }}</div>@endif
@if($flashError)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $flashError }}</div>@endif
@if($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>@endif
