<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeImageJob;
use App\Jobs\UploadAnalysisImageJob;
use App\Models\GeoAnalysis;
use App\Models\User;
use App\Services\Gemini\GeminiResultEnhancer;
use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResultValidationFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.gemini.key' => 'AIzaSyFakeValidationFailureKey1234',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_model' => 'gemini-primary',
            'services.gemini.retries' => 0,
            'services.gemini.hedge_after' => 0,
            'services.gemini.max_total_time' => 20,
            'services.gemini.min_attempt_seconds' => 1,
            'services.gemini.escalation_model' => '',
            'services.gemini.confidence_reverse_geocode' => false,
            'services.gemini.confidence_forward_geocode' => false,
            'services.gemini.forward_geocode_missing' => false,
            'services.ai_fallback.enabled' => false,
        ]);
    }

    private function geminiBody(array $payload): array
    {
        return [
            'candidates' => [[
                'content' => ['parts' => [[
                    'text' => json_encode($payload),
                ]]],
            ]],
        ];
    }

    private function malformedPayload(): array
    {
        return [
            'landmark_name' => 'Fabricated Place',
            'city' => 'Paris',
            'country' => 'France',
            'confidence' => 90,
            'reasoning' => 'Guessed from a mismatch.',
            'description' => 'A malformed response.',
            'latitude' => 48.8584,
            'longitude' => null,
            'candidates' => [
                ['location' => 'Fabricated Place', 'probability' => 150, 'reasoning' => 'Out of range'],
            ],
        ];
    }

    public function test_invalid_primary_result_fails_closed_before_enrichment(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiBody($this->malformedPayload()),
                200
            ),
        ]);

        $this->mock(GeminiResultEnhancer::class, function ($mock) {
            $mock->shouldNotReceive('enhance');
        });

        $result = app(GeminiService::class)->analyzeGeolocation('fake-image-bytes', []);

        $this->assertTrue((bool) ($result['is_error'] ?? false));
        $this->assertStringContainsString(
            'not valid for the geolocation schema',
            (string) ($result['error_message'] ?? '')
        );
        $this->assertNull($result['latitude']);
        $this->assertNull($result['longitude']);
        $this->assertSame(0, (int) $result['confidence']);
        // Only the single Gemini request: no enrichment or geocoding call.
        Http::assertSentCount(1);
    }

    public function test_invalid_primary_result_never_completes_or_enriches_a_job(): void
    {
        Queue::fake();
        Storage::fake('public');
        Storage::disk('public')->put('analyses/invalid.png', 'image-bytes');

        Http::preventStrayRequests();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiBody($this->malformedPayload()),
                200
            ),
        ]);

        $analysis = GeoAnalysis::create([
            'user_id' => User::factory()->create()->id,
            'status' => 'pending',
            'stage' => 0,
            'stage_label' => 'Queued',
            'progress' => 10,
            'image_path' => 'analyses/invalid.png',
            'image_url' => '/storage/analyses/invalid.png',
        ]);

        (new AnalyzeImageJob($analysis->id, null, 'invalid.png'))
            ->handle(app(GeminiService::class));

        $analysis->refresh();
        $this->assertSame('failed', $analysis->status);
        $this->assertNull($analysis->getRawOriginal('result'));
        $this->assertEmpty($analysis->result);
        $this->assertNotNull($analysis->finished_at);
        $this->assertStringContainsString('could not be completed', (string) $analysis->error);
        $this->assertStringNotContainsString('Fabricated Place', (string) $analysis->error);
        Queue::assertNotPushed(UploadAnalysisImageJob::class);
        Queue::assertNothingPushed();
        // No enrichment/geocoding follow-up HTTP request was made.
        Http::assertSentCount(1);
    }
}
