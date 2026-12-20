const test = require('node:test');
const assert = require('node:assert/strict');
const {
  CONFIRMED_HEADING_MIN,
  CONFIRMED_LABEL,
  POSSIBLE_LABEL,
  STRONG_HEADING_MIN,
  STRONG_LABEL,
  LIMITED_LABEL,
  evidenceHeading
} = require('../../public/js/confidence-heading.js');

test('strong evidence heading requires the defined threshold', () => {
  assert.equal(STRONG_HEADING_MIN, 65);
  assert.equal(CONFIRMED_HEADING_MIN, 65);
  assert.equal(evidenceHeading(65, true, false), STRONG_LABEL);
  assert.equal(evidenceHeading(95, true, false), STRONG_LABEL);
  assert.equal(CONFIRMED_LABEL, STRONG_LABEL);
});

test('below the threshold is limited evidence', () => {
  assert.equal(evidenceHeading(64, true, false), LIMITED_LABEL);
  assert.equal(evidenceHeading(49, true, true), LIMITED_LABEL);
  assert.equal(evidenceHeading(20, true, true), LIMITED_LABEL);
});

test('missing coordinates can never be strong evidence', () => {
  assert.equal(evidenceHeading(95, false, false), LIMITED_LABEL);
  assert.equal(evidenceHeading(95, undefined, false), LIMITED_LABEL);
});

test('low_confidence flag wins over a high numeric score', () => {
  assert.equal(evidenceHeading(95, true, true), LIMITED_LABEL);
});

test('non-numeric confidence is limited evidence', () => {
  assert.equal(evidenceHeading(null, true, false), LIMITED_LABEL);
  assert.equal(evidenceHeading('high', true, false), LIMITED_LABEL);
  assert.equal(POSSIBLE_LABEL, LIMITED_LABEL);
});
