/**
 * Collects quick relative seeks (arrow keys, skip buttons) into one seek.
 *
 * The target is kept here rather than in the shared current-time value, because the video's
 * timeupdate event rewrites that value while the seek waits, which dropped key presses.
 */
export interface RelativeSeekQueue {
    /** Moves the pending target by `seconds` and returns the new target. */
    add: (seconds: number) => number;
    /** The target waiting to run, or null when no seek is pending. */
    pendingTarget: () => number | null;
    cancel: () => void;
}

export const createRelativeSeekQueue = (options: {
    currentTime: () => number;
    duration: () => number;
    run: (target: number) => void;
    /** How long to wait for more presses; a function so it can depend on the stream type. */
    delayMs?: number | (() => number);
}): RelativeSeekQueue => {
    let target: number | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const resolveDelay = (): number =>
        typeof options.delayMs === 'function'
            ? options.delayMs()
            : (options.delayMs ?? 150);

    const cancel = (): void => {
        clearTimeout(timer);
        target = null;
    };

    const add = (seconds: number): number => {
        const base = target ?? options.currentTime();
        const next = Math.max(
            0,
            Math.min(options.duration() || 0, base + seconds),
        );
        target = next;

        clearTimeout(timer);
        timer = setTimeout(() => {
            const ready = target;
            target = null;
            if (ready !== null) {
                options.run(ready);
            }
        }, resolveDelay());

        return next;
    };

    return { add, pendingTarget: () => target, cancel };
};
