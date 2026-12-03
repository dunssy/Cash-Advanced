<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashAdvanceItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'cash_advance_id',
        'user_id',
        'category',
        'item_name',
        'quantity',
        'original_quantity',
        'unit',
        'unit_price',
        'original_unit_price',
        'subtotal',
        'original_subtotal',
        'notes',
        'reviewer_notes',
        'status',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'original_quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'original_unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'original_subtotal' => 'decimal:2',
        ];
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function cashAdvance()
    {
        return $this->belongsTo(CashAdvance::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class, 'cash_advance_item_id');
    }

    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'material' => 'Material & Perlengkapan',
            'transport' => 'Transportasi & Bensin',
            'sewa_alat' => 'Sewa Alat & Kendaraan',
            'konsumsi' => 'Konsumsi & Makan',
            'lainnya' => 'Lain-lain',
            default => ucfirst($this->category),
        };
    }

    public function getRealizedAmountAttribute(): float
    {
        return (float) $this->expenses()
            ->whereNotIn('verification_status', ['REJECTED', 'VOID'])
            ->sum('amount');
    }
}
