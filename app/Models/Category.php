<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    protected $fillable = ['name', 'slug'];

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->when($term !== '', function (Builder $query) use ($term) {
            $query->where(function (Builder $query) use ($term) {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('slug', 'like', '%'.$term.'%');
            });
        });
    }

    public function occasionDresses(): BelongsToMany
    {
        return $this->belongsToMany(Dress::class, 'category_dress')->withTimestamps();
    }

    public function dresses(): HasMany
    {
        return $this->hasMany(Dress::class);
    }
}
