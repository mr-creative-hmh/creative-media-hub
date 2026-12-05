/**
 * A one-shot timer that can be paused and resumed, keeping the time it had left.
 */
export interface PausableCountdown {
    /** Starts (or restarts) the full countdown. */
    start: () => void;
    /** Stops the clock and keeps the remaining time. */
    pause: () => void;
    /** Continues from the remaining time; does nothing unless paused. */
    resume: () => void;
    /** Stops for good; onDone will not run. */
    cancel: () => void;
    /** Milliseconds left, as of the last start, pause or resume. */
    remaining: () => number;
}

/**
 * Runs onDone after durationMs of un-paused time.
 */
export function createPausableCountdown(
    durationMs: number,
    onDone: () => void,
    now: () => number = Date.now,
): PausableCountdown {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let remainingMs = durationMs;
    let startedAt = 0;
    let state: 'idle' | 'running' | 'paused' | 'done' = 'idle';

    const clear = () => {
        clearTimeout(timer);
        timer = undefined;
    };

    const run = () => {
        clear();
        startedAt = now();
        state = 'running';
        timer = setTimeout(() => {
            timer = undefined;
            state = 'done';
            remainingMs = 0;
            onDone();
        }, remainingMs);
    };

    return {
        start: () => {
            remainingMs = durationMs;
            run();
        },
        pause: () => {
            if (state !== 'running') {
                return;
            }

            clear();
            remainingMs = Math.max(0, remainingMs - (now() - startedAt));
            state = 'paused';
        },
        resume: () => {
            if (state !== 'paused') {
                return;
            }

            run();
        },
        cancel: () => {
            clear();
            state = 'done';
        },
        remaining: () => remainingMs,
    };
}
