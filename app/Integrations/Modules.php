<?php

namespace App\Integrations;

use App\Models\Tenant\IntegrationConfig;

/**
 * One on/off switch per integration module, per centre. Each switch is the is_active flag of
 * the module's integration_configs row; a module with no row is off. Every feature checks
 * Modules::enabled() server-side, so turning a module off stops it everywhere at once.
 */
class Modules
{
    public const ALL = [
        'ai_scribe' => [
            'label' => 'AI scribe',
            'group' => 'Consultation',
            'tab'   => 'assistant',
            'about' => 'Records the consultation with the patient\'s consent and drafts the SOAP note for the doctor to review.',
        ],
        'evidence_search' => [
            'label' => 'Evidence search (PubMed)',
            'group' => 'Consultation',
            'tab'   => 'assistant',
            'about' => 'Free search of PubMed from the consultation screen, with an optional Claude summary that cites each paper.',
        ],
        'openevidence' => [
            'label' => 'OpenEvidence link',
            'group' => 'Consultation',
            'tab'   => 'assistant',
            'about' => 'Opens OpenEvidence in a new tab with a de-identified question copied for the doctor to paste.',
        ],
        'emr_import' => [
            'label' => 'EMR record import',
            'group' => 'Records',
            'tab'   => 'emr',
            'about' => 'Pulls patients and clinical history from other clinics\' EMR systems into staging, then into TTMed.',
        ],
        'ehr_import' => [
            'label' => 'EHR record import',
            'group' => 'Records',
            'tab'   => 'ehr',
            'about' => 'Pulls patients and clinical history from hospital / RHA EHR systems into staging, then into TTMed.',
        ],
        'lab_lis' => [
            'label' => 'Laboratory (LIS)',
            'group' => 'Orders & results',
            'tab'   => 'lis',
            'about' => 'Sends lab orders to, and receives results from, the laboratory information system.',
        ],
        'imaging_ris' => [
            'label' => 'Imaging (RIS)',
            'group' => 'Orders & results',
            'tab'   => 'ris',
            'about' => 'Sends imaging orders to, and receives reports from, the radiology information system.',
        ],
        'imaging_pacs' => [
            'label' => 'PACS viewer',
            'group' => 'Orders & results',
            'tab'   => 'pacs',
            'about' => 'Opens imaging studies in the PACS viewer.',
        ],
    ];

    /** Modules that must be set up in their own tab before they can be switched on. */
    private const NEEDS_SETUP = ['lab_lis', 'imaging_ris', 'imaging_pacs'];

    public static function enabled(string $key): bool
    {
        return isset(self::ALL[$key])
            && IntegrationConfig::on('tenant')->where('type', $key)->where('is_active', true)->exists();
    }

    /** @return array<string,bool> */
    public static function states(): array
    {
        $on = IntegrationConfig::on('tenant')->whereIn('type', array_keys(self::ALL))->pluck('is_active', 'type');
        return array_map(fn ($k) => (bool) ($on[$k] ?? false), array_combine(array_keys(self::ALL), array_keys(self::ALL)));
    }

    /** Why a module cannot be switched on yet, or null if it can. */
    public static function blocker(string $key): ?string
    {
        $row = IntegrationConfig::on('tenant')->where('type', $key)->first();
        if (in_array($key, self::NEEDS_SETUP, true) && !$row) {
            return 'Set it up in its tab first.';
        }
        if ($key === 'ai_scribe' && !self::anthropicKey()) {
            return 'Add a Claude (Anthropic) API key in the AI Scribe tab first.';
        }
        return null;
    }

    public static function set(string $key, bool $on): IntegrationConfig
    {
        abort_unless(isset(self::ALL[$key]), 404);
        $row = IntegrationConfig::on('tenant')->firstOrNew(['type' => $key]);
        $row->protocol ??= 'https';
        $row->is_active = $on;
        $row->save();
        return $row;
    }

    /**
     * The centre's Claude key, shared by the AI scribe and evidence summaries. Stored on the
     * ai_scribe row (where it was first introduced) whether or not the scribe is switched on.
     */
    public static function anthropicKey(): ?string
    {
        return IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first()?->secret('anthropic_key');
    }
}
