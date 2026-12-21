<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthRateLimitingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login-ip:127.0.0.1');
        RateLimiter::clear('register-ip:127.0.0.1');
    }

    public function test_web_login_is_rate_limited_after_repeated_failures(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);
        $emailHash = hash('sha256', strtolower($user->email));
        RateLimiter::clear('login-account:127.0.0.1|'.$emailHash);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429);
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_api_login_is_rate_limited(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);
        $emailHash = hash('sha256', strtolower($user->email));
        RateLimiter::clear('login-account:127.0.0.1|'.$emailHash);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_web_register_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', [
                'name' => 'User '.$i,
                'email' => "user{$i}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertStatus(302);
        }

        $this->post('/register', [
            'name' => 'User X',
            'email' => 'userx@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(429);
    }

    public function test_api_register_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/register', [
                'name' => 'User '.$i,
                'email' => "apiuser{$i}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertStatus(200);
        }

        $this->postJson('/api/register', [
            'name' => 'User X',
            'email' => 'apiuserx@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(429);
    }

    public function test_successful_web_login_still_works(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);
        $emailHash = hash('sha256', strtolower($user->email));
        RateLimiter::clear('login-account:127.0.0.1|'.$emailHash);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_different_ip_has_independent_login_bucket(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);
        $emailHash = hash('sha256', strtolower($user->email));
        RateLimiter::clear('login-account:127.0.0.1|'.$emailHash);
        RateLimiter::clear('login-account:10.0.0.2|'.$emailHash);
        RateLimiter::clear('login-ip:10.0.0.2');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertStatus(302); // still allowed (wrong creds, but not throttled)
    }
}
