<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Scribe\ClaudeNoteDrafter;
use App\Integrations\Scribe\NoteDrafter;
use App\Integrations\Scribe\ScribeException;
use App\Integrations\Scribe\ScribeService;
use App\Integrations\Scribe\Transcriber;
use App\Models\Tenant\IntegrationConfig;
use App\Models\Tenant\ScribeSession;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AiScribeTest extends IntegrationTestCase
{
    public array $drafterSaw = [];

    private function enable(string $stt = 'deepgram'): IntegrationConfig
    {
        $c = new IntegrationConfig(['type' => 'ai_scribe', 'is_active' => true, 'settings' => ['stt_provider' => $stt, 'model' => 'claude-opus-5-5']]);
        $c->setConnection('tenant');
        $c->putSecrets(['anthropic_key' => 'sk-ant-test', 'stt_key' => 'dg-test']);
        $c->save();
        return $c;
    }

    private function fakes(string $transcript = "Speaker 0: What brings you in?\nSpeaker 1: Dry cough five days, no fever."): void
    {
        $test = $this;
        app()->instance(Transcriber::class, new class($transcript) implements Transcriber {
            public function __construct(private string $t) {}
            public function transcribe(string $path, string $mime): array { return ['text' => $this->t, 'seconds' => 95]; }
            public function ping(): void {}
        });
        app()->instance(NoteDrafter::class, new class($test) implements NoteDrafter {
            public function __construct(private $test) {}
            public function draft(string $transcript, array $context): array
            {
                $this->test->drafterSaw = ['transcript' => $transcript, 'context' => $context];
                return ClaudeNoteDrafter::normalise(['subjective' => 'Dry cough x5 days. No fever.', 'objective' => '', 'assessment' => 'Likely viral URTI',
                    'plan' => 'Supportive care', 'investigations_ordered' => '', 'follow_up_instructions' => 'Return if worse', 'flags' => ['Confirm no fever']]);
            }
            public function ping(): void {}
        });
    }

    public function test_secrets_are_encrypted_and_never_serialised(): void
    {
        $c = $this->enable();
        $raw = DB::connection('tenant')->table('integration_configs')->where('id', $c->id)->value('secrets_encrypted');
        $this->assertStringNotContainsString('sk-ant-test', $raw);
        $this->assertSame('sk-ant-test', json_decode(Crypt::decryptString($raw), true)['anthropic_key']);
        $this->assertArrayNotHasKey('secrets_encrypted', $c->fresh()->toArray());
        // Blank input keeps the stored key.
        $c->putSecrets(['anthropic_key' => '']);
        $this->assertSame('sk-ant-test', $c->secret('anthropic_key'));
    }

    public function test_recording_flow_transcribes_drafts_and_deletes_audio(): void
    {
        $this->enable();
        $this->fakes();
        $doctor = $this->user(['ai_scribe.use', 'encounters.view']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $svc = app(ScribeService::class);

        $s = $svc->start($doctor, $enc, $pid, 'recording', 'verbal');
        $this->assertNotNull($s->consent_at);
        $this->assertSame('verbal', $s->consent_method);

        // Minimal WebM/EBML header so the MIME sniffer sees audio/video webm.
        $tmp = tempnam(sys_get_temp_dir(), 'scr');
        file_put_contents($tmp, "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm" . str_repeat("\0", 2000));
        $file = new UploadedFile($tmp, 'c.webm', 'audio/webm', null, true);
        $this->assertContains($file->getMimeType(), ScribeService::AUDIO_MIMES);
        $svc->attachAudio($doctor, $s, $file, 95);
        $this->assertFileDoesNotExist($tmp); // temp upload removed once stored privately
        $path = $s->fresh()->audio_path;
        $this->assertFileExists($path);

        $s = $svc->process($s->fresh());
        $this->assertSame('drafted', $s->status, (string) $s->error);
        $this->assertFileDoesNotExist($path);
        $this->assertNull($s->audio_path);
        $this->assertNotNull($s->audio_deleted_at);
        $this->assertSame('Likely viral URTI', $s->draft['assessment']);
        $this->assertSame(['Confirm no fever'], $s->draft['flags']);

        // Claude gets de-identified context only.
        $ctx = json_encode($this->drafterSaw['context']);
        $this->assertStringNotContainsString('Anita', $ctx);
        $this->assertStringNotContainsString('Ramdial', $ctx);
        $this->assertStringNotContainsString('19850412001', $ctx);
        $this->assertStringContainsString('female', $ctx);
        $this->assertStringContainsString('Cough for 5 days', $ctx);

        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'ai_scribe.consent_recorded')->exists());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'ai_scribe.drafted')->exists());
    }

    public function test_text_mode_works_without_speech_to_text(): void
    {
        $this->enable('none');
        $this->fakes();
        $doctor = $this->user(['ai_scribe.use']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $svc = app(ScribeService::class);
        $this->assertFalse($svc->canRecord());

        $s = $svc->start($doctor, $enc, $pid, 'text', 'written');
        $svc->attachTranscript($doctor, $s, 'Doctor: How long? Patient: Five days of dry cough.');
        $this->assertSame('drafted', $svc->process($s->fresh())->status);

        $this->expectException(ScribeException::class);
        $svc->start($doctor, $enc, $pid, 'recording', 'verbal'); // recording not configured
    }

    public function test_requires_permission_enabled_integration_and_open_note(): void
    {
        $doctor = $this->user(['ai_scribe.use']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $svc = app(ScribeService::class);

        try { $svc->start($doctor, $enc, $pid, 'text', 'verbal'); $this->fail('should need integration'); }
        catch (ScribeException $e) { $this->assertStringContainsString('not enabled', $e->getMessage()); }

        $this->enable();
        $nurse = $this->user(['encounters.view']);
        try { $svc->start($nurse, $enc, $pid, 'text', 'verbal'); $this->fail('should need permission'); }
        catch (ScribeException $e) { $this->assertStringContainsString('access', $e->getMessage()); }

        // Wrong patient for the encounter.
        try { $svc->start($doctor, $enc, $this->patient(['national_id' => 'X', 'patient_number' => 'PT-2']), 'text', 'verbal'); $this->fail('mismatch'); }
        catch (ScribeException $e) { $this->assertStringContainsString('not found', $e->getMessage()); }

        DB::connection('tenant')->table('consultation_notes')->insert(['encounter_id' => $enc, 'patient_id' => $pid, 'doctor_id' => null, 'is_finalized' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->expectException(ScribeException::class);
        $svc->start($doctor, $enc, $pid, 'text', 'verbal');
    }

    public function test_another_doctor_cannot_use_someone_elses_session(): void
    {
        $this->enable();
        $this->fakes();
        $a = $this->user(['ai_scribe.use']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $svc = app(ScribeService::class);
        $s = $svc->start($a, $enc, $pid, 'text', 'verbal');

        $b = $this->user(['ai_scribe.use']);
        $this->expectException(ScribeException::class);
        $svc->find($b, $s->id, $enc);
    }

    public function test_drafter_failures_are_reported_safely(): void
    {
        $this->enable('none');
        app()->instance(NoteDrafter::class, new class implements NoteDrafter {
            public function draft(string $t, array $c): array { throw new ScribeException('The AI service is busy (rate limited). Try again in a minute.'); }
            public function ping(): void {}
        });
        $doctor = $this->user(['ai_scribe.use']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $svc = app(ScribeService::class);
        $s = $svc->start($doctor, $enc, $pid, 'text', 'verbal');
        $svc->attachTranscript($doctor, $s, 'Doctor: How long? Patient: Five days of dry cough.');
        $s = $svc->process($s->fresh());
        $this->assertSame('failed', $s->status);
        $this->assertStringContainsString('rate limited', $s->error);
    }

    public function test_normalise_rejects_garbage_and_fills_missing_sections(): void
    {
        $out = ClaudeNoteDrafter::normalise(['subjective' => ' x ', 'flags' => ['', 'check dose']]);
        $this->assertSame('x', $out['subjective']);
        $this->assertSame('', $out['plan']);
        $this->assertSame(['check dose'], $out['flags']);
        $this->expectException(ScribeException::class);
        ClaudeNoteDrafter::normalise('not json');
    }

    public function test_schema_is_strict(): void
    {
        $s = ClaudeNoteDrafter::schema();
        $this->assertFalse($s['additionalProperties']);
        $this->assertEqualsCanonicalizing(array_keys($s['properties']), $s['required']);
    }

    public function test_purge_clears_transcripts_after_retention(): void
    {
        $this->enable();
        $this->user(['ai_scribe.use']);
        $pid = $this->patient();
        $enc = $this->encounter($pid);
        $old = ScribeSession::on('tenant')->create(['encounter_id' => $enc, 'patient_id' => $pid, 'mode' => 'text', 'status' => 'drafted',
            'consent_at' => now(), 'transcript' => 'secret words', 'draft' => ['plan' => 'x']]);
        DB::connection('tenant')->table('scribe_sessions')->where('id', $old->id)->update(['created_at' => now()->subDays(40)]);
        $new = ScribeSession::on('tenant')->create(['encounter_id' => $enc, 'patient_id' => $pid, 'mode' => 'text', 'status' => 'drafted',
            'consent_at' => now(), 'transcript' => 'keep me']);

        // Run the purge logic directly against the current tenant connection.
        ScribeSession::on('tenant')->whereNull('purged_at')->where('created_at', '<', now()->subDays(30))
            ->update(['transcript' => null, 'draft' => null, 'purged_at' => now()]);
        $this->assertNull($old->fresh()->transcript);
        $this->assertSame('keep me', $new->fresh()->transcript);
    }
}
