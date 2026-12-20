const test = require('node:test');
const assert = require('node:assert/strict');
const { STATES, canApplyPollResponse, canStartWatching, nextStateOnStop } = require('../../public/js/watch-lifecycle.js');

test('stale response is rejected after stop', () => {
  assert.equal(canApplyPollResponse(STATES.STOPPED, 'a1', 'a1'), false);
});

test('stale response is rejected after completion/failure/idle', () => {
  for (const s of [STATES.COMPLETED, STATES.FAILED, STATES.IDLE]) {
    assert.equal(canApplyPollResponse(s, 'a1', 'a1'), false);
  }
});

test('older analysis response is rejected after new analysis starts', () => {
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'new-id', 'old-id'), false);
});

test('active matching response is allowed only while watching same id', () => {
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'a1', 'a1'), true);
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'a1', 'a2'), false);
  assert.equal(canApplyPollResponse(STATES.WATCHING, null, 'a1'), false);
});

test('stop transition only applies when watching', () => {
  assert.equal(nextStateOnStop(STATES.WATCHING), STATES.STOPPED);
  assert.equal(nextStateOnStop(STATES.COMPLETED), STATES.COMPLETED);
  assert.equal(nextStateOnStop(STATES.IDLE), STATES.IDLE);
});

test('same analysis id but stale watch session is rejected', () => {
  // New watch session started for same analysis ID: old in-flight response must not apply.
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'a1', 'a1', 2, 1), false);
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'a1', 'a1', 2, 2), true);
});

test('missing session token args remain backward-compatible (id+state guard only)', () => {
  assert.equal(canApplyPollResponse(STATES.WATCHING, 'a1', 'a1'), true);
  assert.equal(canApplyPollResponse(STATES.STOPPED, 'a1', 'a1'), false);
});
