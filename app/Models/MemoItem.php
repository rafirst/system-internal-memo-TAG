<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemoItem extends Model
{
    protected $fillable = ['memo_id', 'name', 'description', 'qty', 'unit_price', 'subtotal'];

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MemoItemPayment::class);
    }
}
