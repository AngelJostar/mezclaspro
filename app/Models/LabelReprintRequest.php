<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabelReprintRequest extends Model
{
    protected $fillable = [
        'document_type', 'document_id', 'requested_by', 'authorized_by', 'authorized_at', 'label_print_id',
    ];

    protected $casts = ['authorized_at' => 'datetime'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
