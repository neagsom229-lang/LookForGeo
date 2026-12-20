<?php

namespace Tests\Unit;

use App\Services\Gemini\GeminiResultValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GeminiResultValidatorTest extends TestCase
{
    private GeminiResultValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new GeminiResultValidator;
    }

    private function baseResult(array $overrides = []): array
    {
        return array_merge([
            'landmark_name' => 'Eiffel Tower',
            'city' => 'Paris',
            'country' => 'France',
            'confidence' => 90,
            'reasoning' => 'Distinctive iron lattice tower',
            'description' => 'The Eiffel Tower',
        ], $overrides);
    }

    private function candidate(array $overrides = []): array
    {
        return array_merge([
            'location' => 'Eiffel Tower',
            'probability' => 92,
            'reasoning' => 'Distinctive structure',
        ], $overrides);
    }

    public function test_valid_result_passes(): void
    {
        $result = $this->baseResult([
            'region' => 'Ile-de-France',
            'latitude' => 48.8584,
            'longitude' => 2.2945,
            'vantage_point' => 'ground',
            'visual_clues' => ['tower'],
            'tags' => ['landmark'],
            'type' => 'landmark',
            'candidates' => [
                $this->candidate([
                    'city' => 'Paris',
                    'country' => 'France',
                    'latitude' => 48.8584,
                    'longitude' => 2.2945,
                ]),
            ],
        ]);

        $this->assertSame([], $this->validator->validate($result));
        $this->assertTrue($this->validator->isValid($result));
    }

    public function test_valid_abstention_and_minimal_optional_fields_pass(): void
    {
        $this->assertSame([], $this->validator->validate($this->baseResult()));
        $this->assertSame([], $this->validator->validate($this->baseResult([
            'latitude' => null,
            'longitude' => null,
        ])));
        $this->assertSame([], $this->validator->validate($this->baseResult([
            'candidates' => [
                $this->candidate(['latitude' => null, 'longitude' => null]),
                $this->candidate(),
            ],
        ])));
        $this->assertSame([], $this->validator->validate($this->baseResult([
            'visual_clues' => [],
            'tags' => [],
            'nearby_landmarks' => [],
            'wikipedia_url' => null,
            'nearest_airport' => null,
        ])));
    }

    public function test_missing_required_fields_fail(): void
    {
        $result = ['landmark_name' => 'Eiffel Tower'];

        $errors = $this->validator->validate($result);

        $this->assertContains('city', $errors);
        $this->assertContains('country', $errors);
        $this->assertContains('reasoning', $errors);
        $this->assertContains('description', $errors);
        $this->assertContains('confidence(type)', $errors);
    }

    public function test_empty_required_strings_fail(): void
    {
        $result = $this->baseResult([
            'landmark_name' => '   ',
        ]);

        $this->assertContains('landmark_name', $this->validator->validate($result));
    }

    public function test_confidence_boundaries_accept_integral_numbers(): void
    {
        foreach ([0, 100, 90.0] as $confidence) {
            $result = $this->baseResult(['confidence' => $confidence]);

            $this->assertSame([], $this->validator->validate($result), 'confidence='.var_export($confidence, true));
        }
    }

    #[DataProvider('invalidConfidenceProvider')]
    public function test_invalid_confidence_fails($confidence, string $expected): void
    {
        $errors = $this->validator->validate($this->baseResult(['confidence' => $confidence]));

        $this->assertContains($expected, $errors);
    }

    public static function invalidConfidenceProvider(): array
    {
        return [
            'numeric string' => ['90', 'confidence(type)'],
            'boolean' => [true, 'confidence(type)'],
            'fraction' => [90.5, 'confidence(type)'],
            'null' => [null, 'confidence(type)'],
            'array' => [[90], 'confidence(type)'],
            'infinity' => [INF, 'confidence(type)'],
            'nan' => [NAN, 'confidence(type)'],
            'below range' => [-1, 'confidence(range)'],
            'above range' => [101, 'confidence(range)'],
        ];
    }

    #[DataProvider('validCoordinatePairProvider')]
    public function test_valid_coordinate_pairs_pass(float|int $latitude, float|int $longitude): void
    {
        $result = $this->baseResult([
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);

        $this->assertSame([], $this->validator->validate($result));
    }

    public static function validCoordinatePairProvider(): array
    {
        return [
            'normal' => [48.8584, 2.2945],
            'north east bounds' => [90, 180],
            'south west bounds' => [-90, -180],
            'equator only' => [0, 10],
            'prime meridian only' => [10, 0],
        ];
    }

    #[DataProvider('invalidCoordinateProvider')]
    public function test_invalid_coordinates_fail(array $overrides, string $expected): void
    {
        $errors = $this->validator->validate($this->baseResult($overrides));

        $this->assertContains($expected, $errors);
    }

    public static function invalidCoordinateProvider(): array
    {
        return [
            'latitude only' => [['latitude' => 48.8584], 'coordinates(pair)'],
            'longitude only' => [['longitude' => 2.2945], 'coordinates(pair)'],
            'latitude numeric longitude null' => [['latitude' => 48.8584, 'longitude' => null], 'coordinates(pair)'],
            'latitude null longitude numeric' => [['latitude' => null, 'longitude' => 2.2945], 'coordinates(pair)'],
            'numeric string latitude' => [['latitude' => '48.8584', 'longitude' => 2.2945], 'latitude(type)'],
            'boolean longitude' => [['latitude' => 48.8584, 'longitude' => true], 'longitude(type)'],
            'nan latitude' => [['latitude' => NAN, 'longitude' => 2.2945], 'latitude(type)'],
            'infinity longitude' => [['latitude' => 48.8584, 'longitude' => INF], 'longitude(type)'],
            'latitude out of range' => [['latitude' => 90.1, 'longitude' => 2.2945], 'latitude(range)'],
            'longitude out of range' => [['latitude' => 48.8584, 'longitude' => 180.1], 'longitude(range)'],
            'null island sentinel' => [['latitude' => 0, 'longitude' => 0], 'coordinates(sentinel)'],
        ];
    }

    public function test_vantage_point_and_type_enums_are_enforced(): void
    {
        $this->assertContains(
            'vantage_point(enum)',
            $this->validator->validate($this->baseResult(['vantage_point' => 'sideways']))
        );
        $this->assertContains(
            'vantage_point(enum)',
            $this->validator->validate($this->baseResult(['vantage_point' => null]))
        );
        $this->assertContains(
            'type(enum)',
            $this->validator->validate($this->baseResult(['type' => 'mountain']))
        );
        $this->assertContains(
            'type(enum)',
            $this->validator->validate($this->baseResult(['type' => null]))
        );
    }

    public function test_optional_strings_and_nullable_fields_are_validated(): void
    {
        $errors = $this->validator->validate($this->baseResult([
            'region' => '',
            'negative_evidence' => 123,
            'wikipedia_url' => '',
            'nearest_airport' => 123,
        ]));

        $this->assertContains('region(type)', $errors);
        $this->assertContains('negative_evidence(type)', $errors);
        $this->assertContains('wikipedia_url(type)', $errors);
        $this->assertContains('nearest_airport(type)', $errors);
    }

    #[DataProvider('stringArrayFieldsProvider')]
    public function test_string_array_fields_require_lists_of_non_empty_strings(string $field): void
    {
        $this->assertContains(
            $field.'(type)',
            $this->validator->validate($this->baseResult([$field => ['first' => 'value']]))
        );
        $this->assertContains(
            $field.'[1](type)',
            $this->validator->validate($this->baseResult([$field => ['valid', '   ']]))
        );
    }

    public static function stringArrayFieldsProvider(): array
    {
        return [
            'visual_clues' => ['visual_clues'],
            'tags' => ['tags'],
            'nearby_landmarks' => ['nearby_landmarks'],
        ];
    }

    public function test_malformed_candidate_lists_fail(): void
    {
        $this->assertContains(
            'candidates(type)',
            $this->validator->validate($this->baseResult(['candidates' => 'not-a-list']))
        );
        $this->assertContains(
            'candidates(type)',
            $this->validator->validate($this->baseResult(['candidates' => ['first' => $this->candidate()]]))
        );
        $this->assertContains(
            'candidates[0](type)',
            $this->validator->validate($this->baseResult(['candidates' => ['not-an-object']]))
        );
        $this->assertContains(
            'candidates[0](type)',
            $this->validator->validate($this->baseResult(['candidates' => [[]]]))
        );
    }

    public function test_candidate_required_fields_and_probability_are_validated(): void
    {
        $errors = $this->validator->validate($this->baseResult([
            'candidates' => [[
                'location' => '   ',
                'probability' => '92',
                'reasoning' => '',
            ]],
        ]));

        $this->assertContains('candidates[0].location', $errors);
        $this->assertContains('candidates[0].probability(type)', $errors);
        $this->assertContains('candidates[0].reasoning', $errors);

        $missing = $this->validator->validate($this->baseResult([
            'candidates' => [['location' => 'Eiffel Tower']],
        ]));

        $this->assertContains('candidates[0].probability', $missing);
        $this->assertContains('candidates[0].reasoning', $missing);
    }

    public function test_candidate_probability_range_and_integrality_are_enforced(): void
    {
        $fraction = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['probability' => 92.5])],
        ]));
        $tooHigh = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['probability' => 101])],
        ]));
        $tooLow = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['probability' => -1])],
        ]));

        $this->assertContains('candidates[0].probability(type)', $fraction);
        $this->assertContains('candidates[0].probability(range)', $tooHigh);
        $this->assertContains('candidates[0].probability(range)', $tooLow);
    }

    public function test_candidate_optional_strings_and_coordinates_are_validated(): void
    {
        $invalidStrings = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['city' => '', 'country' => 123])],
        ]));
        $this->assertContains('candidates[0].city', $invalidStrings);
        $this->assertContains('candidates[0].country', $invalidStrings);

        $unpaired = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['latitude' => 48.8584])],
        ]));
        $this->assertContains('candidates[0].coordinates(pair)', $unpaired);

        $sentinel = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['latitude' => 0, 'longitude' => 0])],
        ]));
        $this->assertContains('candidates[0].coordinates(sentinel)', $sentinel);

        $outOfRange = $this->validator->validate($this->baseResult([
            'candidates' => [$this->candidate(['latitude' => 91, 'longitude' => 2])],
        ]));
        $this->assertContains('candidates[0].latitude(range)', $outOfRange);
    }
}
