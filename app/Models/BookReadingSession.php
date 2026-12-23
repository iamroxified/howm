<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookReadingSession extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_id', 'book_id', 'book_order_id', 'ip_address',
        'country', 'user_agent', 'last_activity_at', 'terminated_at',
    ];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'terminated_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
