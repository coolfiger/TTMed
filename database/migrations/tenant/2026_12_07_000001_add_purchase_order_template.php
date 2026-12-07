<?php

use App\Support\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the built-in "Purchase Order" document template so it appears under
 * Settings → Document Templates and can be edited like the others.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('tenant');
        $exists = $db->table('document_templates')->where('type', 'purchase_order')->whereNull('branch_id')->where('is_default', true)->exists();
        if ($exists) {
            return;
        }

        $db->table('document_templates')->insert([
            'name' => 'Default Purchase Order', 'type' => 'purchase_order', 'branch_id' => null,
            'is_default' => true, 'is_active' => true, 'primary_color' => '#1e40af', 'font_family' => 'DejaVu Sans',
            'body_html' => DefaultTemplates::forType('purchase_order'), 'gjs_data' => null,
            'watermark_enabled' => false, 'watermark_text' => null, 'watermark_opacity' => 0.08,
            'show_branch_header' => true, 'show_branch_footer' => false, 'page_size' => 'A4', 'orientation' => 'portrait',
            'margin_top' => 14, 'margin_right' => 12, 'margin_bottom' => 14, 'margin_left' => 12,
            'created_by' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection('tenant')->table('document_templates')
            ->where('type', 'purchase_order')->where('name', 'Default Purchase Order')->whereNull('created_by')->delete();
    }
};
