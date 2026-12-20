/**
 * Honest heading for the evidence block.
 *
 * Strong evidence is only shown when the calibrated score clears the "High"
 * threshold (65), a valid pin exists, and the result is not flagged
 * low_confidence. Everything else is presented as limited evidence.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ConfidenceHeading = factory();
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    // Matches the calculator's "High" band (>= 65). Medium and below are
    // never presented as strong evidence, even when the numeric score looks okay.
    const STRONG_HEADING_MIN = 65;
    const STRONG_LABEL = 'Strong location evidence';
    const LIMITED_LABEL = 'Limited location evidence';

    function evidenceHeading(confidence, hasCoordinates, lowConfidence) {
        const score = Number(confidence);
        const strong = hasCoordinates === true
            && lowConfidence !== true
            && Number.isFinite(score)
            && score >= STRONG_HEADING_MIN;

        return strong ? STRONG_LABEL : LIMITED_LABEL;
    }

    return {
        // Backward-compatible aliases for existing callers/tests.
        CONFIRMED_HEADING_MIN: STRONG_HEADING_MIN,
        CONFIRMED_LABEL: STRONG_LABEL,
        POSSIBLE_LABEL: LIMITED_LABEL,
        STRONG_HEADING_MIN,
        STRONG_LABEL,
        LIMITED_LABEL,
        evidenceHeading
    };
});
