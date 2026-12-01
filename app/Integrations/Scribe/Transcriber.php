<?php

namespace App\Integrations\Scribe;

interface Transcriber
{
    /**
     * Turn an audio file into a speaker-labelled transcript.
     *
     * @return array{text: string, seconds: ?int}
     */
    public function transcribe(string $path, string $mime): array;

    /** Cheap authenticated call used by "Test connection". Throws on failure. */
    public function ping(): void;
}
