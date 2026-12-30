<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentTemplate extends Model
{
    protected $connection = 'tenant';

    const TYPES = [
        'prescription'    => 'Prescription',
        'invoice'         => 'Invoice',
        'receipt'         => 'Receipt',
        'lab_report'      => 'Lab Report',
        'imaging_report'  => 'Imaging Report',
        'certificate'     => 'Medical Certificate',
        'referral'        => 'Referral Letter',
        'sick_leave'      => 'Sick Leave',
        'fit_to_work'     => 'Fit to Work',
        'purchase_order'  => 'Purchase Order',
        'generic'         => 'Generic Document',
    ];

    /** Tokens shared by the clinical document types. */
    const CLINICAL_TOKENS = [
        'branch_name'     => 'Branch name',
        'branch_address'  => 'Branch address',
        'branch_phone'    => 'Branch phone',
        'branch_email'    => 'Branch email',
        'patient_name'    => 'Patient full name',
        'patient_number'  => 'Patient number',
        'patient_dob'     => 'Date of birth',
        'patient_gender'  => 'Gender',
        'doctor_name'     => 'Doctor name',
        'date'            => 'Document date',
        'document_number' => 'Document number',
        'content'         => 'Main content area',
        'centre_logo'     => 'Centre logo (when "Use our own logo" is on)',
        'logo_url'        => 'Centre logo image address, for an <img> tag',
    ];

    const PURCHASE_ORDER_TOKENS = [
        'centre_logo'        => 'Centre logo (when "Use our own logo" is on)',
        'branch_name'        => 'Centre or branch name',
        'branch_address'     => 'Branch address',
        'branch_phone'       => 'Branch phone',
        'branch_email'       => 'Branch email',
        'document_number'    => 'PO number',
        'date'               => 'Order date',
        'required_by'        => 'Required-by date',
        'supplier_reference' => 'Supplier\'s quote or reference',
        'supplier_name'      => 'Supplier name',
        'supplier_number'    => 'System supplier number',
        'supplier_details'   => 'Supplier contact, address and our account no.',
        'deliver_to'         => 'Delivery branch and store',
        'payment_terms'      => 'Payment terms',
        'content'            => 'Item lines with totals',
        'total'              => 'Order total (TTD)',
        'notes'              => 'Notes on this order',
        'po_footer'          => 'Standard PO note (Settings → Inventory & Purchasing)',
        'raised_by'          => 'Who raised the order',
        'authorised_by'      => 'Who approved it, with date',
        'printed_at'         => 'Date and time printed',
    ];

    public static function tokensFor(string $type): array
    {
        return $type === 'purchase_order' ? self::PURCHASE_ORDER_TOKENS : self::CLINICAL_TOKENS;
    }

    protected $fillable = [
        'name', 'type', 'branch_id', 'is_default', 'is_active',
        'logo_path', 'primary_color', 'font_family',
        'header_html', 'footer_html', 'custom_css',
        'body_html', 'gjs_data',
        'watermark_enabled', 'watermark_text', 'watermark_opacity',
        'show_branch_header', 'show_branch_footer',
        'page_size', 'orientation',
        'margin_top', 'margin_right', 'margin_bottom', 'margin_left',
        'created_by',
    ];

    protected $casts = [
        'is_default'        => 'boolean',
        'is_active'         => 'boolean',
        'watermark_enabled' => 'boolean',
        'watermark_opacity' => 'float',
        'show_branch_header'=> 'boolean',
        'show_branch_footer'=> 'boolean',
        'gjs_data'          => 'array',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
