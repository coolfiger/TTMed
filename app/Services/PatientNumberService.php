<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PatientNumberService
{
    public function generate(): string
    {
        return DB::connection('tenant')->transaction(function () {
            $db  = DB::connection('tenant');
            $seq = $db->table('patient_number_sequences')->lockForUpdate()->first();

            if (!$seq) {
                // Bootstrap sequence from centre settings
                $settings = app(CentreSettingsService::class);
                $id = $db->table('patient_number_sequences')->insertGetId([
                    'prefix'      => $settings->get('patient_number.prefix', 'PT'),
                    'last_number' => 0,
                    'pad_length'  => (int) $settings->get('patient_number.pad_length', 6),
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
                $seq = $db->table('patient_number_sequences')->where('id', $id)->lockForUpdate()->first();
            }

            // Skip numbers already taken (imported or seeded patients, or a prefix change
            // back to one used before) so a new registration never hits the unique index.
            $next = (int) $seq->last_number;
            do {
                $next++;
                $number = $seq->prefix . '-' . str_pad((string) $next, (int) $seq->pad_length, '0', STR_PAD_LEFT);
            } while ($db->table('patients')->where('patient_number', $number)->exists());

            $db->table('patient_number_sequences')
                ->where('id', $seq->id)
                ->update(['last_number' => $next, 'updated_at' => now()]);

            return $number;
        });
    }

    /** The numbering in force now: prefix, digits and the last number handed out. Nothing is written. */
    public function current(): array
    {
        $seq = DB::connection('tenant')->table('patient_number_sequences')->first();
        $settings = app(CentreSettingsService::class);
        return [
            'prefix' => $seq->prefix ?? (string) $settings->get('patient_number.prefix', 'PT'),
            'pad_length' => (int) ($seq->pad_length ?? $settings->get('patient_number.pad_length', 6)),
            'last_number' => (int) ($seq->last_number ?? 0),
        ];
    }

    /** The number the next new patient would get with this prefix and length, skipping numbers already taken. Nothing is written. */
    public function preview(?string $prefix = null, ?int $padLength = null): string
    {
        $cur = $this->current();
        $prefix = strtoupper($prefix ?? $cur['prefix']);
        $pad = $padLength ?? $cur['pad_length'];
        $db = DB::connection('tenant');
        $next = $cur['last_number'];
        do {
            $next++;
            $number = $prefix . '-' . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        } while ($db->table('patients')->where('patient_number', $number)->exists());
        return $number;
    }

    public function configure(string $prefix, int $padLength = 6): void
    {
        DB::connection('tenant')
            ->table('patient_number_sequences')
            ->updateOrInsert(
                [],
                [
                    'prefix'      => strtoupper($prefix),
                    'pad_length'  => max(4, min(10, $padLength)),
                    'updated_at'  => now(),
                ]
            );

        // Also persist to settings for display
        $settings = app(CentreSettingsService::class);
        $settings->set('patient_number.prefix', strtoupper($prefix));
        $settings->set('patient_number.pad_length', $padLength, 'integer');
    }
}
