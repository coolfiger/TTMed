<?php

namespace App\Integrations\Scribe;

use Symfony\Component\Process\Process;

/**
 * Free, on-server transcription with whisper.cpp. Audio never leaves this server.
 * ffmpeg converts the browser recording to 16 kHz mono WAV, then whisper-cli writes a text
 * transcript. Commands run with argument arrays (no shell), using paths from platform config only.
 */
class LocalWhisperTranscriber implements Transcriber
{
    public function __construct(private array $cfg, private string $language = 'en') {}

    public static function available(): bool
    {
        $c = config('scribe.whisper');
        return !empty($c['binary']) && !empty($c['model']) && is_executable($c['binary']) && is_file($c['model'])
            && !empty($c['ffmpeg']) && is_executable($c['ffmpeg']);
    }

    public function transcribe(string $path, string $mime): array
    {
        if (!self::available()) throw new ScribeException('Local Whisper is not installed on this server.');
        $base = $path . '-' . bin2hex(random_bytes(4));
        $wav = $base . '.wav';
        $txt = $base . '.txt';

        try {
            $ff = new Process([$this->cfg['ffmpeg'], '-nostdin', '-loglevel', 'error', '-y', '-i', $path, '-ar', '16000', '-ac', '1', '-c:a', 'pcm_s16le', $wav]);
            $ff->setTimeout(300)->run();
            if (!$ff->isSuccessful() || !is_file($wav)) throw new ScribeException('Could not read the recording (audio conversion failed).');

            $seconds = (int) round(max(0, filesize($wav) - 44) / 32000); // 16 kHz × 16-bit mono

            $lang = substr($this->language, 0, 2);
            $wh = new Process([$this->cfg['binary'], '-m', $this->cfg['model'], '-f', $wav, '-l', $lang,
                '-t', (string) max(1, (int) $this->cfg['threads']), '-otxt', '-of', $base, '-np']);
            $wh->setTimeout(max(60, (int) $this->cfg['timeout']))->run();
            if (!$wh->isSuccessful() || !is_file($txt)) throw new ScribeException('Local transcription failed.');

            $text = trim(preg_replace('/[ \t]+/', ' ', file_get_contents($txt)));
            return ['text' => $text, 'seconds' => $seconds];
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            throw new ScribeException('Local transcription took too long. Try a shorter recording or a smaller model.');
        } finally {
            @unlink($wav);
            @unlink($txt);
        }
    }

    public function ping(): void
    {
        if (!self::available()) throw new ScribeException('Local Whisper is not installed on this server (set WHISPER_BIN and WHISPER_MODEL).');
    }
}
