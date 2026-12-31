<?php

namespace App\Http\Controllers\Platform;

use App\ClaimForms\ClaimFormException;
use App\ClaimForms\ClaimFormLibrary;
use App\Http\Controllers\Controller;
use App\Models\Platform\ClaimForm;
use App\Models\Platform\ClaimFormRevision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** Uploading claim form versions, and viewing their files and test prints (platform admins only). */
class ClaimFormFileController extends Controller
{
    public function upload(Request $request, int $form, ClaimFormLibrary $lib)
    {
        $f = ClaimForm::findOrFail($form);
        $request->validate([
            'file' => 'required|file|mimetypes:application/pdf|max:15360',
            'readable' => 'nullable|file|mimetypes:application/pdf|max:30720',
            'revision_label' => 'required|string|max:60',
            'revision_date' => 'nullable|date|before_or_equal:today',
            'change_note' => 'nullable|string|max:2000',
        ], [], ['file' => 'PDF', 'revision_label' => 'version name', 'revision_date' => 'revision date']);
        try {
            $r = $lib->addRevision($f, $request->file('file'), $request->file('readable'), $request->string('revision_label'),
                $request->input('revision_date'), $request->input('change_note'), $request->boolean('copy_layout'), Auth::guard('platform')->id());
        } catch (ClaimFormException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        if ($r['warning']) session()->flash('warning', $r['warning']);
        return response()->json(['revision_id' => $r['revision']->id, 'map_url' => route('platform.claim-forms.map', $r['revision']->id), 'warning' => $r['warning']]);
    }

    /** The original upload, or the readable copy the layout editor draws. */
    public function file(int $revision, string $which = 'original')
    {
        $r = ClaimFormRevision::with('form')->findOrFail($revision);
        $path = $which === 'fill' ? $r->fill_path : $r->original_path;
        abort_unless(Storage::disk('local')->exists($path), 404);
        $name = preg_replace('/[^A-Za-z0-9 ._-]/', '', $r->form->insurer . ' ' . $r->revision_label) . '.pdf';
        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $name . '"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function testPrint(int $revision, ClaimFormLibrary $lib)
    {
        $r = ClaimFormRevision::with('form')->findOrFail($revision);
        try {
            $pdf = $lib->testPrint($r);
        } catch (ClaimFormException $e) {
            abort(422, $e->getMessage());
        }
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Test print.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
