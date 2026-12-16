import { computed, ref } from 'vue';
import { useBatchJob } from './useBatchJob';
import { api } from '@/lib/http';
import {
    batchAcquireBatch,
    batchAcquireCancel,
    batchAcquireStart,
    batchAcquireStatus,
} from '@/routes/api/subtitles';
import type { BatchAcquireStatus } from '@/types/subtitles';

interface BatchAcquireResponse {
    status?: BatchAcquireStatus;
    has_more?: boolean;
    busy?: boolean;
}

const DEFAULT_STATUS: BatchAcquireStatus = {
    status: 'idle',
    mode: 'auto',
    target_lang: 'ar',
    total_items: 0,
    processed_count: 0,
    succeeded_count: 0,
    failed_count: 0,
    skipped_count: 0,
    progress_percent: 0,
    current_item: null,
    current_action: null,
    logs: [],
    results: [],
    started_at: null,
    updated_at: null,
};

const batchStatus = ref<BatchAcquireStatus>({ ...DEFAULT_STATUS });

let onCompletedCallback: (() => void) | null = null;

const batchJob = useBatchJob<BatchAcquireResponse>({
    request: () =>
        api.post<BatchAcquireResponse>(batchAcquireBatch(), { batch_size: 3 }),
    shouldContinue: () => batchStatus.value.status === 'running',
    onProgress: (data) => {
        if (data.status && typeof data.status === 'object') {
            batchStatus.value = data.status;
        }
    },
    isFinished: () =>
        batchStatus.value.status === 'completed' ||
        batchStatus.value.status === 'cancelled',
    onComplete: () => {
        onCompletedCallback?.();
    },
    delayMs: 120,
    maxConsecutiveFailures: 4,
});

export function useSubtitleBatchAcquire(onComplete?: () => void) {
    if (onComplete) {
        onCompletedCallback = onComplete;
    }

    const isBatchRunning = computed(
        () =>
            batchStatus.value.status === 'running' || batchJob.isRunning.value,
    );

    const fetchBatchStatus = async (): Promise<void> => {
        try {
            const data =
                await api.get<BatchAcquireStatus>(batchAcquireStatus());
            if (data && typeof data === 'object') {
                batchStatus.value = data;
                if (
                    data.status === 'running' &&
                    !batchJob.isRunning.value &&
                    !batchJob.isCancelled.value
                ) {
                    void batchJob.run();
                }
            }
        } catch (e) {
            console.error('Fetch batch acquire status failed:', e);
        }
    };

    const startBatchAcquire = async (payload: {
        mode: 'download' | 'translate' | 'auto';
        target_lang?: string;
        series_id?: number | null;
        season_number?: number | null;
        items?: Array<{ type: 'movie' | 'episode'; id: number }>;
    }): Promise<void> => {
        batchJob.reset();
        batchStatus.value = {
            ...DEFAULT_STATUS,
            status: 'running',
            mode: payload.mode,
            target_lang: payload.target_lang || 'ar',
        };

        try {
            const data = await api.post<BatchAcquireResponse>(
                batchAcquireStart(),
                payload,
            );
            if (data.status && typeof data.status === 'object') {
                batchStatus.value = data.status;
            }
            if (batchStatus.value.status === 'running') {
                void batchJob.run();
            } else {
                onCompletedCallback?.();
            }
        } catch (e) {
            console.error('Failed to start batch acquire:', e);
            batchStatus.value.status = 'idle';
            throw e;
        }
    };

    const cancelBatchAcquire = async (): Promise<void> => {
        batchJob.cancel();
        batchStatus.value.status = 'cancelled';
        try {
            const data =
                await api.post<BatchAcquireStatus>(batchAcquireCancel());
            if (data && typeof data === 'object') {
                batchStatus.value = data;
            }
        } catch (e) {
            console.error('Failed to cancel batch acquire:', e);
        }
    };

    return {
        batchStatus,
        isBatchRunning,
        fetchBatchStatus,
        startBatchAcquire,
        cancelBatchAcquire,
    };
}
