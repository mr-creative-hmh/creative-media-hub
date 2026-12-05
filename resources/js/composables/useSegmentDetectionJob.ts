import { computed, ref } from 'vue';
import {
    detectAll,
    status,
    stopAll,
} from '@/actions/App/Http/Controllers/MediaSegmentController';
import { api } from '@/lib/http';

export type HealthStatus = 'ok' | 'warning' | 'critical';

export interface SegmentJobLog {
    time: string;
    level: 'info' | 'success' | 'warning' | 'error';
    message: string;
}

export interface IntroDetectionRun {
    state: 'idle' | 'running' | 'stopping' | 'stalled';
    season_id: number | null;
    series: string | null;
    series_ar: string | null;
    season_number: number | null;
    episode: number;
    episodes: number;
    seasons_done: number;
    seasons_to_check: number;
    intros_found: number;
    credits_found: number;
    started_at: string | null;
    last_run: {
        outcome: 'completed' | 'paused' | 'interrupted';
        finished_at: string;
    } | null;
    logs: SegmentJobLog[];
}

export interface IntroDetection {
    checked_seasons: number;
    total_seasons: number;
    running: boolean;
    status: HealthStatus;
    run: IntroDetectionRun;
}

/** While a run is going it reports after every episode; check that often. */
const POLL_MS = 4000;

const detection = ref<IntroDetection | null>(null);
const isStarting = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

const runState = computed(() =>
    isStarting.value ? 'running' : (detection.value?.run.state ?? 'idle'),
);
const isSegmentRunning = computed(
    () => runState.value === 'running' || runState.value === 'stopping',
);
const remainingSeasons = computed(() =>
    detection.value
        ? detection.value.total_seasons - detection.value.checked_seasons
        : 0,
);
/** Not running, with seasons left after a pause or a crash: it carries on when started. */
const isSegmentPaused = computed(
    () =>
        !isSegmentRunning.value &&
        remainingSeasons.value > 0 &&
        (runState.value === 'stalled' ||
            detection.value?.run.last_run?.outcome === 'paused' ||
            detection.value?.run.last_run?.outcome === 'interrupted'),
);
const segmentPercent = computed(() => {
    const total = detection.value?.total_seasons ?? 0;

    return total > 0
        ? Math.floor(((detection.value?.checked_seasons ?? 0) / total) * 100)
        : 0;
});

const stopPolling = (): void => {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
};

const syncPolling = (): void => {
    if (isSegmentRunning.value && pollTimer === null) {
        pollTimer = setInterval(() => void refreshSegmentJob(), POLL_MS);
    } else if (!isSegmentRunning.value) {
        stopPolling();
    }
};

const refreshSegmentJob = async (): Promise<void> => {
    try {
        detection.value = await api.get<IntroDetection>(status());
        if (detection.value.run.state !== 'idle') {
            isStarting.value = false;
        }
    } catch {
        // Not an admin, or the server is busy: keep the last known state.
    }
    syncPolling();
};

/** Start the run, or carry on a paused one: seasons already checked are skipped. */
const startSegmentJob = async (): Promise<void> => {
    isStarting.value = true;
    syncPolling();
    try {
        await api.post(detectAll());
    } catch {
        isStarting.value = false;
    }
    await refreshSegmentJob();
};

/** Pause after the episode it is on; starting again carries on from there. */
const pauseSegmentJob = async (): Promise<void> => {
    try {
        await api.post(stopAll());
    } finally {
        await refreshSegmentJob();
    }
};

/** Use data the page already has (the health panel) instead of asking again. */
const seedSegmentJob = (value: IntroDetection): void => {
    detection.value = value;
    syncPolling();
};

export function useSegmentDetectionJob() {
    return {
        detection,
        runState,
        isSegmentRunning,
        isSegmentPaused,
        remainingSeasons,
        segmentPercent,
        refreshSegmentJob,
        startSegmentJob,
        pauseSegmentJob,
        seedSegmentJob,
    };
}
