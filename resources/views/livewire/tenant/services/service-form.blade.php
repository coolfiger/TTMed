<div class="max-w-2xl">
    <form wire:submit="save" class="space-y-5 bg-white rounded-lg border border-slate-200 p-6">
        <div class="grid grid-cols-2 gap-5">
            <div class="col-span-2">
                <label class="block text-sm font-medium text-slate-700">Service Name</label>
                <input wire:model="name" type="text"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('name') border-red-500 @enderror">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Code</label>
                <input wire:model="code" type="text" class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm font-mono uppercase focus:border-blue-500 focus:outline-none @error('code') border-red-500 @enderror">
                @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Category</label>
                <select wire:model="categoryId"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    <option value="">No category</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Type</label>
                <select wire:model="kind" class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none" data-kind>
                    @foreach(\App\Models\Tenant\Service::KINDS as $k => $label)
                    <option value="{{ $k }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('kind') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Charged per <span class="font-normal text-slate-400">(optional)</span></label>
                <input wire:model="unitLabel" type="text" maxlength="30" placeholder="e.g. bag, vial, hour, ampoule"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
            </div>
            <div class="col-span-2">
                <label class="block text-sm font-medium text-slate-700">Description</label>
                <textarea wire:model="description" rows="2"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none"></textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Price ($)</label>
                <input wire:model="priceInput" type="number" step="0.01" min="0"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('priceInput') border-red-500 @enderror">
                @error('priceInput') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Cost ($)</label>
                <input wire:model="costInput" type="number" step="0.01" min="0"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
            </div>
            <div class="flex items-center gap-2">
                <input wire:model="taxable" id="taxable" type="checkbox" class="rounded border-slate-300 text-blue-600">
                <label for="taxable" class="text-sm text-slate-700">Taxable</label>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Tax Rate (%)</label>
                <input wire:model="taxRate" type="number" step="0.01" min="0" max="100"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('taxRate') border-red-500 @enderror">
                @error('taxRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-center gap-2">
                <input wire:model="isActive" id="isActive" type="checkbox" class="rounded border-slate-300 text-blue-600">
                <label for="isActive" class="text-sm text-slate-700">Active</label>
            </div>
            <div class="flex items-center gap-2">
                <input wire:model="isDefault" id="isDefault" type="checkbox" class="rounded border-slate-300 text-blue-600">
                <label for="isDefault" class="text-sm text-slate-700">Default service</label>
            </div>
        </div>

        {{-- Add-ons --}}
        <div class="border-t border-slate-200 pt-5" data-addons-editor>
            <p class="text-sm font-semibold text-slate-800">Add-ons</p>
            <p class="text-xs text-slate-500 mt-0.5 mb-3">Extras offered when this item is charged, each billed at its own price. For an IV drip: the fluid, vitamins, pain relief, anti-nausea. Tick "Usually included" for things always used (cannula, giving set); staff can still untick them.</p>
            @if($addons)
            <div class="rounded-lg border border-slate-200 divide-y divide-slate-100 mb-3">
                @foreach($addons as $i => $a)
                    @php $svc = $catalog[$a['service_id']] ?? null; @endphp
                    <div class="flex items-center gap-3 px-3 py-2" wire:key="addon-{{ $a['service_id'] }}">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-slate-800">{{ $svc?->name ?? 'Removed item' }} @if($svc && !$svc->is_active)<span class="text-xs text-amber-600">(inactive)</span>@endif</p>
                            <p class="text-xs text-slate-400">{{ $svc?->code }} · ${{ number_format(($svc?->price ?? 0) / 100, 2) }}</p>
                        </div>
                        <label class="flex items-center gap-1 text-xs text-slate-600">Qty
                            <input type="number" min="1" max="99" wire:model="addons.{{ $i }}.qty" class="w-14 rounded border border-slate-300 px-1.5 py-1 text-xs">
                        </label>
                        <label class="flex items-center gap-1 text-xs text-slate-600">
                            <input type="checkbox" wire:model="addons.{{ $i }}.auto" class="rounded border-slate-300 text-blue-600"> Usually included
                        </label>
                        <button type="button" wire:click="removeAddon({{ $i }})" class="text-slate-400 hover:text-red-600 text-lg leading-none">&times;</button>
                    </div>
                @endforeach
            </div>
            @endif
            @error('addons.*.qty') <p class="mb-2 text-xs text-red-600">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <select wire:model="addonPick" class="flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm" data-addon-pick>
                    <option value="">Choose a price-list item…</option>
                    @foreach($catalog as $c)
                        @if($c->id !== $serviceId && !collect($addons)->contains('service_id', $c->id))
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code }}) · ${{ number_format($c->price / 100, 2) }}</option>
                        @endif
                    @endforeach
                </select>
                <button type="button" wire:click="addAddon" class="rounded-md border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">Add</button>
            </div>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit"
                class="rounded-md bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">
                {{ $editing ? 'Update Service' : 'Create Service' }}
            </button>
            <a href="{{ route('tenant.services.index') }}"
                class="rounded-md px-5 py-2 text-sm font-medium text-slate-600 hover:text-slate-800">
                Cancel
            </a>
        </div>
    </form>
</div>
