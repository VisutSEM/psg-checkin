<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // role is not fillable: it is set explicitly after permission checks.
    protected $fillable = ['name', 'email', 'phone', 'password', 'position', 'avatar', 'is_active'];
    protected $hidden = ['password', 'remember_token'];
    protected $appends = ['avatar_url'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $cleaned = preg_replace('/[\s\-().]+/', '', trim($phone));

        return $cleaned === '' ? null : $cleaned;
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? '/api/avatars/' . basename($this->avatar) : null;
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }
}
