{{--
    Side drawer with the "Order labs" panel. Opens on the browser event "open-order-labs".
    Needs $patientId and optionally $encounterId.
--}}
@if($patientId && \App\Labs\LabWorkflow::canOrder(auth()->guard('tenant')->user()))
<div x-data="{ open: false }" x-on:open-order-labs.window="open = true" x-on:keydown.escape.window="open = false" x-cloak data-order-labs-drawer>
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-50 bg-slate-900/40" @click="open = false"></div>
    <aside x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           class="fixed inset-y-0 right-0 z-50 w-full max-w-lg overflow-y-auto bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
            <p class="text-sm font-bold text-slate-900">Order labs</p>
            <button type="button" @click="open = false" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button>
        </div>
        <div class="p-5">
            <livewire:tenant.labs.order-labs :patient-id="$patientId" :encounter-id="$encounterId ?? null" :key="'order-labs-'.$patientId.'-'.($encounterId ?? 0)" />
        </div>
    </aside>
</div>
@endif
