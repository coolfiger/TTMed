<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A claim form printed for an invoice: the exact values, which version of the form, and the PDF. Never changed. */
class ClaimFormPrint extends Model
{
    protected $connection = 'tenant';

    public const UPDATED_AT = null;

    protected $fillable = ['invoice_id', 'patient_id', 'insurance_provider_id', 'claim_form_id', 'revision_id', 'form_title', 'revision_label',
        'values', 'file_path', 'file_hash', 'printed_by'];

    protected $casts = ['values' => 'array'];

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
