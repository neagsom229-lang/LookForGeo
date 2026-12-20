<?php

namespace App\Services\Gemini;

class GeminiResultValidator
{
    /**
     * STRICT validation of the geolocation analysis schema.
     * Returns a list of validation errors (empty when the result is valid).
     *
     * Enforced alongside the API-level responseSchema/responseMimeType:
     * anything the API lets through (e.g. out-of-range confidence) is
     * rejected here instead of being silently cleaned up and trusted.
     */
    public function validate(array $data): array
    {
        $errors = [];

        $this->validateRequiredStrings($data, $errors);
        $this->validateConfidence($data, $errors);
        $this->validateCoordinatePair($data, '', $errors);
        $this->validateVantagePoint($data, $errors);
        $this->validateType($data, $errors);
        $this->validateOptionalStrings($data, $errors);
        $this->validateStringArrays($data, $errors);
        $this->validateCandidates($data, $errors);

        return $errors;
    }

    public function isValid(array $data): bool
    {
        return $this->validate($data) === [];
    }

    /**
     * Required non-empty strings. "Unknown"-style sentinel values remain
     * valid text; only missing/empty/wrong-typed values are rejected.
     */
    private function validateRequiredStrings(array $data, array &$errors): void
    {
        foreach (GeminiResultSchema::REQUIRED_FIELDS as $key) {
            if ($key === 'confidence') {
                continue;
            }

            if (! array_key_exists($key, $data) || ! $this->isNonEmptyString($data[$key])) {
                $errors[] = $key;
            }
        }
    }

    /**
     * Confidence is the model-reported value: finite, integer-valued, 0-100.
     * The heuristic displayed score is calculated later by ConfidenceCalculator.
     */
    private function validateConfidence(array $data, array &$errors): void
    {
        if (! array_key_exists('confidence', $data)) {
            $errors[] = 'confidence(type)';

            return;
        }

        $value = $data['confidence'];

        if (! $this->isJsonNumber($value) || ! $this->isIntegerValue($value)) {
            $errors[] = 'confidence(type)';

            return;
        }

        if ($value < 0 || $value > 100) {
            $errors[] = 'confidence(range)';
        }
    }

    /**
     * Latitude/longitude are a pair: both absent/null (explicit abstention)
     * or both finite numbers in range. (0, 0) is rejected as a placeholder.
     *
     * @param  string  $prefix  '' for top-level, "candidates[$i]." for a candidate
     */
    private function validateCoordinatePair(array $data, string $prefix, array &$errors): void
    {
        $hasLat = array_key_exists('latitude', $data);
        $hasLng = array_key_exists('longitude', $data);
        $lat = $hasLat ? $data['latitude'] : null;
        $lng = $hasLng ? $data['longitude'] : null;
        $latAbstained = ! $hasLat || $lat === null;
        $lngAbstained = ! $hasLng || $lng === null;

        if ($latAbstained && $lngAbstained) {
            return;
        }

        if ($latAbstained || $lngAbstained) {
            $errors[] = $prefix.'coordinates(pair)';

            return;
        }

        $latValid = $this->isJsonNumber($lat);
        $lngValid = $this->isJsonNumber($lng);

        if (! $latValid) {
            $errors[] = $prefix.'latitude(type)';
        } elseif (abs((float) $lat) > 90) {
            $errors[] = $prefix.'latitude(range)';
            $latValid = false;
        }

        if (! $lngValid) {
            $errors[] = $prefix.'longitude(type)';
        } elseif (abs((float) $lng) > 180) {
            $errors[] = $prefix.'longitude(range)';
            $lngValid = false;
        }

        if ($latValid && $lngValid && (float) $lat === 0.0 && (float) $lng === 0.0) {
            $errors[] = $prefix.'coordinates(sentinel)';
        }
    }

    private function validateVantagePoint(array $data, array &$errors): void
    {
        if (! array_key_exists('vantage_point', $data)) {
            return;
        }

        if (! is_string($data['vantage_point'])
            || ! in_array($data['vantage_point'], GeminiResultSchema::VANTAGE_POINTS, true)) {
            $errors[] = 'vantage_point(enum)';
        }
    }

    private function validateType(array $data, array &$errors): void
    {
        if (! array_key_exists('type', $data)) {
            return;
        }

        if (! is_string($data['type'])
            || ! in_array($data['type'], GeminiResultSchema::TYPES, true)) {
            $errors[] = 'type(enum)';
        }
    }

    private function validateOptionalStrings(array $data, array &$errors): void
    {
        foreach (GeminiResultSchema::OPTIONAL_STRING_FIELDS as $key) {
            if (array_key_exists($key, $data) && ! $this->isNonEmptyString($data[$key])) {
                $errors[] = $key.'(type)';
            }
        }

        foreach (GeminiResultSchema::NULLABLE_STRING_FIELDS as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            if (! $this->isNonEmptyString($data[$key])) {
                $errors[] = $key.'(type)';
            }
        }
    }

    private function validateStringArrays(array $data, array &$errors): void
    {
        foreach (GeminiResultSchema::STRING_ARRAY_FIELDS as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            if (! is_array($data[$key]) || ! array_is_list($data[$key])) {
                $errors[] = $key.'(type)';

                continue;
            }

            foreach ($data[$key] as $index => $item) {
                if (! $this->isNonEmptyString($item)) {
                    $errors[] = $key.'['.$index.'](type)';
                }
            }
        }
    }

    private function validateCandidates(array $data, array &$errors): void
    {
        if (! array_key_exists('candidates', $data)) {
            return;
        }

        if (! is_array($data['candidates']) || ! array_is_list($data['candidates'])) {
            $errors[] = 'candidates(type)';

            return;
        }

        foreach ($data['candidates'] as $i => $candidate) {
            if (! is_array($candidate) || array_is_list($candidate)) {
                $errors[] = "candidates[$i](type)";

                continue;
            }

            foreach (GeminiResultSchema::REQUIRED_CANDIDATE_FIELDS as $field) {
                if (! array_key_exists($field, $candidate)) {
                    $errors[] = "candidates[$i].$field";
                }
            }

            if (array_key_exists('location', $candidate) && ! $this->isNonEmptyString($candidate['location'])) {
                $errors[] = "candidates[$i].location";
            }

            if (array_key_exists('probability', $candidate)) {
                $probability = $candidate['probability'];
                if (! $this->isJsonNumber($probability) || ! $this->isIntegerValue($probability)) {
                    $errors[] = "candidates[$i].probability(type)";
                } elseif ($probability < 0 || $probability > 100) {
                    $errors[] = "candidates[$i].probability(range)";
                }
            }

            if (array_key_exists('reasoning', $candidate) && ! $this->isNonEmptyString($candidate['reasoning'])) {
                $errors[] = "candidates[$i].reasoning";
            }

            foreach (GeminiResultSchema::CANDIDATE_OPTIONAL_STRING_FIELDS as $field) {
                if (array_key_exists($field, $candidate) && ! $this->isNonEmptyString($candidate[$field])) {
                    $errors[] = "candidates[$i].$field";
                }
            }

            $this->validateCoordinatePair($candidate, "candidates[$i].", $errors);
        }
    }

    private function isNonEmptyString($value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function isJsonNumber($value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private function isIntegerValue($value): bool
    {
        if (is_int($value)) {
            return true;
        }

        return is_float($value) && is_finite($value) && floor($value) === $value;
    }
}
