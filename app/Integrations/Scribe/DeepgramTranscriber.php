<?php

namespace App\Integrations\Scribe;

use Illuminate\Support\Facades\Http;

/**
 * Deepgram pre-recorded transcription (Nova-3 Medical by default).
 * Audio is streamed in the request body; nothing is stored at Deepgram beyond their
 * standard processing unless the account opts in.
 */
class DeepgramTranscriber implements Transcriber
{
    public const BASE = 'https://api.deepgram.com/v1';

    public function __construct(private string $apiKey, private string $model = 'nova-3-medical', private string $language = 'en') {}

    public function transcribe(string $path, string $mime): array
    {
        $res = Http::withHeaders(['Authorization' => 'Token ' . $this->apiKey])
            ->timeout(300)
            ->withBody(fopen($path, 'r'), $mime ?: 'audio/webm')
            ->post(self::BASE . '/listen?' . http_build_query([
                'model' => $this->model, 'language' => $this->language,
                'smart_format' => 'true', 'punctuate' => 'true', 'diarize' => 'true', 'paragraphs' => 'true',
            ]));

        if (!$res->successful()) {
            throw new ScribeException('Transcription failed (Deepgram HTTP ' . $res->status() . ').');
        }

        $alt = $res->json('results.channels.0.alternatives.0') ?? [];
        $text = trim($alt['paragraphs']['transcript'] ?? $alt['transcript'] ?? '');
        $seconds = $res->json('metadata.duration');

        return ['text' => $text, 'seconds' => $seconds !== null ? (int) round($seconds) : null];
    }

    public function ping(): void
    {
        $res = Http::withHeaders(['Authorization' => 'Token ' . $this->apiKey])->timeout(15)->get(self::BASE . '/projects');
        if (!$res->successful()) {
            throw new ScribeException('Deepgram rejected the API key (HTTP ' . $res->status() . ').');
        }
    }
}
