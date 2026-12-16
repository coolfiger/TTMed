<?php

namespace Tests\Feature\Patients;

use App\Documents\PhoneCaptureService;
use App\Http\Controllers\Tenant\PhoneCaptureController;
use App\Livewire\Tenant\Documents\PhoneCapture;
use App\Models\Tenant\DocumentCaptureSession;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientDocument;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Integrations\IntegrationTestCase;

class PhoneCaptureTest extends IntegrationTestCase
{
    private User $rec;
    private Patient $ravi;
    private Patient $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rec = $this->user(['patients.view', 'documents.view', 'documents.upload']);
        $this->ravi = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Moonilal']);
        $this->other = Patient::on('tenant')->create(['patient_number' => 'PT-000002', 'first_name' => 'Asha', 'last_name' => 'Persad']);
    }

    private function svc(): PhoneCaptureService { return app(PhoneCaptureService::class); }
    private function ctl(): PhoneCaptureController { return app(PhoneCaptureController::class); }

    private function photo(int $w = 3000, int $h = 2000): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        ob_start(); imagejpeg($img); $jpeg = ob_get_clean();
        // Add an EXIF block with a fake GPS marker after the JPEG start marker.
        $exif = "Exif\0\0" . str_repeat('GPSLatitude', 4);
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'ph');
        file_put_contents($path, $jpeg);
        return new UploadedFile($path, 'IMG_0001.jpg', 'image/jpeg', null, true);
    }

    private function send(string $token, array $data, UploadedFile $file)
    {
        $req = Request::create("/capture/$token/upload", 'POST', $data, [], ['file' => $file]);
        $req->headers->set('Accept', 'application/json');
        app()->instance('request', $req);
        return $this->ctl()->upload($req, $token);
    }

    public function test_session_is_bound_to_one_patient_and_token_is_stored_only_as_a_hash(): void
    {
        [$s, $token] = $this->svc()->start($this->rec, $this->ravi);
        $this->assertSame(48, strlen($token));
        $this->assertSame(0, DB::connection('tenant')->table('document_capture_sessions')->where('token_hash', $token)->count());
        $this->assertSame($s->id, $this->svc()->find($token)->id);
        $this->assertNull($this->svc()->find(str_repeat('a', 48)));

        $res = $this->ctl()->show($token);
        $html = $res->getContent();
        $this->assertStringContainsString('Ravi M.', $html);
        $this->assertStringNotContainsString('Moonilal', $html);
        $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));
    }

    public function test_photos_land_on_that_patient_cleaned_resized_and_counted(): void
    {
        [$s, $token] = $this->svc()->start($this->rec, $this->ravi);
        $cat = DB::connection('tenant')->table('document_categories')->insertGetId(['name' => 'Imaging Results', 'code' => 'imaging', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $r1 = $this->send($token, ['category_id' => $cat, 'title' => 'Chest X-ray'], $this->photo());
        $r2 = $this->send($token, ['category_id' => $cat], $this->photo(800, 1200));
        $this->assertSame(201, $r1->getStatusCode());
        $this->assertSame(2, $r2->getData()->count);

        $docs = PatientDocument::on('tenant')->orderBy('id')->get();
        $this->assertCount(2, $docs);
        $this->assertTrue($docs->every(fn ($d) => $d->patient_id === $this->ravi->id && $d->capture_session_id === $s->id && $d->uploaded_by === $this->rec->id));
        $this->assertSame('Chest X-ray', $docs[0]->title);
        $this->assertStringStartsWith('Imaging Results · ', $docs[1]->title);
        $this->assertSame('image/jpeg', $docs[0]->mime_type);

        $bytes = file_get_contents($docs[0]->storage_path);
        $this->assertStringNotContainsString('GPSLatitude', $bytes);
        $this->assertSame([2400, 1600], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertSame(2, DB::connection('tenant')->table('audit_logs')->where('action', 'document.uploaded_by_phone')->count());
        $this->assertSame(0, PatientDocument::on('tenant')->where('patient_id', $this->other->id)->count());
    }

    public function test_pdfs_are_accepted_and_other_files_rejected(): void
    {
        [, $token] = $this->svc()->start($this->rec, $this->ravi);
        $pdf = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->assertSame(201, $this->send($token, [], new UploadedFile($pdf, 'referral.pdf', 'application/pdf', null, true))->getStatusCode());
        $this->assertSame('application/pdf', PatientDocument::on('tenant')->first()->mime_type);

        $txt = tempnam(sys_get_temp_dir(), 'txt'); file_put_contents($txt, '<?php echo 1;');
        $this->expectException(ValidationException::class);
        $this->send($token, [], new UploadedFile($txt, 'x.jpg', 'image/jpeg', null, true));
    }

    public function test_ended_expired_and_replaced_links_stop_working(): void
    {
        [$s, $token] = $this->svc()->start($this->rec, $this->ravi);
        [, $token2] = $this->svc()->start($this->rec, $this->ravi);        // new QR replaces the old one
        $this->assertNull($this->svc()->find($token));
        $this->assertSame(410, $this->send($token, [], $this->photo(100, 100))->getStatusCode());

        $this->ctl()->finish($token2);
        $this->assertNull($this->svc()->find($token2));
        $this->assertSame(410, $this->ctl()->show($token2)->getStatusCode());

        [$s3, $token3] = $this->svc()->start($this->rec, $this->other);
        $s3->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->assertNull($this->svc()->find($token3));

        [, $token4] = $this->svc()->start($this->rec, $this->other);
        $this->rec->forceFill(['is_active' => false])->save();               // staff member deactivated
        $this->assertNull($this->svc()->find($token4));
        $this->assertSame(0, PatientDocument::on('tenant')->count());
    }

    public function test_file_limit_per_session(): void
    {
        [$s, $token] = $this->svc()->start($this->rec, $this->ravi);
        $s->forceFill(['uploads_count' => PhoneCaptureService::MAX_FILES])->save();
        $res = $this->send($token, [], $this->photo(100, 100));
        $this->assertSame(422, $res->getStatusCode());
        $this->assertStringContainsString('reached', $res->getData()->message);
    }

    public function test_only_staff_who_can_upload_documents_can_make_a_qr(): void
    {
        $viewer = $this->user(['patients.view', 'documents.view']);
        $this->expectException(\RuntimeException::class);
        $this->svc()->start($viewer, $this->ravi);
    }

    public function test_desk_panel_shows_the_qr_and_lists_arrivals(): void
    {
        $c = Livewire::test(PhoneCapture::class, ['patientId' => $this->ravi->id])
            ->call('start')->assertSee('Scan with a phone camera')->assertSee('Waiting for the first photo');
        $s = DocumentCaptureSession::first();
        $token = null;
        // The panel holds no token; add a file through the service directly.
        $this->svc()->add($s, $this->photo(200, 200), null, 'Lab sheet');
        $c->call('$refresh')->assertSee('Lab sheet')->assertDispatched('documents-added');
        $c->call('finish');
        $this->assertNotNull($s->fresh()->ended_at);

        $viewer = $this->user(['patients.view', 'documents.view']);
        Livewire::test(PhoneCapture::class, ['patientId' => $this->ravi->id])
            ->assertDontSee('Add with phone')->call('start')->assertForbidden();
    }
}
