<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class BookOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'book_id',
        'user_id',
        'name',
        'full_name',
        'email',
        'phone',
        'location',
        'quantity',
        'amount',
        'status',
        'payment_provider',
        'paystack_reference',
        'provider_reference',
        'purchase_country',
        'transaction_currency',
        'license_region',
        'order_reference',
        'revoked_at',
        'checkout_url',
    ];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->whereIn('status', ['paid', 'success']);
    }

    public function hasOtherActivePurchase(): bool
    {
        if (! $this->user_id) {
            return false;
        }

        return static::query()
            ->where('book_id', $this->book_id)
            ->where('user_id', $this->user_id)
            ->where('id', '!=', $this->getKey())
            ->paid()
            ->whereNull('revoked_at')
            ->exists();
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'revoked_at' => 'datetime',
        ];
    }
}