import { ref } from 'vue';
import type { Ref } from 'vue';

/**
 * Minimal shape every batch endpoint returns. `busy: true` means another batch is already being
 * processed server-side (another tab, the scheduler…): the loop waits and asks again.
 */
export interface BatchResponse {
    has_more?: boolean;
    busy?: boolean;
}

export interface BatchJobOptions<TResponse extends BatchResponse> {
    /** Performs one batch request (throws on failure). */
    request: () => Promise<TResponse>;
    /** Whether the job's own status still allows processing (e.g. status is `scanning`). */
    shouldContinue: () => boolean;
    /** Whether the job's own status reports a pause (e.g. paused from another tab). */
    isPausedRemotely?: () => boolean;
    /** Applies a successful (non-busy) batch response to the job state. */
    onProgress: (response: TResponse) => void;
    /** Extra "finished" check run after `onProgress` (besides `has_more: false`). */
    isFinished?: () => boolean;
    /** Called once when the server reports there is nothing more to process. */
    onComplete?: (response: TResponse) => void;
    /** Called on every failed batch request. */
    onError?: (error: unknown, consecutiveFailures: number) => void;
    /**
     * Called once the consecutive failure limit is reached (and on each failure after that).
     * Resolve `true` to keep retrying, `false` to stop the loop. Stops by default.
     */
    onMaxFailures?: () => Promise<boolean> | boolean;
    /** Delay between successful batches in ms. */
    delayMs?: number;
    /** Delay before retrying a failed batch in ms. */
    retryDelayMs?: number;
    /** Delay before asking again when the server reports `busy` in ms. */
    busyDelayMs?: number;
    /** Consecutive failures before `onMaxFailures` is consulted. */
    maxConsecutiveFailures?: number;
    /** While paused, how often to re-check a remote pause/resume in ms (local resume wakes immediately). */
    pausePollMs?: number;
}

export interface BatchJob {
    isRunning: Readonly<Ref<boolean>>;
    isPaused: Ref<boolean>;
    isCancelled: Ref<boolean>;
    run: () => Promise<void>;
    pause: () => void;
    resume: () => void;
    cancel: () => void;
    reset: () => void;
}

const sleep = (ms: number): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Browser-driven batch loop: repeatedly POSTs a batch endpoint until the server reports no more
 * work, with retry on failure, pause/resume/cancel and a guard against parallel loops.
 *
 * It only uses plain refs, so it can be created at module scope to share one loop app-wide.
 */
export function useBatchJob<TResponse extends BatchResponse>(
    options: BatchJobOptions<TResponse>,
): BatchJob {
    const {
        delayMs = 80,
        retryDelayMs = 1000,
        busyDelayMs = 1500,
        maxConsecutiveFailures = 5,
        pausePollMs = 3000,
    } = options;

    const isRunning = ref(false);
    const isPaused = ref(false);
    const isCancelled = ref(false);

    /** Bumped on cancel/run so a superseded loop exits instead of running in parallel. */
    let generation = 0;
    let wakeWaiters: Array<() => void> = [];

    const wake = (): void => {
        const waiters = wakeWaiters;
        wakeWaiters = [];
        waiters.forEach((resolve) => resolve());
    };

    const waitForResume = (): Promise<void> =>
        Promise.race([
            new Promise<void>((resolve) => wakeWaiters.push(resolve)),
            sleep(pausePollMs),
        ]);

    const isPausedNow = (): boolean =>
        isPaused.value || (options.isPausedRemotely?.() ?? false);

    const run = async (): Promise<void> => {
        if (isRunning.value) {
            return;
        }

        const runId = ++generation;
        isRunning.value = true;
        const isActive = (): boolean =>
            runId === generation && !isCancelled.value;

        let consecutiveFailures = 0;

        try {
            while (isActive() && (isPausedNow() || options.shouldContinue())) {
                if (isPausedNow()) {
                    await waitForResume();
                    continue;
                }

                let response: TResponse;
                try {
                    response = await options.request();
                } catch (error) {
                    if (!isActive()) {
                        break;
                    }

                    consecutiveFailures++;
                    options.onError?.(error, consecutiveFailures);

                    if (consecutiveFailures >= maxConsecutiveFailures) {
                        const keepGoing =
                            (await options.onMaxFailures?.()) ?? false;
                        if (!keepGoing || !isActive()) {
                            break;
                        }
                    }

                    await sleep(retryDelayMs);
                    continue;
                }

                if (!isActive()) {
                    break;
                }

                consecutiveFailures = 0;

                if (response?.busy) {
                    await sleep(busyDelayMs);
                    continue;
                }

                options.onProgress(response);

                if (!response?.has_more || options.isFinished?.()) {
                    options.onComplete?.(response);
                    break;
                }

                await sleep(delayMs);
            }
        } finally {
            if (runId === generation) {
                isRunning.value = false;
            }
        }
    };

    const pause = (): void => {
        isPaused.value = true;
    };

    const resume = (): void => {
        isPaused.value = false;
        wake();
    };

    const cancel = (): void => {
        isCancelled.value = true;
        isPaused.value = false;
        generation++;
        isRunning.value = false;
        wake();
    };

    const reset = (): void => {
        isCancelled.value = false;
        isPaused.value = false;
        wake();
    };

    return {
        isRunning,
        isPaused,
        isCancelled,
        run,
        pause,
        resume,
        cancel,
        reset,
    };
}
