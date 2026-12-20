<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SupabaseIdentityMapper
{
    /**
     * @param  array{id:string,email:string,provider:string,email_confirmed_at?:string}  $identity
     * @return array{ok:bool,user?:User,error?:string,code?:int}
     */
    public function resolveForLogin(array $identity): array
    {
        $supabaseId = $identity['id'];
        $email = strtolower(trim($identity['email']));

        $existing = User::where('supabase_user_id', $supabaseId)->first();
        if ($existing) {
            return ['ok' => true, 'user' => $existing];
        }

        $emailOwner = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($emailOwner) {
            // Never auto-link by email.
            return [
                'ok' => false,
                'code' => 409,
                'error' => 'An account with this email already exists. Sign in with your existing password. Google account linking is not available yet.',
            ];
        }

        try {
            $user = DB::transaction(function () use ($supabaseId, $email): User|array {
                // Re-check inside transaction for racing requests.
                $existingById = User::where('supabase_user_id', $supabaseId)->lockForUpdate()->first();
                if ($existingById) {
                    return $existingById;
                }
                $emailOwner = User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if ($emailOwner) {
                    return ['__conflict' => 'email'];
                }

                $name = $this->deriveName($email);

                return User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'password_login_enabled' => false,
                    'supabase_user_id' => $supabaseId,
                    'supabase_linked_at' => now(),
                    'email_verified_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Transaction has rolled back; re-query by authoritative mapping key on a fresh query.
            $mapped = User::where('supabase_user_id', $supabaseId)->first();
            if ($mapped) {
                return ['ok' => true, 'user' => $mapped];
            }
            $emailOwner = User::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($emailOwner) {
                return [
                    'ok' => false,
                    'code' => 409,
                    'error' => 'An account with this email already exists. Sign in with your existing password. Google account linking is not available yet.',
                ];
            }
            throw $e;
        } catch (QueryException $e) {
            // Fallback for drivers/edge cases that do not surface the specialized exception.
            $mapped = User::where('supabase_user_id', $supabaseId)->first();
            if ($mapped) {
                return ['ok' => true, 'user' => $mapped];
            }
            $emailOwner = User::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($emailOwner) {
                return [
                    'ok' => false,
                    'code' => 409,
                    'error' => 'An account with this email already exists. Sign in with your existing password. Google account linking is not available yet.',
                ];
            }
            throw $e;
        }

        if (is_array($user)) {
            // Transaction returned email-collision sentinel.
            return [
                'ok' => false,
                'code' => 409,
                'error' => 'An account with this email already exists. Sign in with your existing password. Google account linking is not available yet.',
            ];
        }

        return ['ok' => true, 'user' => $user];
    }

    /**
     * @param  array{id:string,email:string,provider:string,email_confirmed_at?:string}  $identity
     * @return array{ok:bool,user?:User,error?:string,code?:int}
     */
    public function linkToAuthenticatedUser(User $user, array $identity): array
    {
        $supabaseId = $identity['id'];

        $mapped = User::where('supabase_user_id', $supabaseId)->first();
        if ($mapped && (int) $mapped->id !== (int) $user->id) {
            return ['ok' => false, 'code' => 409, 'error' => 'This Google account is already linked to another account.'];
        }

        if (! empty($user->supabase_user_id) && $user->supabase_user_id !== $supabaseId) {
            return ['ok' => false, 'code' => 409, 'error' => 'This account is already linked to a different Google account.'];
        }

        if (empty($user->supabase_user_id)) {
            $user->forceFill([
                'supabase_user_id' => $supabaseId,
                'supabase_linked_at' => now(),
                'email_verified_at' => $user->email_verified_at ?: now(),
            ])->save();
        }

        return ['ok' => true, 'user' => $user->fresh() ?? $user];
    }

    private function deriveName(string $email): string
    {
        $local = strstr($email, '@', true);
        $name = trim((string) preg_replace('/[^a-zA-Z0-9._ -]+/', ' ', (string) $local));
        $name = $name !== '' ? $name : 'Google User';

        return mb_substr($name, 0, 255);
    }
}
