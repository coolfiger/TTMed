<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'order_date' => 'date', 'expected_date' => 'date',
        'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'ordered_at' => 'datetime',
        'received_at' => 'datetime', 'closed_at' => 'datetime',
        'subtotal' => 'integer', 'vat_total' => 'integer', 'shipping' => 'integer', 'total' => 'integer',
    ];

    public const STATUSES = [
        'draft' => 'Draft', 'pending_approval' => 'Awaiting approval', 'approved' => 'Approved', 'ordered' => 'Ordered',
        'partially_received' => 'Partly received', 'received' => 'Received', 'closed' => 'Closed short', 'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLOURS = [
        'draft' => 'bg-slate-100 text-slate-700', 'pending_approval' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-blue-100 text-blue-700',
        'ordered' => 'bg-indigo-100 text-indigo-700', 'partially_received' => 'bg-teal-100 text-teal-800', 'received' => 'bg-emerald-100 text-emerald-800',
        'closed' => 'bg-slate-200 text-slate-700', 'cancelled' => 'bg-red-100 text-red-700',
    ];

    /** Statuses in which deliveries can be received. */
    public const RECEIVABLE = ['approved', 'ordered', 'partially_received'];

    public function supplier(): BelongsTo { return $this->belongsTo(InventorySupplier::class, 'supplier_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function lines(): HasMany { return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort_order')->orderBy('id'); }
    public function events(): HasMany { return $this->hasMany(PurchaseOrderEvent::class)->orderBy('id'); }
    public function receipts(): HasMany { return $this->hasMany(InventoryReceipt::class, 'purchase_order_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function isEditable(): bool { return $this->status === 'draft'; }
    public function isReceivable(): bool { return in_array($this->status, self::RECEIVABLE, true); }
}
