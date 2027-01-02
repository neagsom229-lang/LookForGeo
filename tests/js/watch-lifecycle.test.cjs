const test = require('node:test');
const assert = require('node:assert/strict');
const { STATES, canApplyPollResponse, canApplyReveal, canStartWatching, nextStateOnStop } = require('../../public/js/watch-lifecycle.js');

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

test('completed reveal callbacks are bound to watch session (A completes, B starts/completes, A callbacks stale)', () => {
  // Analysis A completes and schedules reveal callbacks (session 1).
  const sessionA = 1;
  assert.equal(canApplyReveal(STATES.COMPLETED, sessionA, sessionA), true);

  // Analysis B starts (session 2, watching) then completes (session 2).
  const sessionB = 2;
  // While B is watching, A's delayed completion callback must not apply.
  assert.equal(canApplyReveal(STATES.WATCHING, sessionB, sessionA), false);

  // B completes; current session is now B.
  assert.equal(canApplyReveal(STATES.COMPLETED, sessionB, sessionB), true);

  // Delayed callbacks belonging to A execute after B completed: must be rejected.
  assert.equal(canApplyReveal(STATES.COMPLETED, sessionB, sessionA), false);

  // Sanity: malformed/missing sessions are rejected.
  assert.equal(canApplyReveal(STATES.COMPLETED, null, sessionA), false);
  assert.equal(canApplyReveal(STATES.COMPLETED, sessionB, null), false);
});
