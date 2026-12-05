/**
 * An action that runs after a delay unless it is undone first. Backs the
 * "removed — Undo" toasts: the UI hides the item at once, and the real work
 * (an API delete, dropping an undo snapshot) only happens when the window ends.
 *
 * - `schedule()` starts the window (restarting it if already pending).
 * - `undo()` cancels a pending run and reports whether there was one.
 * - `flush()` runs a pending action right away, e.g. on unmount or page unload.
 *
 * The action runs at most once per `schedule()`.
 */
export interface DeferredAction<TResult = unknown> {
    schedule: () => void;
    undo: () => boolean;
    flush: () => TResult | undefined;
    isPending: () => boolean;
}

export interface DeferredActionOptions<TResult> {
    delayMs: number;
    run: () => TResult;
}

export function createDeferredAction<TResult = unknown>({
    delayMs,
    run,
}: DeferredActionOptions<TResult>): DeferredAction<TResult> {
    let timer: ReturnType<typeof setTimeout> | null = null;

    const cancelTimer = (): boolean => {
        if (timer === null) {
            return false;
        }

        clearTimeout(timer);
        timer = null;

        return true;
    };

    const flush = (): TResult | undefined => {
        if (!cancelTimer()) {
            return undefined;
        }

        return run();
    };

    return {
        schedule: () => {
            cancelTimer();
            timer = setTimeout(flush, delayMs);
        },
        undo: cancelTimer,
        flush,
        isPending: () => timer !== null,
    };
}
