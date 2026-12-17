<?php

namespace App\Http\Controllers\Tenant;

use App\Clinical\Icd10Catalogue;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Typeahead for ICD-10 boxes: searches this centre's own code list, never an outside service. */
class Icd10SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u && ($u->hasPermission('patients.view') || $u->hasPermission('encounters.view')), 403);
        $q = mb_substr((string) $request->query('q', ''), 0, 80);
        return response()->json(['results' => Icd10Catalogue::search($q)], 200, ['Cache-Control' => 'private, no-store']);
    }
}
