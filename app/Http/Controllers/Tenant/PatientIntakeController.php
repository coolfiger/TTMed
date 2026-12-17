<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientIntakeToken;
use App\Services\PatientNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientIntakeController extends Controller
{
    public function show(Request $request, string $token)
    {
        $record = PatientIntakeToken::on('tenant')
            ->where('token', $token)
            ->with('patient')
            ->first();

        if (!$record || !$record->isValid()) {
            return view('patient-intake-expired');
        }

        return view('patient-intake', ['record' => $record, 'token' => $token]);
    }

    public function submit(Request $request, string $token)
    {
        $record = PatientIntakeToken::on('tenant')
            ->where('token', $token)
            ->with('patient')
            ->first();

        if (!$record || !$record->isValid()) {
            abort(410, 'This intake link has expired or already been used.');
        }

        $data = $request->validate([
            'pin'              => 'required|string|size:4',
            'first_name'       => 'required|string|max:80',
            'last_name'        => 'required|string|max:80',
            'date_of_birth'    => 'nullable|date|before:today',
            'gender'           => 'nullable|in:M,F,O',
            'phone_primary'    => ['nullable', 'string', 'max:30', \App\Support\PhoneNumber::rule($record->patient?->country)],
            'email'            => 'nullable|email|max:150',
            'address'          => 'nullable|string|max:500',
            'city'             => 'nullable|string|max:100',
            'occupation'       => 'nullable|string|max:100',
            'emergency_name'   => 'nullable|string|max:100',
            'emergency_phone'  => 'nullable|string|max:30',
            'emergency_relation' => 'nullable|string|max:50',
            'known_allergies'  => 'nullable|string|max:1000',
            'current_medications' => 'nullable|string|max:1000',
        ]);

        if (!hash_equals((string) $record->pin, (string) $data['pin'])) {
            return back()->withErrors(['pin' => 'Incorrect PIN. Please try again.'])->withInput();
        }

        DB::connection('tenant')->transaction(function () use ($record, $data) {
            $patient = $record->patient;
            $patient->update([
                'first_name'    => $data['first_name'],
                'last_name'     => $data['last_name'],
                'date_of_birth' => $data['date_of_birth'] ?? $patient->date_of_birth,
                'gender'        => $data['gender'] ?? $patient->gender,
                'phone_primary' => $data['phone_primary'] ?? $patient->phone_primary,
                'email'         => $data['email'] ?? $patient->email,
                'address'       => $data['address'] ?? $patient->address,
                'city'          => $data['city'] ?? $patient->city,
                'occupation'    => $data['occupation'] ?? $patient->occupation,
            ]);

            if (!empty($data['emergency_name'])) {
                $patient->contacts()->updateOrCreate(
                    ['is_emergency_contact' => true],
                    [
                        'name'         => $data['emergency_name'],
                        'phone'        => $data['emergency_phone'] ?? null,
                        'relationship' => $data['emergency_relation'] ?? null,
                    ]
                );
            }

            $record->update(['used_at' => now()]);
        });

        return view('patient-intake-done');
    }

    // -------------------------------------------------------------------------
    // Registration flow — new patient, no existing patient_id
    // -------------------------------------------------------------------------

    public function showRegistration(Request $request, string $token)
    {
        $record = PatientIntakeToken::on('tenant')
            ->where('token', $token)
            ->where('type', 'registration')
            ->first();

        if (!$record || !$record->isValidRegistration()) {
            return view('patient-registration-expired');
        }

        return view('patient-registration', ['token' => $token]);
    }

    public function submitRegistration(Request $request, string $token)
    {
        // Check the link before anything else, so a used or expired link can never be used
        // to probe whether an ID number is registered here.
        $live = PatientIntakeToken::on('tenant')->where('token', $token)->where('type', 'registration')->first();
        if (!$live || !$live->isValidRegistration()) {
            return view('patient-registration-expired');
        }

        $data = $request->validate([
            'first_name'       => 'required|string|max:80',
            'last_name'        => 'required|string|max:80',
            'date_of_birth'    => 'nullable|date|before:today',
            'gender'           => 'nullable|in:M,F,O',
            'phone_primary'    => ['nullable', 'string', 'max:30', \App\Support\PhoneNumber::rule(null)],
            'email'            => 'nullable|email|max:150',
            'address'          => 'nullable|string|max:500',
            'city'             => 'nullable|string|max:100',
            'occupation'       => 'nullable|string|max:100',
            'id_type'          => 'nullable|in:' . implode(',', array_keys(\App\Patients\PatientIdentity::TYPES)),
            'id_number'        => 'nullable|string|max:50',
            'id_foreign'       => 'nullable|boolean',
            'emergency_name'   => 'nullable|string|max:100',
            'emergency_phone'  => 'nullable|string|max:30',
            'emergency_relation' => 'nullable|string|max:50',
        ]);

        $idType = $data['id_type'] ?? 'national_id';
        $idNumber = trim((string) ($data['id_number'] ?? ''));
        $idForeign = (bool) ($data['id_foreign'] ?? false);
        if ($msg = \App\Patients\PatientIdentity::formatError($idType, $idNumber, $idForeign, $data['date_of_birth'] ?? null)) {
            return back()->withErrors(['id_number' => $msg])->withInput();
        }
        // Never name the other patient here: this page is filled in by a member of the public.
        $idTaken = fn () => back()->withErrors(['id_number' => 'This ID number is already registered at this centre. Please speak to the receptionist, who will find your file.'])->withInput();
        if ($idNumber !== '' && app(\App\Patients\PatientIdentity::class)->owner($idType, $idNumber, null, $idForeign)) {
            return $idTaken();
        }

        // One transaction with the token row locked: a double tap or a failure part-way
        // can never leave a half-made or duplicate patient.
        try {
        $created = DB::connection('tenant')->transaction(function () use ($token, $data, $idType, $idNumber, $idForeign) {
            $record = PatientIntakeToken::on('tenant')
                ->where('token', $token)
                ->where('type', 'registration')
                ->lockForUpdate()
                ->first();

            if (!$record || !$record->isValidRegistration()) {
                return false;
            }

            $patient = Patient::on('tenant')->create([
                'patient_number'  => app(PatientNumberService::class)->generate(),
                'first_name'      => $data['first_name'],
                'last_name'       => $data['last_name'],
                'date_of_birth'   => $data['date_of_birth'] ?? null,
                'gender'          => $data['gender'] ?? null,
                'phone_primary'   => $data['phone_primary'] ?? null,
                'email'           => $data['email'] ?? null,
                'address'         => $data['address'] ?? null,
                'city'            => $data['city'] ?? null,
                'occupation'      => $data['occupation'] ?? null,
                'id_type'         => $idNumber !== '' ? $idType : null,
                'id_number'       => $idNumber !== '' ? $idNumber : null,
                'id_foreign'      => $idNumber !== '' && $idForeign,
                'registered_by'   => $record->created_by,
            ]);

            if (!empty($data['emergency_name'])) {
                $patient->contacts()->create([
                    'name'                 => $data['emergency_name'],
                    'phone'                => $data['emergency_phone'] ?? null,
                    'relationship'         => $data['emergency_relation'] ?? null,
                    'is_emergency_contact' => true,
                ]);
            }

            // Link token to new patient — receptionist polls for this
            $record->update(['patient_id' => $patient->id, 'used_at' => now()]);
            return true;
        });
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return $idTaken();
        }

        if (!$created) {
            return view('patient-registration-expired');
        }

        return view('patient-registration-done');
    }
}
