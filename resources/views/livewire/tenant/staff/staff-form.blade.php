<div class="overflow-y-auto h-full">
<div class="max-w-3xl space-y-5 p-6">

    @if(session('message'))
        <div class="rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">{{ session('message') }}</div>
    @endif

    <div class="flex items-center justify-between">
        <h2 class="text-base font-semibold text-slate-800">
            {{ $staffProfile ? 'Edit Staff Member' : 'New Staff Member' }}
        </h2>
        <a href="{{ route('tenant.staff.index') }}"
           class="text-sm text-slate-500 hover:text-slate-700">← Back to Staff</a>
    </div>

    <form wire:submit="save" class="space-y-5">

        {{-- ── Account ── --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-800 px-5 py-3">
                <h3 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Account</h3>
            </div>
            <div class="p-5 grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Display Name</label>
                    <input wire:model="name" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 @error('name') border-red-400 @enderror">
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        Username
                        @if($staffProfile) <span class="text-slate-400 font-normal">(cannot change)</span> @endif
                    </label>
                    <input wire:model="username" type="text" {{ $staffProfile ? 'disabled' : '' }}
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 disabled:bg-slate-50 disabled:text-slate-400 @error('username') border-red-400 @enderror">
                    @error('username') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        Password
                        @if($staffProfile) <span class="text-slate-400 font-normal">(leave blank to keep current)</span> @endif
                    </label>
                    <input wire:model="password" type="password" autocomplete="new-password"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 @error('password') border-red-400 @enderror">
                    @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Email</label>
                    <input wire:model="email" type="email"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 @error('email') border-red-400 @enderror">
                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                {{-- Roles --}}
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-2">Roles</label>
                    <div class="flex flex-wrap gap-3">
                        @foreach($roles as $role)
                        <label class="flex items-center gap-2 cursor-pointer select-none rounded-lg border border-slate-200 px-3 py-2 hover:border-blue-300 hover:bg-blue-50 transition-colors
                                      {{ in_array($role->id, $selectedRoles) ? 'border-blue-400 bg-blue-50' : '' }}">
                            <input wire:model.live="selectedRoles" type="checkbox" value="{{ $role->id }}"
                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm text-slate-700 font-medium">{{ $role->name }}</span>
                        </label>
                        @endforeach
                    </div>
                    @error('selectedRoles') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                {{-- Status --}}
                <div class="col-span-2 flex items-center gap-6 pt-1">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input wire:model="userActive" type="checkbox"
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-700">Account active (can log in)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input wire:model="staffActive" type="checkbox"
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-700">Staff profile active</span>
                    </label>
                </div>
            </div>
        </div>

        {{-- ── Personal Details ── --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-800 px-5 py-3">
                <h3 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Personal Details</h3>
            </div>
            <div class="p-5 grid grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Title</label>
                    <select wire:model="title"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="">—</option>
                        <option>Mr</option><option>Mrs</option><option>Ms</option><option>Dr</option><option>Prof</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">First Name</label>
                    <input wire:model="firstName" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 @error('firstName') border-red-400 @enderror">
                    @error('firstName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Last Name</label>
                    <input wire:model="lastName" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 @error('lastName') border-red-400 @enderror">
                    @error('lastName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Gender</label>
                    <select wire:model="gender"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="">—</option>
                        <option value="M">Male</option>
                        <option value="F">Female</option>
                        <option value="O">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Date of Birth</label>
                    <input wire:model="dateOfBirth" type="date"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Branch</label>
                    <select wire:model="branchId"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="">No branch</option>
                        @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Phone</label>
                    <input wire:model="phone" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Mobile</label>
                    <input wire:model="mobile" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Address</label>
                    <input wire:model="address" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
            </div>
        </div>

        {{-- ── Doctor Profile ── --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-800 px-5 py-3 flex items-center gap-3">
                <input wire:model.live="isDoctor" id="isDoctor" type="checkbox"
                    class="rounded border-slate-500 text-blue-500 focus:ring-blue-500">
                <label for="isDoctor" class="text-xs font-semibold text-slate-300 uppercase tracking-wider cursor-pointer">
                    Doctor Profile
                </label>
                <span class="text-xs text-slate-500">(check to enable)</span>
            </div>

            @if($isDoctor)
            <div class="p-5 grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Registration Number</label>
                    <input wire:model="registrationNumber" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Specialty</label>
                    <select wire:model.live="specialty"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="">— Select specialty —</option>
                        @foreach($specialties as $sp)
                            <option value="{{ $sp->name }}">{{ $sp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Qualifications</label>
                    <input wire:model="qualifications" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Prescription Header</label>
                    <input wire:model="prescriptionHeader" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Prescription Footer</label>
                    <input wire:model="prescriptionFooter" type="text"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                </div>
                <div class="flex items-center gap-2 pt-5">
                    <input wire:model="availableForAppointments" id="avail" type="checkbox"
                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                    <label for="avail" class="text-sm text-slate-700">Available for appointments</label>
                </div>

                {{-- File uploads --}}
                @foreach([
                    ['signatureUpload',        'Signature'],
                    ['stampUpload',            'Stamp'],
                    ['prescriptionLogoUpload', 'Prescription Logo'],
                ] as [$field, $label])
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">{{ $label }}</label>
                    <label class="flex items-center gap-2 cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-600 hover:bg-slate-50 hover:border-slate-400 shadow-sm transition-colors w-full">
                        <svg class="w-4 h-4 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                        </svg>
                        <span class="truncate">
                            @if($this->$field)
                                {{ $this->$field->getClientOriginalName() }}
                            @else
                                Choose image…
                            @endif
                        </span>
                        <input wire:model="{{ $field }}" type="file" accept="image/*" class="sr-only">
                    </label>
                    @error($field) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                @endforeach

                {{-- Specialist Modules --}}
                <div class="col-span-2 rounded-lg bg-blue-50 border border-blue-100 p-4 space-y-2">
                    <p class="text-xs font-semibold text-blue-700 uppercase tracking-wider">Specialist Modules</p>
                    <p class="text-xs text-blue-600">Enable to show specialised tabs on patient profiles when this doctor is viewing.</p>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input wire:model="vaccineModuleEnabled" type="checkbox"
                            class="rounded border-blue-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-700 font-medium">Vaccine Module</span>
                        <span class="text-xs text-slate-500">— immunisation schedule tracking</span>
                    </label>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input wire:model="pediatricModuleEnabled" type="checkbox"
                            class="rounded border-blue-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-700 font-medium">Pediatrics Module</span>
                        <span class="text-xs text-slate-500">— CDC growth charts, milestones, and well-child / febrile child / development / asthma assessments</span>
                    </label>
                    <div class="pt-2 mt-1 border-t border-blue-100">
                        <p class="text-xs font-semibold text-blue-700 mb-1.5">Specialty modules</p>
                        <p class="text-xs text-blue-600 mb-2">Each adds a tab to the patient file and a panel to the consultation screen. Records appear in the patient context with the attending doctor.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5">
                            @foreach(array_diff_key(\App\Specialties\SpecialtyRegistry::all(), [\App\Specialties\SpecialtyRegistry::PEDIATRICS => true]) as $mod)
                                <label class="flex items-start gap-2 cursor-pointer" title="{{ $mod->description() }}">
                                    <input wire:model="specialtyModules" type="checkbox" value="{{ $mod->key() }}"
                                        class="mt-0.5 rounded border-blue-300 text-blue-600 focus:ring-blue-500">
                                    <span class="text-sm text-slate-700">{{ $mod->name() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Consulting Hours --}}
                <div class="col-span-2">
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Consulting Hours</p>
                    <div class="space-y-2">
                        @foreach($dayNames as $day => $dayName)
                        <div class="flex items-center gap-4 py-1">
                            <span class="w-24 text-sm text-slate-600">{{ $dayName }}</span>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input wire:model.live="doctorHours.{{ $day }}.is_active" type="checkbox"
                                    class="rounded border-slate-300 text-blue-600">
                                <span class="text-xs text-slate-500">Available</span>
                            </label>
                            @if($doctorHours[$day]['is_active'] ?? false)
                            <input wire:model="doctorHours.{{ $day }}.start_time" type="time"
                                class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-sm text-slate-900 focus:border-blue-500 focus:outline-none">
                            <span class="text-xs text-slate-400">to</span>
                            <input wire:model="doctorHours.{{ $day }}.end_time" type="time"
                                class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-sm text-slate-900 focus:border-blue-500 focus:outline-none">
                            @endif
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @else
            <div class="px-5 py-4 text-sm text-slate-400">Check the box above to add a doctor profile to this staff member.</div>
            @endif
        </div>

        {{-- ── Actions ── --}}
        <div class="flex items-center gap-3 pb-2">
            <button type="submit"
                class="rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors">
                {{ $staffProfile ? 'Save Changes' : 'Create Staff Member' }}
            </button>
            <a href="{{ route('tenant.staff.index') }}"
                class="rounded-lg border border-slate-200 bg-white px-6 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-800 shadow-sm transition-colors">
                Cancel
            </a>
        </div>

    </form>

    {{-- ── Deactivate / Reactivate (edit mode only) ── --}}
    @if($staffProfile)
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="bg-slate-800 px-5 py-3">
            <h3 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Account Status</h3>
        </div>
        <div class="p-5 flex items-center justify-between gap-4">
            @if($staffProfile->is_active)
            <div>
                <p class="text-sm font-medium text-slate-700">Deactivate this staff member</p>
                <p class="text-xs text-slate-400 mt-0.5">Removes login access and hides them from active lists. All records and history are kept.</p>
            </div>
            <button wire:click="deactivate"
                wire:confirm="Deactivate {{ $staffProfile->first_name }} {{ $staffProfile->last_name }}? They will lose login access but all their records will be retained."
                class="flex-shrink-0 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-100 transition-colors">
                Deactivate
            </button>
            @else
            <div>
                <p class="text-sm font-medium text-slate-700">This staff member is currently <span class="text-amber-600 font-semibold">inactive</span></p>
                <p class="text-xs text-slate-400 mt-0.5">Reactivating restores login access and returns them to active lists.</p>
            </div>
            <button wire:click="reactivate"
                class="flex-shrink-0 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100 transition-colors">
                Reactivate
            </button>
            @endif
        </div>
    </div>
    @endif
</div>
</div>
