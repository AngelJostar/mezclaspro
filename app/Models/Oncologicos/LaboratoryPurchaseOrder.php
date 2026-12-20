<?php

namespace App\Models\Oncologicos;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaboratoryPurchaseOrder extends Model
{
    public const INVENTORY_DESTINATIONS = [
        'oncologicos' => 'Oncológico',
        'antibioticos' => 'Antibióticos',
        'nutricionales' => 'Nutricional',
        // Keep the existing inventory key used by the diluent warehouse and historical orders.
        'insumos' => 'Diluyentes',
        'consumibles' => 'Consumibles',
    ];

    protected $fillable = [
        'laboratory_id',
        'delivery_laboratory_id',
        'warehouse_id',
        'inventory_destination',
        'folio',
        'department',
        'supplier',
        'supplier_rfc',
        'supplier_bank_details',
        'supplier_address',
        'supplier_contact',
        'supplier_phone',
        'quotation_number',
        'order_type',
        'supplier_email',
        'supplier_fax',
        'requested_at',
        'proposed_delivery_at',
        'urgent_delivery_time',
        'invoice_to',
        'invoice_address',
        'invoice_rfc',
        'invoice_emails',
        'delivery_attention',
        'delivery_address',
        'delivery_schedule',
        'details',
        'items',
        'subtotal',
        'discount',
        'tax_rate',
        'tax_amount',
        'total',
        'notes',
        'prepared_by',
        'status',
        'created_by',
        'is_automatic',
        'automatic_open_key',
        'reorder_snapshot',
        'due_date',
        'is_credit',
        'credit_days',
        'oc_sync_status',
        'oc_sync_error',
        'oc_synced_at',
        'oc_remote_id',
        'oc_remote_folio',
        'oc_link_id',
        'oc_sync_attempts',
        'oc_last_sync_attempt_at',
    ];

    protected $casts = [
        'requested_at' => 'date',
        'proposed_delivery_at' => 'date',
        'items' => 'array',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'is_automatic' => 'boolean',
        'reorder_snapshot' => 'array',
        'due_date' => 'date',
        'is_credit' => 'boolean',
        'credit_days' => 'integer',
        'oc_synced_at' => 'datetime',
        'oc_last_sync_attempt_at' => 'datetime',
    ];

    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    public function deliveryLaboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class, 'delivery_laboratory_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inventoryDestinationLabel(): string
    {
        return self::INVENTORY_DESTINATIONS[$this->inventory_destination] ?? 'Sin subalmacén asignado';
    }

    public static function orderTypeForDestination(string $destination): string
    {
        return match ($destination) {
            'oncologicos', 'antibioticos', 'nutricionales' => 'Medicamentos',
            'insumos', 'consumibles' => 'Insumos',
            default => '',
        };
    }
}
