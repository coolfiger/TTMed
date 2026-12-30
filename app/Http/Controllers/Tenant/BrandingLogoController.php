<?php

namespace App\Http\Controllers\Tenant;

use App\Branding\Branding;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * Serves the current centre's logo copies. Public within the centre because the login page
 * needs it; it is only ever the centre's own logo, never patient data, and the path is fixed
 * by the centre resolved from the domain, so no request can reach another centre's files.
 */
class BrandingLogoController extends Controller
{
    public function __invoke(string $type, Branding $branding)
    {
        abort_unless(isset(Branding::VARIANTS[$type]) && $branding->active(), 404);
        $path = $branding->path($type);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            // URLs carry ?v=<upload time>, so a new logo is a new URL and shows at once.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
