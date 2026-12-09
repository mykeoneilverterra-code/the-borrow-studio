<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DressModelPhoto extends Model
{
    protected $fillable = ['dress_id', 'image_path', 'approved_at', 'approved_by'];
    protected $casts = ['approved_at' => 'datetime'];

    public function dress(): BelongsTo
    {
        return $this->belongsTo(Dress::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPubliclyApproved(): bool
    {
        // No image can replace an original product photo without explicit approval
        // AND a real file under the controlled model-looks directory.
        return $this->approved_at !== null
            && str_starts_with($this->image_path, 'images/model-looks/')
            && !str_contains($this->image_path, '..')
            && is_file(public_path($this->image_path));
    }
}
