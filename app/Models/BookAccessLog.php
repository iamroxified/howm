<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookAccessLog extends Model
{
    protected $fillable = [
        'user_id', 'book_id', 'book_order_id', 'event', 'ip_address',
        'country', 'user_agent', 'session_id', 'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public function order()
    {
        return $this->belongsTo(BookOrder::class, 'book_order_id');
    }
}
