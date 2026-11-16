<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dress extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id', 'name', 'slug', 'size', 'color', 'description',
        'image_url', 'rental_price', 'deposit', 'is_active', 'is_featured',
    ];

    protected $casts = [
        'rental_price' => 'decimal:2',
        'deposit' => 'decimal:2',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }
}
