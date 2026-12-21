<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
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
        // Default true for legacy rows / missing attribute; only explicit false disables.
        $value = $this->getAttribute('password_login_enabled');
        if ($value === null) {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? ($value === 1 || $value === '1');
    }
}
