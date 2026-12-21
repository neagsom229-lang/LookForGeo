<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExportReportTrustTest extends TestCase
{
    public function test_export_report_uses_honest_non_verified_wording(): void
    {
        $js = (string) file_get_contents(base_path('public/js/analysis.js'));

        $this->assertStringContainsString('TRACEGEO LOCATION ANALYSIS REPORT', $js);
        $this->assertStringContainsString('AI-generated location hypothesis', $js);
        $this->assertStringContainsString('It has not been independently verified.', $js);
        $this->assertStringContainsString('heuristic evidence score; not calibrated identification probability', $js);
        $this->assertStringContainsString("Evidence score: ' + confidenceText", $js);
        $this->assertStringContainsString("Coordinates:        ' + latStr", $js);
        $this->assertStringContainsString("'- Image source: ' + sourceNote", $js);
        $this->assertStringContainsString('URL.revokeObjectURL(url)', $js);
        $this->assertStringContainsString("showToast('Report exported.', 'success')", $js);

        // Must not use misleading verified/confirmed/tiered claims in export.
        $this->assertStringNotContainsString('Verified Landmark', $js);
        $this->assertStringNotContainsString('CONFIRMED LOCATION', $js);
        $this->assertStringNotContainsString("const tier = confidence >= 80 ? 'HIGH' : confidence >= 50 ? 'MEDIUM' : 'LOW';", $js);
        $this->assertStringNotContainsString('Confidence:  ${confidence}% (${tier})', $js);
    }

    public function test_escape_handler_does_not_claim_backend_cancellation(): void
    {
        $js = (string) file_get_contents(base_path('public/js/analysis.js'));

        $this->assertStringContainsString('stop watching the current analysis in this browser only', $js);
        $this->assertStringContainsString('does NOT cancel the backend/queue job', $js);
        $this->assertStringContainsString("showToast('Stopped watching this analysis. Any server-side processing may continue.', 'info');", $js);
        $this->assertStringNotContainsString("showToast('Analysis cancelled');", $js);
    }

    public function test_export_report_sanitizes_untrusted_fields(): void
    {
        $js = (string) file_get_contents(base_path('public/js/analysis.js'));

        // Primary path: analysis.js delegates to the pure sanitizer module.
        $this->assertStringContainsString("window.ReportSanitizer", $js);
        $this->assertStringContainsString("buildReportText(data, lat, lng", $js);
        $this->assertStringContainsString("_rs.sanitizeConfidence(rawConfidence)", $js);
        $this->assertStringContainsString("_rs.sanitizeReasoning(safeData.reasoning, 4000)", $js);
        $this->assertStringContainsString("_rs.sanitizeTags(safeData.tags, 20, 60)", $js);

        // Fallback/field sanitization still present.
        $this->assertStringContainsString('function sanitizeReportField(value, maxLen, fallback)', $js);
        $this->assertStringContainsString('function sanitizeReportLine(value, maxLen, fallback)', $js);
        $this->assertStringContainsString("const landmark = sanitizeReportLine(safeData.landmark_name, 120, 'Unknown');", $js);
        $this->assertStringContainsString("const confidenceLevel = sanitizeReportLine(safeData.confidence_level, 60, 'Unavailable');", $js);
    }

    public function test_escape_uses_explicit_watch_state_and_stale_response_guard(): void
    {
        $js = (string) file_get_contents(base_path('public/js/analysis.js'));
        $this->assertStringContainsString("let watchState = 'IDLE';", $js);
        $this->assertStringContainsString("watchState = 'WATCHING';", $js);
        $this->assertStringContainsString("watchState = 'STOPPED';", $js);
        $this->assertStringContainsString("const isWatching = watchState === 'WATCHING';", $js);
        $this->assertStringContainsString('canApplyWatchResponse(requestedId, requestedSessionId)', $js);
        $this->assertStringContainsString('const requestedSessionId = watchSessionId;', $js);
        $this->assertStringContainsString('watchSessionId += 1;', $js);
    }

    public function test_analysis_page_loads_sanitizer_and_watch_lifecycle_before_analysis_js(): void
    {
        $blade = (string) file_get_contents(resource_path('views/analysis.blade.php'));

        $sanitizerPos = strpos($blade, "js/report-sanitizer.js");
        $watchPos = strpos($blade, "js/watch-lifecycle.js");
        $analysisPos = strpos($blade, "js/analysis.js");

        $this->assertNotFalse($sanitizerPos, 'report-sanitizer.js must be loaded');
        $this->assertNotFalse($watchPos, 'watch-lifecycle.js must be loaded');
        $this->assertNotFalse($analysisPos, 'analysis.js must be loaded');
        $this->assertLessThan($analysisPos, $sanitizerPos, 'report-sanitizer.js must load before analysis.js');
        $this->assertLessThan($analysisPos, $watchPos, 'watch-lifecycle.js must load before analysis.js');
    }

    public function test_street_view_iframe_uses_safe_url_and_privacy_settings(): void
    {
        $js = (string) file_get_contents(base_path('public/js/analysis.js'));

        $this->assertStringContainsString("new URL('https://www.google.com/maps/embed/v1/streetview')", $js);
        $this->assertStringContainsString("embedUrl.searchParams.set('key'", $js);
        $this->assertStringContainsString("embedUrl.searchParams.set('location'", $js);
        $this->assertStringContainsString("iframeEl.title = 'Street View panorama';", $js);
        $this->assertStringContainsString("iframeEl.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');", $js);
        $this->assertStringContainsString("iframeEl.setAttribute('allow', 'fullscreen');", $js);
        $this->assertStringContainsString("window.open(fullUrl, '_blank', 'noopener,noreferrer')", $js);
    }
}
