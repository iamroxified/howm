<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    //

    use HasFactory;

    protected $table = 'books';
    protected $fillable = [
        'bk_id',
        'bk_title',
        'bk_cat',
        'bk_link',
        'bk_img',
        'bk_desc',
        'bk_amount',
        'bk_down_count',
        'bk_stat',
        'private_file',
        'nigerian_price_currency',
        'international_price_currency',
        'international_price',
        'regional_licensing_enabled',
        'max_devices',
        'max_simultaneous_sessions',
    ];

    public function getFilePathAttribute()
    {
        return $this->bk_link;
    }

    public function hasActivePurchaseFor(int $userId): bool
    {
        return $this->hasMany(BookOrder::class)
            ->where('user_id', $userId)
            ->where('status', 'paid')
            ->whereNull('revoked_at')
            ->exists();
    }
}
