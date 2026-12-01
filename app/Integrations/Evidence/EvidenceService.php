<?php

namespace App\Integrations\Evidence;

use App\Integrations\Modules;
use App\Models\Tenant\IntegrationConfig;
use App\Models\Tenant\Patient;
use App\Services\AuditService;

/**
 * Evidence search from the consultation screen. Before anything leaves the server, the
 * current patient's name, patient number, national ID, passport and phone are removed from
 * the question. Results are shown to the doctor and not saved to the record.
 */
class EvidenceService
{
    public function __construct(private AuditService $audit) {}

    public function config(): ?IntegrationConfig
    {
        return Modules::enabled('evidence_search')
            ? IntegrationConfig::on('tenant')->where('type', 'evidence_search')->first()
            : null;
    }

    public function canSummarize(): bool
    {
        $c = $this->config();
        return $c && $c->setting('summarize', true) && (app()->bound(EvidenceSummarizer::class) || Modules::anthropicKey());
    }

    /** @return array{question:string, terms:string, papers:array, summary:?string, summary_error:?string} */
    public function ask(string $question, ?int $patientId, ?int $encounterId): array
    {
        $cfg = $this->config() ?? throw new EvidenceException('Evidence search is switched off for this centre.');
        $q = $this->scrub(trim($question), $patientId);
        if (mb_strlen($q) < 5) throw new EvidenceException('Type a clinical question first.');
        if (mb_strlen($q) > 500) throw new EvidenceException('Keep the question under 500 characters.');

        $client = app()->bound(PubMedClient::class) ? app(PubMedClient::class) : new PubMedClient($cfg->secret('ncbi_key'));
        $terms = $this->searchTerms($q);
        if ($terms === '') throw new EvidenceException('Add some clinical terms to search for.');
        // Start precise, relax if PubMed finds nothing: drop generic words, then keep the
        // first few terms, then accept any term.
        $words = explode(' ', $terms);
        $generic = ['treatment', 'treat', 'management', 'therapy', 'adult', 'adults', 'child', 'children', 'acute', 'chronic', 'options', 'recommended', 'evidence', 'effective', 'use'];
        $core = array_values(array_diff($words, $generic)) ?: $words;
        $attempts = array_unique(array_filter([
            $terms,
            implode(' ', $core),
            implode(' ', array_slice($core, 0, 3)),
            count($core) > 1 ? implode(' OR ', $core) : null,
        ]));
        $papers = [];
        foreach ($attempts as $attempt) {
            $papers = $client->search($attempt, (int) $cfg->setting('max_papers', 6));
            if ($papers) { $terms = $attempt; break; }
        }

        $summary = $error = null;
        if ($papers && $this->canSummarize()) {
            try {
                $summarizer = app()->bound(EvidenceSummarizer::class)
                    ? app(EvidenceSummarizer::class)
                    : new ClaudeEvidenceSummarizer(Modules::anthropicKey(), IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first()?->setting('model', 'claude-opus-5-5') ?? 'claude-opus-5-5');
                $summary = $summarizer->summarize($q, $papers);
            } catch (EvidenceException $e) {
                $error = $e->getMessage();
            }
        }

        $this->audit->logTenant('evidence.searched', 'encounter', $encounterId, null,
            ['papers' => count($papers), 'summarised' => $summary !== null], 'Evidence search from consultation');

        return ['question' => $q, 'terms' => $terms, 'papers' => $papers, 'summary' => $summary, 'summary_error' => $error];
    }

    /** Remove the current patient's identifiers from free text. */
    public function scrub(string $text, ?int $patientId): string
    {
        $p = $patientId ? Patient::on('tenant')->find($patientId) : null;
        if ($p) {
            $needles = array_filter([$p->patient_number, $p->national_id, $p->passport_number, $p->phone_primary, $p->phone_secondary, $p->email,
                $p->first_name, $p->last_name, $p->middle_name, $p->preferred_name], fn ($v) => $v && mb_strlen(trim($v)) >= 2);
            usort($needles, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            foreach ($needles as $n) {
                $text = preg_replace('/\b' . preg_quote(trim($n), '/') . '\b/iu', '[removed]', $text);
            }
        }
        // Generic identifiers: e-mails and long digit runs (IDs, phone numbers).
        $text = preg_replace('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', '[removed]', $text);
        $text = preg_replace('/\b\d[\d\s\-]{6,}\d\b/', '[removed]', $text);
        return trim($text);
    }

    /** Turn a sentence into PubMed search terms (drop filler words and the "[removed]" markers). */
    public function searchTerms(string $q): string
    {
        $q = str_replace('[removed]', ' ', mb_strtolower($q));
        $q = preg_replace('/\b\d+[\s-]*(year|yr|month|week)s?[\s-]*old\b/', ' ', $q);
        $stop = ['a','an','the','is','are','was','were','be','in','on','of','for','to','with','and','or','what','which','how','does','do','should','can','i','we',
            'patient','patients','question','presenting','year','old','male','female','man','woman','best','first','line','vs','versus','than','there','any','my','this','that','about','when'];
        $words = array_filter(preg_split('/[^a-z0-9\-]+/', $q), fn ($w) => strlen($w) > 1 && !in_array($w, $stop, true));
        return implode(' ', array_slice(array_values(array_unique($words)), 0, 12));
    }
}
