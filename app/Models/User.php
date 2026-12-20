<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens; // ✅ Ensure this is imported

class User extends Authenticatable
{
    // ✅ Add HasApiTokens HERE!
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'password_login_enabled',
        'supabase_user_id',
        'supabase_linked_at',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'supabase_user_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'supabase_linked_at' => 'datetime',
            'password_login_enabled' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function isPasswordLoginEnabled(): bool
    {
        // Default true for legacy rows / missing attribute; explicit false disables.
        // Invalid non-null values fail closed (disabled).
        $raw = $this->getAttributes();
        if (! array_key_exists('password_login_enabled', $raw)) {
            return true;
        }
        $value = $raw['password_login_enabled'];
        if ($value === null) {
            return true;
        }
        $normalized = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($normalized !== null) {
            return $normalized;
        }
        if ($value === 1 || $value === '1') {
            return true;
        }
        if ($value === 0 || $value === '0') {
            return false;
        }

        return false;
    }
}
