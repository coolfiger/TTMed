<?php

namespace App\Integrations\Scribe;

use Illuminate\Support\Facades\Http;

/**
 * AssemblyAI async transcription: upload → create job → poll → delete the job so the
 * transcript does not stay on AssemblyAI's servers.
 */
class AssemblyAiTranscriber implements Transcriber
{
    public const BASE = 'https://api.assemblyai.com/v2';

    public function __construct(private string $apiKey, private string $language = 'en', private int $pollSeconds = 3, private int $maxWait = 600) {}

    private function http()
    {
        return Http::withHeaders(['authorization' => $this->apiKey])->timeout(120);
    }

    public function transcribe(string $path, string $mime): array
    {
        $up = $this->http()->withBody(fopen($path, 'r'), 'application/octet-stream')->post(self::BASE . '/upload');
        if (!$up->successful() || !$up->json('upload_url')) {
            throw new ScribeException('Audio upload failed (AssemblyAI HTTP ' . $up->status() . ').');
        }

        $job = $this->http()->post(self::BASE . '/transcript', [
            'audio_url'     => $up->json('upload_url'),
            'speaker_labels' => true,
            'language_code' => $this->language,
        ]);
        $id = $job->json('id');
        if (!$job->successful() || !$id) {
            throw new ScribeException('Could not start transcription (AssemblyAI HTTP ' . $job->status() . ').');
        }

        try {
            $waited = 0;
            while (true) {
                $r = $this->http()->get(self::BASE . "/transcript/{$id}");
                $status = $r->json('status');
                if ($status === 'completed') break;
                if ($status === 'error' || !$r->successful()) {
                    throw new ScribeException('Transcription failed: ' . ($r->json('error') ?? 'HTTP ' . $r->status()));
                }
                if ($waited >= $this->maxWait) throw new ScribeException('Transcription timed out.');
                sleep($this->pollSeconds);
                $waited += $this->pollSeconds;
            }

            $lines = [];
            foreach ($r->json('utterances') ?? [] as $u) {
                $lines[] = 'Speaker ' . ($u['speaker'] ?? '?') . ': ' . trim($u['text'] ?? '');
            }
            $text = $lines ? implode("\n", $lines) : trim($r->json('text') ?? '');
            $seconds = $r->json('audio_duration');

            return ['text' => $text, 'seconds' => $seconds !== null ? (int) round($seconds) : null];
        } finally {
            // Remove the transcript and audio from AssemblyAI.
            try { $this->http()->delete(self::BASE . "/transcript/{$id}"); } catch (\Throwable) {}
        }
    }

    public function ping(): void
    {
        $res = $this->http()->timeout(15)->get(self::BASE . '/transcript', ['limit' => 1]);
        if (!$res->successful()) {
            throw new ScribeException('AssemblyAI rejected the API key (HTTP ' . $res->status() . ').');
        }
    }
}
