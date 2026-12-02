<?php

namespace App\Models;

use App\Enums\VendorStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorProfile extends Model
{
   protected $fillable = [
    'user_id', 'business_name', 'business_phone', 'tax_number',
    'address_line', 'city', 'state', 'postal_code', 'country',
    'status', 'rejection_reason', 'approved_by', 'approved_at',
];

    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool
    {
        return $this->status === VendorStatus::Approved;
    }
}