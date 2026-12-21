/**
 * Pure sanitizer for exported report fields.
 * Keeps AI/user-derived text from injecting control chars or fake headings.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ReportSanitizer = factory();
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    function normalizeText(value) {
        if (typeof value !== 'string') return '';
        // Normalize newlines, strip other control chars.
        return value.replace(/\r\n?/g, '\n').replace(/[\u2028\u2029]/g, '\n').replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, '');
    }

    function sanitizeField(value, maxLen, fallback) {
        const fb = fallback || 'Unavailable';
        const text = normalizeText(value).trim();
        if (!text) return fb;
        const limit = Number.isFinite(Number(maxLen)) && Number(maxLen) > 0 ? Number(maxLen) : 120;
        return text.length > limit ? text.slice(0, limit) + '...' : text;
    }

    function sanitizeLine(value, maxLen, fallback) {
        const fb = fallback || 'Unavailable';
        const text = sanitizeField(value, maxLen, fb).replace(/\n+/g, ' ').trim();
        return text || fb;
    }

    function sanitizeReasoning(value, maxLen) {
        const text = sanitizeField(value, maxLen || 4000, 'No reasoning available.');
        if (text === 'No reasoning available.') return text;
        return text.split('\n').map(line => {
            const clean = line.trim();
            if (!clean) return '';
            if (/^(TRACEGEO|IMPORTANT|SUGGESTED LOCATION|EVIDENCE SCORE|EVIDENCE SUMMARY|AI-GENERATED EXPLANATION|=+|-{3,})\s*$/i.test(clean)) {
                return '[text] ' + clean;
            }
            return clean;
        }).join('\n').trim() || 'No reasoning available.';
    }

    function sanitizeConfidence(value) {
        if (value === null || value === undefined || value === '' || typeof value === 'boolean') return null;
        if (typeof value !== 'number' && typeof value !== 'string') return null;
        const n = Number(value);
        if (!Number.isFinite(n) || n < 0 || n > 100) return null;
        return Math.round(n);
    }

    function sanitizeTags(value, maxTags, maxLen) {
        if (!Array.isArray(value)) return [];
        const lim = Number.isFinite(Number(maxTags)) && Number(maxTags) > 0 ? Number(maxTags) : 20;
        const tagLen = Number.isFinite(Number(maxLen)) && Number(maxLen) > 0 ? Number(maxLen) : 60;
        return value
            .filter(t => typeof t === 'string' && t.trim())
            .map(t => sanitizeLine(t, tagLen, ''))
            .filter(Boolean)
            .slice(0, lim);
    }

    function parseStrictDecimal(value) {
        if (typeof value === 'number') return Number.isFinite(value) ? value : NaN;
        if (typeof value !== 'string') return NaN;
        const raw = value.trim();
        if (raw === '') return NaN;
        // Strict decimal only (no exponent/hex). Keeps JS/PHP contract predictable.
        if (!/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(raw)) return NaN;
        const n = Number(raw);
        return Number.isFinite(n) ? n : NaN;
    }

    function isFiniteLatLng(lat, lng) {
        if (lat === null || lat === undefined || lat === '' || lng === null || lng === undefined || lng === '') return false;
        if (typeof lat === 'boolean' || typeof lng === 'boolean') return false;
        if ((typeof lat !== 'number' && typeof lat !== 'string') || (typeof lng !== 'number' && typeof lng !== 'string')) return false;
        const la = parseStrictDecimal(lat);
        const lo = parseStrictDecimal(lng);
        return Number.isFinite(la) && Number.isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180;
    }

    // App contract: (0,0) is treated as a missing/placeholder sentinel (backend validator rejects it as coordinates(sentinel)).
    // (0, x) and (x, 0) are valid real coordinates and are accepted.
    function isValidCoord(lat, lng) {
        if (!isFiniteLatLng(lat, lng)) return false;
        const la = typeof lat === 'number' ? lat : Number(lat);
        const lo = typeof lng === 'number' ? lng : Number(lng);
        return !(la === 0 && lo === 0);
    }

    function formatCoords(lat, lng) {
        if (!isValidCoord(lat, lng)) return 'Unavailable';
        const la = Number(lat);
        const lo = Number(lng);
        return Math.abs(la).toFixed(6) + ' deg ' + (la >= 0 ? 'N' : 'S') + ', ' + Math.abs(lo).toFixed(6) + ' deg ' + (lo >= 0 ? 'E' : 'W');
    }

    function buildReportText(data, lat, lng, opts) {
        const safeData = (data && typeof data === 'object' && !Array.isArray(data)) ? data : {};
        const hasCoords = isValidCoord(lat, lng);
        const latStr = formatCoords(lat, lng);
        const confidenceRounded = sanitizeConfidence(safeData.confidence);
        const hasConfidence = typeof confidenceRounded === 'number';
        const confidenceText = hasConfidence ? (confidenceRounded + '% (heuristic evidence score; not calibrated identification probability)') : 'Unavailable';
        const confidenceLevel = sanitizeLine(safeData.confidence_level, 60, 'Unavailable');
        const landmark = sanitizeLine(safeData.landmark_name, 120, 'Unknown');
        const city = sanitizeLine(safeData.city, 120, 'Unavailable');
        const country = sanitizeLine(safeData.country, 120, 'Unavailable');
        const region = sanitizeLine(safeData.region, 120, 'Unavailable');
        const reasoning = sanitizeReasoning(safeData.reasoning, 4000);
        const tags = sanitizeTags(safeData.tags, 20, 60);
        const imageUrl = opts && typeof opts.imageUrl === 'string' ? opts.imageUrl.trim() : '';
        const sourceNote = imageUrl
            ? (imageUrl.startsWith('data:') ? 'Local uploaded image (data URL omitted)' : 'Uploaded image (URL omitted from report)')
            : 'Unavailable';
        const generatedAt = opts && typeof opts.generatedAt === 'string' && opts.generatedAt.trim() ? opts.generatedAt.trim() : new Date().toISOString();
        const text = [
            'TRACEGEO LOCATION ANALYSIS REPORT',
            '============================================',
            'Generated: ' + generatedAt,
            '',
            'IMPORTANT',
            '--------------------------------------------',
            'This report is an AI-generated location hypothesis.',
            'It has not been independently verified.',
            '',
            'SUGGESTED LOCATION',
            '--------------------------------------------',
            'Suggested location: ' + landmark,
            'City:               ' + city,
            'Country:            ' + country,
            'Region:             ' + region,
            'Coordinates:        ' + latStr,
            '',
            'EVIDENCE SCORE',
            '--------------------------------------------',
            'Evidence score: ' + confidenceText,
            'Confidence level: ' + confidenceLevel,
            'Coordinates available: ' + (hasCoords ? 'Yes' : 'No'),
            'Low-confidence flag: ' + (safeData.low_confidence === true ? 'Yes' : 'No'),
            '',
            'EVIDENCE SUMMARY',
            '--------------------------------------------',
            '- Suggested landmark: ' + landmark,
            '- Coordinates: ' + latStr,
            '- Visual markers reported: ' + (tags.length ? tags.join(', ') : 'Unavailable'),
            '- Image source: ' + sourceNote,
            '',
            'AI-GENERATED EXPLANATION',
            '--------------------------------------------',
            reasoning,
            '',
            '============================================',
            'TraceGeo'
        ].join('\n');
        return { text, landmark, hasCoords, latStr, confidenceText, confidenceLevel, tags, reasoning, sourceNote };
    }

    return { normalizeText, sanitizeField, sanitizeLine, sanitizeReasoning, sanitizeConfidence, sanitizeTags, parseStrictDecimal, isFiniteLatLng, isValidCoord, formatCoords, buildReportText };
});
