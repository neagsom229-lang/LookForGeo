(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.WatchLifecycle = factory();
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    const STATES = Object.freeze({
        IDLE: 'IDLE',
        WATCHING: 'WATCHING',
        COMPLETED: 'COMPLETED',
        FAILED: 'FAILED',
        STOPPED: 'STOPPED'
    });

    function canApplyPollResponse(state, currentAnalysisId, requestedId, currentSession, requestedSession) {
        const idsMatch = state === STATES.WATCHING
            && !!currentAnalysisId
            && !!requestedId
            && currentAnalysisId === requestedId;
        if (!idsMatch) return false;
        // Optional session token prevents stale same-ID responses from a previous watch.
        if (currentSession === undefined && requestedSession === undefined) return true;
        return !!currentSession && !!requestedSession && currentSession === requestedSession;
    }

    function canApplyReveal(state, currentSession, requestedSession) {
        return state === STATES.COMPLETED
            && !!currentSession
            && !!requestedSession
            && currentSession === requestedSession;
    }

    function canStartWatching(state) {
        return state !== STATES.WATCHING;
    }

    function nextStateOnStop(state) {
        return state === STATES.WATCHING ? STATES.STOPPED : state;
    }

    return { STATES, canApplyPollResponse, canApplyReveal, canStartWatching, nextStateOnStop };
});
