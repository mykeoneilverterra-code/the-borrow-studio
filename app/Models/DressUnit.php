<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DressUnit extends Model
{
    protected $table = 'borrow_dress_units';

    protected $casts = ['is_active' => 'boolean'];

    public function dress(): BelongsTo
    {
        return $this->belongsTo(Dress::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class, 'dress_unit_id');
    }
}
