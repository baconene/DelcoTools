<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Upload extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'owner_token', 'original_name', 'path', 'size', 'datasets', 'expires_at'];

    protected $hidden = ['path', 'datasets', 'owner_token'];

    protected function casts(): array
    {
        return ['datasets' => 'array', 'expires_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
