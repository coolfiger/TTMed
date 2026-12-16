<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Patient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** Streams a patient photo from private storage to signed-in staff who can view patients. */
class PatientPhotoController extends Controller
{
    public function __invoke(int $id)
    {
        $user = Auth::guard('tenant')->user();
        abort_unless($user && $user->hasPermission('patients.view'), 403);

        $path = Patient::on('tenant')->whereKey($id)->value('photo_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type'           => 'image/jpeg',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
