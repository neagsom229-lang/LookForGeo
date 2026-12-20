<?php

namespace Tests\Unit;

use App\Services\Gemini\GeminiResultSchema;
use PHPUnit\Framework\TestCase;

class GeminiResultSchemaTest extends TestCase
{
    public function test_provider_schema_uses_canonical_required_fields(): void
    {
        $schema = GeminiResultSchema::geminiResponseSchema();

        $this->assertSame(GeminiResultSchema::REQUIRED_FIELDS, $schema['required']);
        $this->assertSame(
            GeminiResultSchema::REQUIRED_CANDIDATE_FIELDS,
            $schema['properties']['candidates']['items']['required']
        );
        $this->assertSame(
            GeminiResultSchema::VANTAGE_POINTS,
            $schema['properties']['vantage_point']['enum']
        );
        $this->assertSame(
            GeminiResultSchema::TYPES,
            $schema['properties']['type']['enum']
        );
    }

    public function test_sanitize_model_result_strips_unknown_and_reserved_fields(): void
    {
        $sanitized = GeminiResultSchema::sanitizeModelResult([
            'landmark_name' => 'Eiffel Tower',
            'city' => 'Paris',
            'country' => 'France',
            'confidence' => 90,
            'reasoning' => 'Visual match.',
            'description' => 'Tower.',
            'latitude' => 48.8584,
            'longitude' => 2.2945,
            // model must not control trusted/derived metadata
            'winner' => 'evil-model',
            'fallback_provider' => 'evil-provider',
            'gemini_ms' => 1,
            'prompt_tokens' => 999999,
            'output_tokens' => 999999,
            'thought_tokens' => 999999,
            'is_error' => false,
            'error' => 'injected',
            'image_url' => 'https://evil.example/x.png',
            'coordinate_source' => 'gazetteer',
            'gazetteer_landmark_class' => true,
            'location_precision' => 'landmark',
            'uncertainty_radius_m' => 1,
            'confidence_signals' => ['fake' => true],
            'confidence_basis' => 'model-self-report',
            'model_reported_confidence' => 100,
            'matched_landmark' => 'Injected DB row',
            'coordinate_sources' => 99,
            'candidates' => [[
                'location' => 'Eiffel Tower',
                'probability' => 90,
                'reasoning' => 'Match',
                'city' => 'Paris',
                'country' => 'France',
                'latitude' => 48.8584,
                'longitude' => 2.2945,
                'coordinate_source' => 'gazetteer',
                'unexpected' => 'drop me',
            ]],
        ]);

        $this->assertSame([
            'landmark_name',
            'city',
            'country',
            'confidence',
            'reasoning',
            'description',
            'latitude',
            'longitude',
            'candidates',
        ], array_keys($sanitized));
        $this->assertSame([
            'location',
            'probability',
            'reasoning',
            'city',
            'country',
            'latitude',
            'longitude',
        ], array_keys($sanitized['candidates'][0]));
        $this->assertArrayNotHasKey('winner', $sanitized);
        $this->assertArrayNotHasKey('coordinate_source', $sanitized);
        $this->assertArrayNotHasKey('is_error', $sanitized);
    }
}
