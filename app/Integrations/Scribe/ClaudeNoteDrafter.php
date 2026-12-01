<?php

namespace App\Integrations\Scribe;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

/**
 * Drafts the SOAP note with Claude. Output is constrained to a JSON schema so each section
 * lands in the matching TTMed field. The draft is never saved to the consultation note by
 * itself: the doctor inserts it, edits it, and signs it.
 */
class ClaudeNoteDrafter implements NoteDrafter
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    private const SECTIONS = ['subjective', 'objective', 'assessment', 'plan', 'investigations_ordered', 'follow_up_instructions'];

    private const SYSTEM = <<<'TXT'
You are a clinical documentation assistant at an outpatient medical centre in Trinidad and Tobago. You turn the transcript of a doctor–patient consultation into a draft SOAP note that the doctor will review, edit and sign. The doctor is accountable for the final note, so accuracy matters more than completeness.

Write only what the transcript supports. If something was not said, leave it out rather than inferring it: do not add examination findings, doses, durations or diagnoses that nobody stated. If the doctor states a working diagnosis, record it in the assessment; if not, summarise the clinical picture without naming one. When the transcript is ambiguous (an unclear drug name or dose, a number that may have been misheard, a statement you cannot attribute to a speaker), write your best reading in the note and add a short entry to `flags` so the doctor checks it.

The transcript comes from automatic speech recognition. Speaker labels are not tied to roles, so work out from context who is the clinician and who is the patient or a companion. Ignore small talk and anything unrelated to the patient's care. Context supplied with the transcript (age, sex, triage vitals, chief complaint) may be used in the note.

Write concise clinical English as a doctor would, standard abbreviations allowed. Never include names, ID numbers, addresses or phone numbers. Each field is plain text; short lines or lines starting with "- " are fine. Use an empty string for any section the transcript does not cover. Section meanings: subjective = history of presenting illness, relevant history and the patient's account; objective = examination findings and measurements stated in the consultation or the triage vitals; assessment = clinical impression; plan = treatment, prescriptions, advice and referrals discussed; investigations_ordered = tests requested; follow_up_instructions = when and why to return.
TXT;

    public function __construct(private string $apiKey, private string $model = self::DEFAULT_MODEL, private string $effort = 'medium') {}

    private function client(): Client
    {
        return new Client(apiKey: $this->apiKey);
    }

    public static function schema(): array
    {
        $props = [];
        foreach (self::SECTIONS as $s) $props[$s] = ['type' => 'string'];
        $props['flags'] = ['type' => 'array', 'items' => ['type' => 'string']];

        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    }

    public function draft(string $transcript, array $context): array
    {
        $ctx = [];
        foreach ($context as $k => $v) {
            if ($v !== null && $v !== '') $ctx[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . $v;
        }
        $user = "<context>\n" . ($ctx ? implode("\n", $ctx) : 'None provided') . "\n</context>\n\n"
              . "<transcript>\n" . $transcript . "\n</transcript>\n\nDraft the SOAP note for this consultation.";

        try {
            $msg = $this->client()->beta->messages->create(
                model: $this->model,
                maxTokens: 16000,
                system: self::SYSTEM,
                messages: [['role' => 'user', 'content' => $user]],
                outputConfig: ['effort' => $this->effort, 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
                // Server-side fallback: if the model declines for policy reasons, the API retries
                // on the default fallback model inside the same call.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
                requestOptions: ['timeout' => 180],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new ScribeException('The Anthropic API key was rejected. Check AI scribe settings.');
        } catch (RateLimitException) {
            throw new ScribeException('The AI service is busy (rate limited). Try again in a minute.');
        } catch (APIStatusException $e) {
            throw new ScribeException('The AI service returned an error (HTTP ' . ($e->status ?? '?') . ').');
        } catch (APIConnectionException) {
            throw new ScribeException('Could not reach the AI service. Check the server\'s internet access.');
        }

        if ($msg->stopReason === 'refusal') {
            throw new ScribeException('The AI declined to draft this note. Write it manually.');
        }
        if ($msg->stopReason === 'max_tokens') {
            throw new ScribeException('The draft was cut off. Try a shorter recording.');
        }

        $text = '';
        foreach ($msg->content as $block) {
            if ($block->type === 'text') $text .= $block->text;
        }

        return self::normalise(json_decode($text, true));
    }

    /** Coerce model output to the exact shape the UI expects. */
    public static function normalise(mixed $data): array
    {
        if (!is_array($data)) throw new ScribeException('The AI returned an unreadable draft.');
        $out = [];
        foreach (self::SECTIONS as $s) $out[$s] = trim((string) ($data[$s] ?? ''));
        $out['flags'] = array_values(array_filter(array_map(fn ($f) => trim((string) $f), (array) ($data['flags'] ?? []))));
        return $out;
    }

    public function ping(): void
    {
        try {
            $this->client()->messages->create(
                model: $this->model,
                maxTokens: 64,
                messages: [['role' => 'user', 'content' => 'Reply with OK.']],
                outputConfig: ['effort' => 'low'],
                requestOptions: ['timeout' => 30],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new ScribeException('Anthropic rejected the API key.');
        } catch (APIStatusException $e) {
            throw new ScribeException('Anthropic returned HTTP ' . ($e->status ?? '?') . '.');
        } catch (APIConnectionException) {
            throw new ScribeException('Could not reach api.anthropic.com from this server.');
        }
    }
}
