<?php

namespace App\Http\Controllers\Tenant;

use App\Documents\PhoneCaptureService;
use App\Http\Controllers\Controller;
use App\Models\Tenant\DocumentCategory;
use Illuminate\Http\Request;
use RuntimeException;

/** The page a phone opens from a patient's QR code. No login: the unguessable, short-lived token is the key. */
class PhoneCaptureController extends Controller
{
    private const HEADERS = ['Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store'];

    public function __construct(private PhoneCaptureService $capture) {}

    public function show(string $token)
    {
        $s = $this->capture->find($token);
        if (!$s) return response()->view('phone-capture-ended', [], 410)->withHeaders(self::HEADERS);

        return response()->view('phone-capture', [
            'token'      => $token,
            'patient'    => $s->patient->first_name . ' ' . mb_substr($s->patient->last_name, 0, 1) . '.',
            'number'     => $s->patient->patient_number,
            'expiresAt'  => $s->expires_at,
            'categories' => DocumentCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
            'maxFiles'   => PhoneCaptureService::MAX_FILES,
            'count'      => $s->uploads_count,
        ])->withHeaders(self::HEADERS);
    }

    public function upload(Request $request, string $token)
    {
        $s = $this->capture->find($token);
        if (!$s) return response()->json(['message' => 'This link has ended. Ask reception for a new QR code.'], 410);

        $request->validate([
            'file'        => 'required|file|max:20480|mimetypes:image/jpeg,image/png,image/webp,application/pdf',
            'category_id' => 'nullable|integer',
            'title'       => 'nullable|string|max:250',
        ], ['file.mimetypes' => 'Only photos (JPG, PNG) and PDFs can be added.', 'file.max' => 'Each file must be under 20 MB.']);

        try {
            $doc = $this->capture->add($s, $request->file('file'), $request->integer('category_id') ?: null, $request->input('title'));
        } catch (RuntimeException|\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['title' => $doc->title, 'count' => $s->fresh()->uploads_count], 201)->withHeaders(self::HEADERS);
    }

    public function finish(string $token)
    {
        if ($s = $this->capture->find($token)) $this->capture->end($s, 'phone');
        return response()->view('phone-capture-ended', ['finished' => true])->withHeaders(self::HEADERS);
    }
}
