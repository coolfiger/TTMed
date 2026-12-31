<?php

namespace App\Http\Controllers\Api\V1;

use App\Api\OpenApi;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** The developer guide and the OpenAPI file. Public: they describe the API and contain no data. */
class DocsController extends Controller
{
    public function docs(Request $request)
    {
        $base = $request->getSchemeAndHttpHost() . '/api/v1';
        return response()->view('api.docs', ['base' => $base, 'spec' => OpenApi::spec($base),
            'centre' => app(\App\Branding\Branding::class)->centreName()])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'public, max-age=300');
    }

    public function openapi(Request $request)
    {
        return response()->json(OpenApi::spec($request->getSchemeAndHttpHost() . '/api/v1'), 200,
            ['Cache-Control' => 'public, max-age=300', 'Access-Control-Allow-Origin' => '*', 'Content-Disposition' => 'inline; filename="ttmed-openapi.json"'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
