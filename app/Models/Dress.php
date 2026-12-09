<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_dress')->withTimestamps();
    }

    protected static function booted(): void
    {
        // Keep factory, seeder and other Eloquent-created dresses discoverable.
        static::saved(function (Dress $dress): void {
            if ($dress->wasRecentlyCreated || $dress->wasChanged('category_id')) {
                $dress->categories()->syncWithoutDetaching([$dress->category_id]);
            }
        });
    }

    public function units(): HasMany
    {
        return $this->hasMany(DressUnit::class);
    }

    public function modelPhoto(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DressModelPhoto::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }
}
