<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentNote extends Model
{
    protected $fillable = ['memo_id', 'user_id', 'body'];

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
