<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Inventory\InventoryImporter;

class InventoryTemplateController extends Controller
{
    public function __invoke(string $kind)
    {
        abort_unless(in_array($kind, ['items', 'stock'], true), 404);
        return response(InventoryImporter::template($kind), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventory-' . $kind . '-template.csv"',
        ]);
    }
}
