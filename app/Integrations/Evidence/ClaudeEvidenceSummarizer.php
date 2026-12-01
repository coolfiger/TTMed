<?php

namespace App\Integrations\Evidence;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

/** Summarises the PubMed abstracts that were found, citing each claim. Nothing else is used. */
class ClaudeEvidenceSummarizer implements EvidenceSummarizer
{
    private const SYSTEM = <<<'TXT'
You help doctors at an outpatient medical centre in Trinidad and Tobago read the research behind a clinical question. You are given the question and a set of PubMed abstracts. Answer from those abstracts only, not from general knowledge, because the doctor needs to be able to check every statement against a source.

Cite the supporting paper after each claim as [PMID:12345678]. Say what kind of evidence it is when it matters (systematic review, trial, guideline) and note important limits such as small samples, different populations or old data. If the abstracts do not answer the question, or disagree, say so plainly instead of filling the gap.

Keep it short: a direct answer of two to four sentences, then a few lines of supporting detail if useful. Plain text only, no headings or markdown tables. This is background for the doctor's own judgement, not advice about a specific patient.
TXT;

    public function __construct(private string $apiKey, private string $model = 'claude-opus-5-5') {}

    public function summarize(string $question, array $papers): string
    {
        $docs = '';
        foreach ($papers as $p) {
            $docs .= "<paper pmid=\"{$p['pmid']}\">\nTitle: {$p['title']}\nJournal: {$p['journal']} {$p['year']}\n"
                . ($p['types'] ? 'Type: ' . implode(', ', $p['types']) . "\n" : '')
                . 'Abstract: ' . ($p['abstract'] ?: '(no abstract available)') . "\n</paper>\n";
        }

        try {
            $msg = (new Client(apiKey: $this->apiKey))->beta->messages->create(
                model: $this->model,
                maxTokens: 4000,
                system: self::SYSTEM,
                messages: [['role' => 'user', 'content' => "<papers>\n{$docs}</papers>\n\n<question>{$question}</question>"]],
                outputConfig: ['effort' => 'low'],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
                requestOptions: ['timeout' => 90],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new EvidenceException('The Claude API key was rejected. Check the key in Settings.');
        } catch (RateLimitException) {
            throw new EvidenceException('The AI service is busy. The papers are listed below; try the summary again shortly.');
        } catch (APIStatusException $e) {
            throw new EvidenceException('The AI service returned an error (HTTP ' . ($e->status ?? '?') . ').');
        } catch (APIConnectionException) {
            throw new EvidenceException('Could not reach the AI service.');
        }

        if ($msg->stopReason === 'refusal') throw new EvidenceException('The AI declined to summarise this question. The papers are listed below.');
        $text = '';
        foreach ($msg->content as $b) if ($b->type === 'text') $text .= $b->text;
        return trim($text);
    }
}
