<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Evidence\EvidenceException;
use App\Integrations\Evidence\EvidenceService;
use App\Integrations\Evidence\EvidenceSummarizer;
use App\Integrations\Modules;
use App\Integrations\Scribe\LocalWhisperTranscriber;
use App\Integrations\Scribe\ScribeException;
use App\Integrations\Scribe\ScribeService;
use App\Models\Tenant\IntegrationConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ModulesAndEvidenceTest extends IntegrationTestCase
{
    public function test_modules_default_off_and_toggle(): void
    {
        $this->user(['settings.manage']);
        foreach (Modules::states() as $key => $on) $this->assertFalse($on, $key);

        Modules::set('evidence_search', true);
        $this->assertTrue(Modules::enabled('evidence_search'));
        Modules::set('evidence_search', false);
        $this->assertFalse(Modules::enabled('evidence_search'));
        $this->assertFalse(Modules::enabled('not_a_module'));
    }

    public function test_blockers(): void
    {
        $this->user(['settings.manage']);
        $this->assertNotNull(Modules::blocker('ai_scribe'));      // no Claude key
        $this->assertNotNull(Modules::blocker('lab_lis'));        // not set up
        $this->assertNull(Modules::blocker('evidence_search'));
        $this->assertNull(Modules::blocker('emr_import'));

        $c = new IntegrationConfig(['type' => 'ai_scribe', 'is_active' => false]);
        $c->setConnection('tenant');
        $c->putSecrets(['anthropic_key' => 'sk-ant-x']);
        $c->save();
        $this->assertNull(Modules::blocker('ai_scribe'));
        $this->assertSame('sk-ant-x', Modules::anthropicKey());
    }

    public function test_scribe_is_unavailable_when_module_off_even_with_keys(): void
    {
        $doctor = $this->user(['ai_scribe.use']);
        $c = new IntegrationConfig(['type' => 'ai_scribe', 'is_active' => false, 'settings' => ['stt_provider' => 'none']]);
        $c->setConnection('tenant');
        $c->putSecrets(['anthropic_key' => 'sk-ant-x']);
        $c->save();
        $pid = $this->patient();
        $this->assertFalse(app(ScribeService::class)->enabledFor($doctor));
        $this->expectException(ScribeException::class);
        app(ScribeService::class)->start($doctor, $this->encounter($pid), $pid, 'text', 'verbal');
    }

    public function test_scrub_removes_patient_identifiers(): void
    {
        $this->user([]);
        $pid = $this->patient(['email' => 'anita.r@example.com']);
        $svc = app(EvidenceService::class);
        $out = $svc->scrub('Anita Ramdial (19850412001, 868-555-1234, anita.r@example.com) has resistant hypertension', $pid);
        foreach (['Anita', 'Ramdial', '19850412001', '555-1234', 'anita.r@'] as $bad) $this->assertStringNotContainsString($bad, $out);
        $this->assertStringContainsString('resistant hypertension', $out);
        $this->assertSame('resistant hypertension metformin', $svc->searchTerms('[removed] 51-year-old female with resistant hypertension on metformin. Question:'));
    }

    private function pubmedFake(): void
    {
        $xml = '<?xml version="1.0"?><PubmedArticleSet><PubmedArticle><MedlineCitation><PMID>111</PMID><Article>'
            . '<Journal><Title>The Lancet</Title><ISOAbbreviation>Lancet</ISOAbbreviation><JournalIssue><PubDate><Year>2023</Year></PubDate></JournalIssue></Journal>'
            . '<ArticleTitle>Spironolactone for <i>resistant</i> hypertension</ArticleTitle>'
            . '<Abstract><AbstractText Label="RESULTS">BP fell by 8 mmHg.</AbstractText></Abstract>'
            . '<PublicationTypeList><PublicationType>Randomized Controlled Trial</PublicationType></PublicationTypeList>'
            . '</Article></MedlineCitation></PubmedArticle></PubmedArticleSet>';
        Http::fake([
            'eutils.ncbi.nlm.nih.gov/entrez/eutils/esearch.fcgi*' => Http::response(['esearchresult' => ['idlist' => ['111']]]),
            'eutils.ncbi.nlm.nih.gov/entrez/eutils/efetch.fcgi*' => Http::response($xml, 200, ['Content-Type' => 'text/xml']),
        ]);
    }

    public function test_evidence_search_lists_papers_and_summarises_without_leaking_identifiers(): void
    {
        $this->user([]);
        $pid = $this->patient();
        Modules::set('evidence_search', true);
        $this->pubmedFake();
        $seen = new \ArrayObject();
        app()->instance(EvidenceSummarizer::class, new class($seen) implements EvidenceSummarizer {
            public function __construct(private \ArrayObject $seen) {}
            public function summarize(string $q, array $papers): string { $this->seen['q'] = $q; return 'Spironolactone lowers BP [PMID:111].'; }
        });

        $r = app(EvidenceService::class)->ask('Anita Ramdial: add-on drug for resistant hypertension?', $pid, null);
        $this->assertCount(1, $r['papers']);
        $this->assertSame('Spironolactone for resistant hypertension', $r['papers'][0]['title']);
        $this->assertSame(['Randomized Controlled Trial'], $r['papers'][0]['types']);
        $this->assertSame('Spironolactone lowers BP [PMID:111].', $r['summary']);
        $this->assertStringNotContainsString('Anita', $seen['q']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'tool=ttmed') && !str_contains(urldecode($req->url()), 'Anita') && !str_contains($req->url(), 'email'));
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'evidence.searched')->exists());
    }

    public function test_evidence_search_works_without_claude_and_refuses_when_off(): void
    {
        $this->user([]);
        $this->pubmedFake();
        $row = Modules::set('evidence_search', true);
        $row->settings = ['summarize' => true];
        $row->save();
        $r = app(EvidenceService::class)->ask('resistant hypertension add-on therapy', null, null);
        $this->assertCount(1, $r['papers']);
        $this->assertNull($r['summary']); // no Claude key: list only

        Modules::set('evidence_search', false);
        $this->expectException(EvidenceException::class);
        app(EvidenceService::class)->ask('resistant hypertension', null, null);
    }

    public function test_local_whisper_runs_configured_binaries_and_cleans_up(): void
    {
        $dir = $this->storage . '/bin';
        mkdir($dir, 0777, true);
        // Fake ffmpeg: copy input to the output path (last argument).
        file_put_contents("$dir/ffmpeg", "#!/bin/sh\nfor a; do last=\"\$a\"; done\nhead -c 32044 /dev/zero > \"\$last\"\n");
        // Fake whisper-cli: write "<-of>.txt".
        file_put_contents("$dir/whisper", "#!/bin/sh\nwhile [ \$# -gt 0 ]; do if [ \"\$1\" = \"-of\" ]; then out=\"\$2\"; fi; shift; done\necho ' Doctor: how long?  Patient: five days.' > \"\$out.txt\"\n");
        chmod("$dir/ffmpeg", 0755);
        chmod("$dir/whisper", 0755);
        file_put_contents("$dir/model.bin", 'm');
        config(['scribe.whisper' => ['binary' => "$dir/whisper", 'model' => "$dir/model.bin", 'ffmpeg' => "$dir/ffmpeg", 'threads' => 2, 'timeout' => 60]]);

        $this->assertTrue(LocalWhisperTranscriber::available());
        $audio = "$dir/rec.audio";
        file_put_contents($audio, 'webm');
        $r = (new LocalWhisperTranscriber(config('scribe.whisper')))->transcribe($audio, 'audio/webm');
        $this->assertSame('Doctor: how long? Patient: five days.', $r['text']);
        $this->assertSame(1, $r['seconds']);
        $this->assertCount(0, glob("$dir/rec.audio-*")); // temp wav/txt removed

        config(['scribe.whisper.binary' => null]);
        $this->assertFalse(LocalWhisperTranscriber::available());
    }

    public function test_nightly_sync_skips_kinds_whose_module_is_off(): void
    {
        $this->user([]);
        $s = new \App\Models\Tenant\ExternalRecordSource(['kind' => 'emr', 'name' => 'X', 'format' => 'hl7_v2', 'transport' => 'inbox', 'is_active' => true, 'nightly_sync' => true]);
        $s->setConnection('tenant');
        $s->save();
        $kinds = array_values(array_filter(['emr', 'ehr'], fn ($k) => Modules::enabled($k . '_import')));
        $this->assertSame([], $kinds);
        Modules::set('emr_import', true);
        $kinds = array_values(array_filter(['emr', 'ehr'], fn ($k) => Modules::enabled($k . '_import')));
        $this->assertSame(['emr'], $kinds);
    }
}
