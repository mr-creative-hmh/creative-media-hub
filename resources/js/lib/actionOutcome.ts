/**
 * What a finished button action shows: a handler that catches its own error
 * reports the failure by resolving to `false`; anything else counts as done.
 */
export const actionOutcome = (resolved: unknown): 'success' | 'error' =>
    resolved === false ? 'error' : 'success';
