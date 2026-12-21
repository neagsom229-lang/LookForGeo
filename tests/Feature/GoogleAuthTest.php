<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\SupabaseIdentityMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_only_user_cannot_password_login_web(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make(str_repeat('x', 64)),
            'password_login_enabled' => false,
            'supabase_user_id' => 'supabase-uuid-1',
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'any-password',
        ]);

        $response->assertRedirect();
        $this->assertGuest();
    }

    public function test_google_only_user_cannot_password_login_api(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make(str_repeat('x', 64)),
            'password_login_enabled' => false,
            'supabase_user_id' => 'supabase-uuid-2',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'any-password',
        ]);

        $response->assertStatus(403);
        $this->assertSame('This account uses Google sign-in.', $response->json('message'));
    }

    public function test_existing_password_user_can_still_login_web(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
            'password_login_enabled' => true,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_identity_mapper_does_not_auto_link_by_email(): void
    {
        $user = User::factory()->create(['email' => 'person@example.com']);

        $mapper = new SupabaseIdentityMapper();
        $result = $mapper->resolveForLogin([
            'id' => 'supabase-uuid-3',
            'email' => 'person@example.com',
            'provider' => 'google',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame(409, $result['code']);
        $this->assertDatabaseMissing('users', ['supabase_user_id' => 'supabase-uuid-3']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'supabase_user_id' => null]);
    }

    public function test_identity_mapper_creates_google_only_user(): void
    {
        $mapper = new SupabaseIdentityMapper();
        $result = $mapper->resolveForLogin([
            'id' => 'supabase-uuid-4',
            'email' => 'new-google@example.com',
            'provider' => 'google',
        ]);

        $this->assertTrue($result['ok']);
        $user = $result['user'];
        $this->assertFalse((bool) $user->password_login_enabled);
        $this->assertSame('supabase-uuid-4', $user->supabase_user_id);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_identity_mapper_reuses_existing_supabase_mapping(): void
    {
        $user = User::factory()->create([
            'email' => 'mapped@example.com',
            'supabase_user_id' => 'supabase-uuid-5',
            'password_login_enabled' => false,
        ]);

        $mapper = new SupabaseIdentityMapper();
        $result = $mapper->resolveForLogin([
            'id' => 'supabase-uuid-5',
            'email' => 'mapped@example.com',
            'provider' => 'google',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame($user->id, $result['user']->id);
    }

    public function test_google_callback_rejects_invalid_state(): void
    {
        $response = $this->withSession([
            'supabase_oauth' => [
                'state' => 'expected-state',
                'verifier' => 'verifier',
                'intent' => 'login',
                'user_id' => null,
                'started_at' => now()->timestamp,
            ],
        ])->get('/auth/callback?state=wrong&code=abc');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_google_redirect_requires_configuration(): void
    {
        config()->set('services.supabase.url', '');
        config()->set('services.supabase.publishable_key', '');

        $response = $this->get('/auth/google/redirect');
        $response->assertRedirect('/login');
    }
}
