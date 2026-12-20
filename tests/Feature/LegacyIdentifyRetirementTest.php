<?php

namespace Tests\Feature;

use App\Models\GeoAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Task 1A-01: POST /api/identify is retired.
 *
 * The route remains auth-gated so anonymous callers still get 401, while
 * authenticated callers get an explicit 410 Gone. It must never call a
 * provider, dispatch a job, create an analysis row, or return simulated
 * geography.
 */
class LegacyIdentifyRetirementTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_session_gets_410_without_provider_call_or_analysis_row(): void
    {
        Storage::fake('public');
        Queue::fake();
        Http::fake(['*' => Http::response(['error' => 'forced'], 500)]);

        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $response = $this->postJson('/api/identify', [
            'image' => UploadedFile::fake()->image('retired.png', 120, 120),
        ]);

        $response->assertStatus(410)
            ->assertJson([
                'success' => false,
                'error' => 'endpoint_retired',
            ])
            ->assertJsonStructure(['success', 'error', 'message'])
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('latitude')
            ->assertJsonMissingPath('longitude')
            ->assertJsonMissingPath('confidence');

        $this->assertStringContainsString('/api/analyze', (string) $response->json('message'));
        $this->assertArrayNotHasKey('data', $response->json());
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, GeoAnalysis::count());

        // Repeated calls must stay retired (no cached/fallback success payload).
        $this->postJson('/api/identify', [
            'image' => UploadedFile::fake()->image('retired-again.png', 120, 120),
        ])->assertStatus(410)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'endpoint_retired')
            ->assertJsonMissingPath('data');

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, GeoAnalysis::count());
    }

    public function test_sanctum_token_gets_410_without_provider_call_or_analysis_row(): void
    {
        Storage::fake('public');
        Queue::fake();
        Http::fake(['*' => Http::response(['error' => 'forced'], 500)]);

        $user = User::factory()->create();
        $token = $user->createToken('legacy-identify-retirement')->plainTextToken;

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/identify', [
                'image' => UploadedFile::fake()->image('retired.png', 120, 120),
            ]);

        $response->assertStatus(410)
            ->assertJson([
                'success' => false,
                'error' => 'endpoint_retired',
            ])
            ->assertJsonMissingPath('data');

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, GeoAnalysis::count());
    }

    public function test_anonymous_request_remains_401(): void
    {
        Storage::fake('public');
        Queue::fake();
        Http::fake(['*' => Http::response(['error' => 'forced'], 500)]);

        $this->postJson('/api/identify', [])->assertStatus(401);

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, GeoAnalysis::count());
    }
}
