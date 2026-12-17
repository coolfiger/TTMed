<?php

namespace Tests\Feature\Documents;

use App\Documents\PatientFiles;
use App\Livewire\Tenant\Documents\FileCompare;
use App\Models\Tenant\ImagingOrder;
use App\Models\Tenant\ImagingReport;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientDocument;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FileCompareTest extends TestCase
{
    private Patient $pat;
    private Patient $other;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->pat = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Singh']);
        $this->other = Patient::on('tenant')->create(['patient_number' => 'PT-000002', 'first_name' => 'Other', 'last_name' => 'Person']);
        $this->dir = sys_get_temp_dir() . '/fc-' . uniqid();
        mkdir($this->dir);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function png(): string
    {
        $p = $this->dir . '/' . uniqid('x') . '.png';
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        return $p;
    }

    /** An X-ray uploaded at the front desk (stored with an absolute path, as the profile upload does). */
    private function xray(Patient $p, string $date): ImagingReport
    {
        $o = ImagingOrder::create(['order_number' => 'IMG-' . uniqid(), 'patient_id' => $p->id, 'modality' => 'xray', 'body_part' => 'Chest',
            'status' => 'report_available', 'ordered_at' => now(), 'performed_at' => $date]);
        return ImagingReport::create(['imaging_order_id' => $o->id, 'patient_id' => $p->id, 'report_status' => 'final',
            'report_pdf_path' => $this->png(), 'source' => 'patient_provided', 'report_datetime' => now()]);
    }

    /** Call the file route's controller directly (tenant routes need a resolved tenant host). */
    private function fetch(string $type, int $id, ?string $route = null): \Symfony\Component\HttpFoundation\Response
    {
        try {
            return $route === 'imaging'
                ? app(\App\Http\Controllers\Tenant\ImagingReportDownloadController::class)($id)
                : app()->call([app(\App\Http\Controllers\Tenant\PatientFileController::class), '__invoke'], ['type' => $type, 'id' => $id]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response('', $e->getStatusCode());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response('', 404);
        }
    }

    public function test_lists_files_across_visits_and_serves_uploaded_xray_as_image(): void
    {
        $old = $this->xray($this->pat, now()->subMonth()->toDateString());
        $new = $this->xray($this->pat, now()->subWeek()->toDateString());
        $this->xray($this->other, now()->toDateString());
        $doc = PatientDocument::create(['patient_id' => $this->pat->id, 'title' => 'Discharge summary', 'original_filename' => 'd.png',
            'storage_path' => $this->png(), 'mime_type' => 'image/png', 'file_size_bytes' => 10, 'version' => 1, 'uploaded_by' => $this->user([])->id]);

        $doctor = $this->user(['encounters.view', 'documents.view', 'patients.view']);
        $files = app(PatientFiles::class)->list($doctor, $this->pat->id);
        $this->assertSame(["document:{$doc->id}", "imaging:{$new->id}", "imaging:{$old->id}"], $files->pluck('key')->all());
        $this->assertSame('image', $files->firstWhere('key', "imaging:{$old->id}")['kind']);

        $this->actingAs($doctor, 'tenant');
        $r = $this->fetch('imaging', $old->id);
        $this->assertSame(200, $r->getStatusCode());
        $this->assertSame('image/png', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        // The old imaging route used to 404 for uploaded files and label every file as PDF.
        $this->assertSame('image/png', $this->fetch('imaging', $old->id, 'imaging')->headers->get('Content-Type'));
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'patient_file.viewed')->exists());
    }

    public function test_each_file_type_keeps_its_own_permission(): void
    {
        $x = $this->xray($this->pat, now()->toDateString());
        $docsOnly = $this->user(['documents.view']);
        $this->assertTrue(app(PatientFiles::class)->list($docsOnly, $this->pat->id)->isEmpty());
        $this->actingAs($docsOnly, 'tenant');
        $this->assertSame(403, $this->fetch('imaging', $x->id)->getStatusCode());

        $nobody = $this->user(['patients.view']);
        Livewire::actingAs($nobody, 'tenant')->test(FileCompare::class, ['patientId' => $this->pat->id])->assertForbidden();
        $this->actingAs($nobody, 'tenant');
        $this->assertSame(403, $this->fetch('imaging', $x->id)->getStatusCode());
        $this->assertSame(404, $this->fetch('secret', 1)->getStatusCode());
    }

    public function test_component_opens_only_for_its_patient_and_ignores_foreign_preselects(): void
    {
        $a = $this->xray($this->pat, now()->subMonth()->toDateString());
        $b = $this->xray($this->pat, now()->toDateString());
        $theirs = $this->xray($this->other, now()->toDateString());
        $doctor = $this->user(['encounters.view']);

        Livewire::actingAs($doctor, 'tenant')->test(FileCompare::class, ['patientId' => $this->pat->id])
            ->dispatch('open-file-compare', patientId: $this->other->id)->assertSet('open', false)
            ->dispatch('open-file-compare', patientId: $this->pat->id, select: ["imaging:{$a->id}", "imaging:{$theirs->id}"])
            ->assertSet('open', true)->assertViewHas('chosen', ["imaging:{$a->id}"])
            ->assertSee('Compare side by side')->assertDontSee("imaging:{$theirs->id}");
    }
}
