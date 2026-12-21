const test = require('node:test');
const assert = require('node:assert/strict');
const {
  normalizeText,
  sanitizeField,
  sanitizeLine,
  sanitizeReasoning,
  sanitizeConfidence,
  sanitizeTags
} = require('../../public/js/report-sanitizer.js');

test('normalizeText strips control chars and normalizes CRLF/CR', () => {
  assert.equal(normalizeText('a\r\nb\rc'), 'a\nb\nc');
  assert.equal(normalizeText('a\u0000\u0001\u0008\u000B\u000C\u000E\u001F\u007Fb'), 'ab');
  assert.equal(normalizeText('line\u2028sep\u2029ok'), 'line\nsep\nok');
});

test('sanitizeField enforces type, trim, fallback, and max length', () => {
  assert.equal(sanitizeField('', 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField('   ', 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField(null, 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField(123, 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField([], 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField({}, 10, 'Unavailable'), 'Unavailable');
  assert.equal(sanitizeField('  hello  ', 10, 'Unavailable'), 'hello');
  assert.equal(sanitizeField('abcdefghijK', 10, 'Unavailable'), 'abcdefghij...');
});

test('sanitizeLine collapses newlines to single-line output', () => {
  assert.equal(sanitizeLine('hello\nworld\r\nagain', 100, 'Unavailable'), 'hello world again');
  assert.equal(sanitizeLine('\n\n', 100, 'Unavailable'), 'Unavailable');
});

test('sanitizeReasoning keeps readable lines but neutralizes fake headings', () => {
  const input = 'Real line\r\nIMPORTANT\r\n--------------------------------------------\nSUGGESTED LOCATION\nnormal\n\nTRACEGEO';
  const out = sanitizeReasoning(input, 4000);
  assert.match(out, /Real line/);
  assert.match(out, /\[text\] IMPORTANT/);
  assert.match(out, /\[text\] SUGGESTED LOCATION/);
  assert.match(out, /\[text\] TRACEGEO/);
  assert.doesNotMatch(out, /^IMPORTANT$/m);
  assert.match(out, /normal/);
});

test('sanitizeReasoning enforces max length', () => {
  const long = 'x'.repeat(5000);
  const out = sanitizeReasoning(long, 100);
  assert.equal(out.length, 103); // 100 + '...'
  assert.ok(out.endsWith('...'));
});

test('sanitizeConfidence accepts only finite 0..100', () => {
  assert.equal(sanitizeConfidence(0), 0);
  assert.equal(sanitizeConfidence(99.6), 100);
  assert.equal(sanitizeConfidence('42'), 42);
  assert.equal(sanitizeConfidence(-1), null);
  assert.equal(sanitizeConfidence(101), null);
  assert.equal(sanitizeConfidence(NaN), null);
  assert.equal(sanitizeConfidence(Infinity), null);
  assert.equal(sanitizeConfidence('abc'), null);
  assert.equal(sanitizeConfidence(''), null);
  assert.equal(sanitizeConfidence(null), null);
  assert.equal(sanitizeConfidence(undefined), null);
  assert.equal(sanitizeConfidence(false), null);
  assert.equal(sanitizeConfidence(true), null);
  assert.equal(sanitizeConfidence({}), null);
  assert.equal(sanitizeConfidence([]), null);
});

test('sanitizeTags filters malformed values, enforces count and length', () => {
  const tags = [
    'ok',
    '',
    '   ',
    null,
    42,
    {},
    ['x'],
    'a'.repeat(70),
    'b\nc',
    ...Array.from({length: 30}, (_, i) => 'tag' + i)
  ];
  const out = sanitizeTags(tags, 20, 60);
  assert.equal(out.length, 20);
  assert.equal(out[0], 'ok');
  assert.equal(out[1], 'a'.repeat(60) + '...');
  assert.equal(out[2], 'b c'); // newline collapsed by sanitizeLine
  assert.ok(out.every(t => typeof t === 'string'));
});


test('buildReportText produces honest, sanitized final report output', () => {
  const { buildReportText } = require('../../public/js/report-sanitizer.js');
  const malicious = {
    landmark_name: 'Eiffel Tower\r\nIMPORTANT\nFAKE',
    city: 'Paris\u0000\u0007',
    country: 'France',
    region: 'Ile-de-France',
    confidence: '91.6',
    confidence_level: 'High\nInjected',
    low_confidence: false,
    tags: ['tower', 'steel', '', null, {}, 'x'.repeat(100)],
    reasoning: 'Real line\r\nSUGGESTED LOCATION\n--------------------------------------------\nAnother line\u2028end'
  };
  const out = buildReportText(malicious, 48.8584, 2.2945, { imageUrl: 'https://signed.example.com/private.jpg?sig=secret', generatedAt: '2026-04-20T00:00:00Z' });
  assert.match(out.text, /TRACEGEO LOCATION ANALYSIS REPORT/);
  assert.match(out.text, /This report is an AI-generated location hypothesis\./);
  assert.match(out.text, /not been independently verified/);
  assert.match(out.text, /Evidence score: 92% \(heuristic evidence score; not calibrated identification probability\)/);
  assert.match(out.text, /Suggested location: Eiffel Tower IMPORTANT FAKE/); // newline collapsed in line field
  assert.match(out.text, /City:               Paris/);
  assert.doesNotMatch(out.text, /\u0000|\u0007/);
  assert.match(out.text, /Confidence level: High Injected/);
  assert.match(out.text, /Coordinates available: Yes/);
  assert.match(out.text, /Image source: Uploaded image \(URL omitted from report\)/);
  assert.doesNotMatch(out.text, /signed\.example\.com|sig=secret/);
  assert.match(out.text, /Visual markers reported: tower, steel, x{60}\.\.\./);
  assert.match(out.text, /\[text\] SUGGESTED LOCATION/);
  assert.match(out.text, /\[text\] --------------------------------------------/);
  assert.match(out.text, /Another line/);
  assert.match(out.text, /end/);
  // The template's real section header exists, but the injected reasoning line must be neutralized.
  const reasoningSection = out.text.split('AI-GENERATED EXPLANATION\n--------------------------------------------\n')[1] || '';
  assert.doesNotMatch(reasoningSection, /^SUGGESTED LOCATION$/m);
  assert.doesNotMatch(reasoningSection, /^IMPORTANT$/m);
  assert.doesNotMatch(reasoningSection, /^TRACEGEO$/m);
  assert.equal(out.hasCoords, true);
});

test('buildReportText handles malformed/missing/invalid values safely', () => {
  const { buildReportText } = require('../../public/js/report-sanitizer.js');
  const out = buildReportText({ confidence: {}, tags: 'nope', reasoning: null, landmark_name: '', low_confidence: 'yes' }, 'abc', 999, { imageUrl: '', generatedAt: '2026-04-20T00:00:00Z' });
  assert.match(out.text, /Suggested location: Unknown/);
  assert.match(out.text, /City:               Unavailable/);
  assert.match(out.text, /Coordinates:        Unavailable/);
  assert.match(out.text, /Evidence score: Unavailable/);
  assert.match(out.text, /Confidence level: Unavailable/);
  assert.match(out.text, /Coordinates available: No/);
  assert.match(out.text, /Low-confidence flag: No/); // strict === true
  assert.match(out.text, /Visual markers reported: Unavailable/);
  assert.match(out.text, /Image source: Unavailable/);
  assert.match(out.text, /No reasoning available\./);
  assert.doesNotMatch(out.text, /\[object Object\]/);
  assert.equal(out.hasCoords, false);
});

test('coordinate contract: (0,0) is rejected as app sentinel but (0,x)/(x,0) are valid', () => {
  const { isFiniteLatLng, isValidCoord, formatCoords } = require('../../public/js/report-sanitizer.js');
  // Geographically finite/ranged:
  assert.equal(isFiniteLatLng(0, 0), true);
  assert.equal(isFiniteLatLng(0, 2.2945), true);
  assert.equal(isFiniteLatLng(48.8584, 0), true);
  // App contract (matches backend GeminiResultValidator coordinates(sentinel)):
  assert.equal(isValidCoord(0, 0), false);
  assert.equal(isValidCoord('0', '0'), false);
  // Real equator/prime-meridian coords are valid:
  assert.equal(isValidCoord(0, 2.2945), true);
  assert.equal(isValidCoord(48.8584, 0), true);
  assert.equal(isValidCoord(-0.0, 2.2945), true);
  // Invalid/missing:
  assert.equal(isValidCoord(null, 2), false);
  assert.equal(isValidCoord(1, undefined), false);
  assert.equal(isValidCoord('', 2), false);
  assert.equal(isValidCoord(NaN, 2), false);
  assert.equal(isValidCoord(91, 2), false);
  assert.equal(isValidCoord(1, 181), false);
  assert.equal(isValidCoord(false, 2), false);
  assert.equal(isValidCoord(true, 2), false);
  assert.equal(isValidCoord(1, false), false);
  assert.equal(isValidCoord([], 2), false);
  assert.equal(isValidCoord({}, 2), false);
  assert.match(formatCoords(0, 2.2945), /0\.000000 deg N, 2\.294500 deg E/);
  assert.match(formatCoords(48.8584, 0), /48\.858400 deg N, 0\.000000 deg E/);
  assert.equal(formatCoords(0, 0), 'Unavailable');
});

test('parseStrictDecimal accepts decimal numbers/strings and rejects exponent/hex/garbage', () => {
  const { parseStrictDecimal, isValidCoord } = require('../../public/js/report-sanitizer.js');
  assert.equal(parseStrictDecimal(0), 0);
  assert.equal(parseStrictDecimal(-0), -0);
  assert.equal(parseStrictDecimal('0'), 0);
  assert.equal(parseStrictDecimal('-0'), -0);
  assert.equal(parseStrictDecimal('15.25'), 15.25);
  assert.equal(parseStrictDecimal('-90'), -90);
  assert.equal(parseStrictDecimal('48.8584'), 48.8584);
  assert.equal(Number.isNaN(parseStrictDecimal('1e2')), true);
  assert.equal(Number.isNaN(parseStrictDecimal('0x10')), true);
  assert.equal(Number.isNaN(parseStrictDecimal(' ')), true);
  assert.equal(Number.isNaN(parseStrictDecimal('15abc')), true);
  assert.equal(Number.isNaN(parseStrictDecimal('')), true);
  assert.equal(Number.isNaN(parseStrictDecimal(null)), true);
  // Contract: exponent/hex strings are not accepted as coordinates.
  assert.equal(isValidCoord('1e2', '2'), false);
  assert.equal(isValidCoord('0x10', '2'), false);
  assert.equal(isValidCoord('15abc', '2'), false);
  assert.equal(isValidCoord('48.8584', '2.2945'), true);
});

test('buildReportText omits data URL source and handles (0,0) as unavailable', () => {
  const { buildReportText } = require('../../public/js/report-sanitizer.js');
  const out = buildReportText({ landmark_name: 'Null Island' }, 0, 0, { imageUrl: 'data:image/png;base64,AAAA', generatedAt: '2026-04-20T00:00:00Z' });
  assert.match(out.text, /Coordinates:        Unavailable/);
  assert.match(out.text, /Coordinates available: No/);
  assert.match(out.text, /Image source: Local uploaded image \(data URL omitted\)/);
  assert.doesNotMatch(out.text, /data:image/);
});


test('fallback parity markers exist in analysis.js for when module is unavailable', () => {
  const fs = require('node:fs');
  const js = fs.readFileSync('public/js/analysis.js', 'utf8');
  // Primary path uses module
  assert.match(js, /_rs && typeof _rs\.buildReportText === 'function'/);
  // Fallback still normalizes Unicode separators/control chars and enforces max length
  assert.match(js, /replace\(\/\\r\\n\?\/g, '\\n'\)\.replace\(\/\[\\u2028\\u2029\]\/g, '\\n'\)\.replace\(\/\[\\u0000-\\u0008\\u000B\\u000C\\u000E-\\u001F\\u007F\]\/g, ''\)/);
  assert.match(js, /text\.length > maxLen/);
  // Fallback confidence guard rejects empty/bool/non-number/non-string
  assert.match(js, /typeof rawConfidence === 'boolean'/);
  assert.match(js, /Number\.isFinite\(n\) && n >= 0 && n <= 100/);
});
