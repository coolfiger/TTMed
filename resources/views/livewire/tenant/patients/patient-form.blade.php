<div class="max-w-4xl space-y-6">
    {{-- Duplicate warning --}}
    @if($showDuplicateWarning)
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-5 scroll-mt-4" id="duplicate-warning" x-data x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })">
        <h3 class="text-sm font-semibold text-amber-900 mb-1">
            {{ count($duplicates) === 1 ? 'This person may already be registered' : count($duplicates) . ' existing patients may be this person' }}
        </h3>
        <p class="text-sm text-amber-800 mb-3">Check before creating a new file. Opening the existing file is almost always the right choice.</p>
        <div class="space-y-2 mb-4">
            @foreach($duplicates as $dup)
            <div class="flex items-center gap-3 bg-white rounded-md border border-amber-200 px-4 py-3">
                @if($dup['photo_url'])
                    <img src="{{ $dup['photo_url'] }}" alt="" class="w-11 h-11 rounded-full object-cover flex-shrink-0">
                @else
                    <div class="w-11 h-11 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-sm font-semibold flex-shrink-0">
                        {{ mb_strtoupper(mb_substr($dup['display_name'], 0, 1)) }}</div>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-sm text-slate-800">
                        <span class="font-semibold">{{ $dup['display_name'] }}</span> already exists
                        @if($dup['id_number']) with {{ $dup['id_label'] }} <span class="font-mono">{{ $dup['id_number'] }}</span>@endif
                        @if($dup['phone_primary']) and contact number <span class="font-mono">{{ $dup['phone_primary'] }}</span>@endif.
                    </p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <span class="font-mono">{{ $dup['patient_number'] }}</span>
                        @if($dup['date_of_birth']) · born {{ $dup['date_of_birth'] }} @endif
                        @foreach($dup['reasons'] as $r)
                            <span class="ml-1 inline-block rounded bg-amber-100 text-amber-800 px-1.5 py-0.5">{{ $r }}</span>
                        @endforeach
                    </p>
                </div>
                <a href="{{ route('tenant.patients.show', $dup['id']) }}"
                    class="text-xs font-semibold text-blue-600 hover:underline flex-shrink-0">Open this file</a>
            </div>
            @endforeach
        </div>
        <p class="text-sm text-amber-900 mb-3">Do you want to proceed and create a new patient?</p>
        <div class="flex flex-wrap gap-3">
            <button wire:click="confirmAndSave" type="button"
                class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-500">
                Yes, this is a different person
            </button>
            <button wire:click="$set('showDuplicateWarning', false)" type="button"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Go back and review
            </button>
        </div>
    </div>
    @endif

    <form wire:submit="checkDuplicates" class="space-y-6">
        {{-- Personal information --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-slate-800">Personal Information</h3>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Title</label>
                    <select wire:model="title"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">—</option>
                        @foreach(['Mr','Mrs','Ms','Miss','Dr','Prof','Rev'] as $t)
                        <option value="{{ $t }}">{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">First Name <span class="text-red-500">*</span></label>
                    <input wire:model="firstName" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('firstName') border-red-500 @enderror">
                    @error('firstName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Last Name <span class="text-red-500">*</span></label>
                    <input wire:model="lastName" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('lastName') border-red-500 @enderror">
                    @error('lastName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Middle Name</label>
                    <input wire:model="middleName" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Preferred Name</label>
                    <input wire:model="preferredName" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Gender</label>
                    <select wire:model="gender"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">—</option>
                        <option value="M">Male</option>
                        <option value="F">Female</option>
                        <option value="O">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Date of Birth</label>
                    <input wire:model="dateOfBirth" type="date"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('dateOfBirth') border-red-500 @enderror">
                    @error('dateOfBirth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Blood Type</label>
                    <select wire:model="bloodType"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">—</option>
                        @foreach(['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt)
                        <option value="{{ $bt }}">{{ $bt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Marital Status</label>
                    <select wire:model="maritalStatus"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">—</option>
                        @foreach(['Single','Married','Divorced','Widowed','Common Law','Separated'] as $ms)
                        <option value="{{ $ms }}">{{ $ms }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-3 md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">ID number @if($idRequired)<span class="text-red-500">*</span>@endif</label>
                    <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                        @foreach($idTypes as $val => $label)
                            <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="radio" wire:model.live="idType" value="{{ $val }}" class="text-blue-600"> {{ $label }}
                            </label>
                        @endforeach
                        <span class="hidden sm:inline text-slate-300">|</span>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer font-medium text-slate-700">
                            <input type="checkbox" wire:model.live="idForeign" class="rounded text-blue-600"> Foreign resident
                        </label>
                    </div>
                    <input wire:model.live.blur="idNumber" type="text" autocomplete="off" spellcheck="false"
                        maxlength="{{ \App\Patients\PatientIdentity::maxLength($idRule) }}" inputmode="{{ $idRule['chars'] === 'digits' ? 'numeric' : 'text' }}"
                        x-on:input="$el.value = $el.value.toUpperCase().replace(/[^A-Z0-9]/g, '')"
                        placeholder="{{ $idForeign ? 'Foreign ID number' : ($idType === 'passport' ? 'e.g. TA123456' : ($idType === 'drivers_permit' ? 'Driver\'s permit number' : 'e.g. 19850101001')) }}"
                        class="mt-1.5 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm font-mono uppercase focus:border-blue-500 focus:outline-none @error('idNumber') border-red-500 @enderror">
                    @error('idNumber')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @else
                        <p class="mt-1 text-xs text-slate-400">
                            {{ $idForeign ? 'Foreign ID' : 'Trinidad and Tobago ' . $idTypes[$idType] }}: {{ \App\Patients\PatientIdentity::describe($idRule) }}, no spaces or symbols.
                            @unless($idRequired) Optional for this patient because of their age. @endunless
                        </p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Contact --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-slate-800">Contact Details</h3>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Primary Phone</label>
                    <input wire:model="phonePrimary" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Secondary Phone</label>
                    <input wire:model="phoneSecondary" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Email</label>
                    <input wire:model="email" type="email"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('email') border-red-500 @enderror">
                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Address</label>
                    <textarea wire:model="address" rows="2"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">City</label>
                    <input wire:model="city" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Country</label>
                    <input wire:model="country" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Occupation</label>
                    <input wire:model="occupation" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Employer</label>
                    <input wire:model="employer" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
            </div>
        </div>

        {{-- Insurance --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-slate-800">Insurance</h3>
            <div class="grid grid-cols-3 gap-4">
                <div class="col-span-3">
                    <label class="block text-sm font-medium text-slate-700">Insurance Provider</label>
                    <select wire:model="insuranceProviderId"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">None</option>
                        @foreach($insurers as $ins)
                        <option value="{{ $ins->id }}">{{ $ins->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Policy Number</label>
                    <input wire:model="insurancePolicyNumber" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm font-mono focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Group Number</label>
                    <input wire:model="insuranceGroupNumber" type="text"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm font-mono focus:border-blue-500 focus:outline-none">
                </div>
            </div>
        </div>

        {{-- Clinical assignment --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-slate-800">Clinical Assignment</h3>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Primary Doctor</label>
                    <select wire:model="primaryDoctorId"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">Not assigned</option>
                        @foreach($doctors as $doc)
                        <option value="{{ $doc->id }}">{{ $doc->staffProfile->full_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Branch</label>
                    <select wire:model="branchId"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                        <option value="">Not assigned</option>
                        @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Notes</label>
                    <textarea wire:model="notes" rows="2"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none"></textarea>
                </div>
            </div>
        </div>

        {{-- Family History --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-slate-800">Family History</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Hereditary or chronic conditions in immediate family</p>
                </div>
                <button type="button" wire:click="addFamilyHistory"
                    class="text-xs font-semibold text-blue-600 hover:text-blue-800 px-2.5 py-1 rounded border border-blue-200 hover:bg-blue-50 transition">
                    + Add
                </button>
            </div>
            <div class="space-y-3">
                @foreach($familyHistories as $i => $fh)
                <div class="grid grid-cols-12 gap-3 items-start">
                    <div class="col-span-3">
                        <select wire:model="familyHistories.{{ $i }}.relationship"
                            class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                            <option value="">Relation</option>
                            <option value="mother">Mother</option>
                            <option value="father">Father</option>
                            <option value="maternal_grandmother">Mat. Grandmother</option>
                            <option value="maternal_grandfather">Mat. Grandfather</option>
                            <option value="paternal_grandmother">Pat. Grandmother</option>
                            <option value="paternal_grandfather">Pat. Grandfather</option>
                            <option value="sibling">Sibling</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-span-5">
                        <input wire:model="familyHistories.{{ $i }}.condition"
                            type="text"
                            placeholder="Condition (e.g. Diabetes, Hypertension)"
                            class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    </div>
                    <div class="col-span-3">
                        <input wire:model="familyHistories.{{ $i }}.notes"
                            type="text"
                            placeholder="Notes (optional)"
                            class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    </div>
                    <div class="col-span-1 flex justify-end pt-2">
                        @if(count($familyHistories) > 1)
                        <button type="button" wire:click="removeFamilyHistory({{ $i }})"
                            class="text-slate-400 hover:text-red-500 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        @error('idNumber')
            <p class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>
        @enderror
        <div class="flex gap-3">
            <button type="submit"
                class="rounded-md bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">
                {{ $patient ? 'Update Patient' : 'Register Patient' }}
            </button>
            <a href="{{ route('tenant.patients.index') }}"
                class="rounded-md px-5 py-2 text-sm font-medium text-slate-600 hover:text-slate-800">
                Cancel
            </a>
        </div>
    </form>
</div>
