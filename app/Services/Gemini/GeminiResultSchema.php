<?php

namespace App\Services\Gemini;

/**
 * Canonical contract for the geolocation analysis result.
 *
 * Both the provider response schema and GeminiResultValidator read from this
 * class so required fields, enums, and candidate structure cannot drift apart.
 */
class GeminiResultSchema
{
    public const REQUIRED_FIELDS = [
        'landmark_name',
        'city',
        'country',
        'confidence',
        'reasoning',
        'description',
    ];

    public const REQUIRED_CANDIDATE_FIELDS = [
        'location',
        'probability',
        'reasoning',
    ];

    public const VANTAGE_POINTS = [
        'ground',
        'elevated',
        'aerial',
        'satellite',
        'indoor',
    ];

    public const TYPES = [
        'landmark',
        'city',
        'natural',
        'architectural',
        'historical',
        'street',
        'indoor',
    ];

    public const STRING_ARRAY_FIELDS = [
        'visual_clues',
        'tags',
        'nearby_landmarks',
    ];

    public const OPTIONAL_STRING_FIELDS = [
        'region',
        'negative_evidence',
    ];

    public const NULLABLE_STRING_FIELDS = [
        'wikipedia_url',
        'nearest_airport',
    ];

    public const CANDIDATE_OPTIONAL_STRING_FIELDS = [
        'city',
        'country',
    ];

    /**
     * The Gemini API-level response schema. It stays aligned with the
     * validator's required fields and candidate requirements.
     *
     * @return array<string,mixed>
     */
    public static function geminiResponseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'landmark_name' => ['type' => 'STRING'],
                'city' => ['type' => 'STRING'],
                'country' => ['type' => 'STRING'],
                'region' => ['type' => 'STRING'],
                'latitude' => ['type' => 'NUMBER', 'nullable' => true],
                'longitude' => ['type' => 'NUMBER', 'nullable' => true],
                'confidence' => ['type' => 'INTEGER'],
                'reasoning' => ['type' => 'STRING'],
                'negative_evidence' => ['type' => 'STRING'],
                'vantage_point' => ['type' => 'STRING', 'enum' => self::VANTAGE_POINTS],
                'visual_clues' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'tags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'description' => ['type' => 'STRING'],
                'type' => ['type' => 'STRING', 'enum' => self::TYPES],
                'nearby_landmarks' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'wikipedia_url' => ['type' => 'STRING', 'nullable' => true],
                'nearest_airport' => ['type' => 'STRING', 'nullable' => true],
                'candidates' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'location' => ['type' => 'STRING'],
                            'city' => ['type' => 'STRING'],
                            'country' => ['type' => 'STRING'],
                            'latitude' => ['type' => 'NUMBER', 'nullable' => true],
                            'longitude' => ['type' => 'NUMBER', 'nullable' => true],
                            'probability' => ['type' => 'INTEGER'],
                            'reasoning' => ['type' => 'STRING'],
                        ],
                        'required' => self::REQUIRED_CANDIDATE_FIELDS,
                    ],
                ],
            ],
            'required' => self::REQUIRED_FIELDS,
        ];
    }

    /**
     * Keep only model-contract fields. This prevents model-controlled JSON from
     * injecting trusted/derived metadata (winner, image_url, coordinate_source,
     * confidence_signals, is_error, etc.) before validation/enrichment.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    public static function sanitizeModelResult(array $data): array
    {
        $allowed = array_keys(self::geminiResponseSchema()['properties']);
        $clean = array_intersect_key($data, array_flip($allowed));

        if (array_key_exists('candidates', $clean) && is_array($clean['candidates'])) {
            $candidateAllowed = array_keys(
                self::geminiResponseSchema()['properties']['candidates']['items']['properties']
            );
            $candidates = [];
            foreach ($clean['candidates'] as $candidate) {
                if (! is_array($candidate) || array_is_list($candidate)) {
                    $candidates[] = $candidate;

                    continue;
                }
                $candidates[] = array_intersect_key($candidate, array_flip($candidateAllowed));
            }
            $clean['candidates'] = $candidates;
        }

        return $clean;
    }
}
