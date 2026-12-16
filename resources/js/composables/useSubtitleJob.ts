import {
    isActivityCenterOpen,
    openActivityCenter,
    closeActivityCenter,
} from './useActivityCenterState';
import { useBatchJob } from './useBatchJob';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';
import {
    healthBatch,
    healthCancel,
    healthPause,
    healthResume,
    healthStart,
    healthStatus,
} from '@/routes/api/subtitles';
import { ref, computed } from 'vue';

export interface SubtitleJobLog {
    time: string;
    level: 'info' | 'success' | 'warning' | 'error';
    message: string;
}

export interface SubtitleJobSummary {
    valid_count: number;
    invalid_count: number;
    deleted_count: number;
    renamed_count: number;
    already_standard_count: number;
    encoding_fixed_count: number;
    deduplicated_count?: number;
    unmatched_count?: number;
    orphans_pruned?: number;
    embedded_repaired?: number;
    language_breakdown: Record<
        string,
        {
            code: string;
            name_en: string;
            name_ar: string;
            flag: string;
            count: number;
        }
    >;
}

export interface SubtitleJobStatus {
    status: 'idle' | 'running' | 'paused' | 'completed' | 'cancelled';
    progress_percent: number;
    total_files: number;
    processed_count: number;
    current_file: string | null;
    current_action: string | null;
    logs: SubtitleJobLog[];
    summary: SubtitleJobSummary;
    items: any[];
    started_at: string | null;
    updated_at: string | null;
}

interface SubtitleJobResponse {
    status?: SubtitleJobStatus;
    has_more?: boolean;
    busy?: boolean;
}

const isSubtitleModalOpen = ref(false);

const subtitleStatus = ref<SubtitleJobStatus>({
    status: 'idle',
    progress_percent: 0,
    total_files: 0,
    processed_count: 0,
    current_file: null,
    current_action: null,
    logs: [],
    summary: {
        valid_count: 0,
        invalid_count: 0,
        deleted_count: 0,
        renamed_count: 0,
        already_standard_count: 0,
        encoding_fixed_count: 0,
        deduplicated_count: 0,
        unmatched_count: 0,
        orphans_pruned: 0,
        embedded_repaired: 0,
        language_breakdown: {},
    },
    items: [],
    started_at: null,
    updated_at: null,
});

const fetchSubtitleStatus = async (): Promise<void> => {
    try {
        const data = await api.get<SubtitleJobStatus>(healthStatus());
        if (data && typeof data === 'object') {
            if (subtitleJob.isPaused.value) {
                data.status = 'paused';
            }
            if (subtitleJob.isCancelled.value) {
                data.status = 'cancelled';
            }
            subtitleStatus.value = data;
            if (
                data.status === 'running' &&
                !subtitleJob.isRunning.value &&
                !subtitleJob.isPaused.value &&
                !subtitleJob.isCancelled.value
            ) {
                isSubtitleModalOpen.value = true;
                void subtitleJob.run();
            }
        }
    } catch (e) {
        console.error('Fetch subtitle job status error:', e);
    }
};

const subtitleJob = useBatchJob<SubtitleJobResponse>({
    request: () =>
        api.post<SubtitleJobResponse>(healthBatch(), { batch_size: 25 }),
    shouldContinue: () => subtitleStatus.value.status === 'running',
    isPausedRemotely: () => subtitleStatus.value.status === 'paused',
    delayMs: 60,
    maxConsecutiveFailures: 5,
    onProgress: (data) => {
        if (data.status && typeof data.status === 'object') {
            if (subtitleJob.isPaused.value) {
                data.status.status = 'paused';
            }
            subtitleStatus.value = data.status;
        }
    },
    isFinished: () =>
        subtitleStatus.value.status === 'completed' ||
        subtitleStatus.value.status === 'cancelled',
    onMaxFailures: async () => {
        await fetchSubtitleStatus();

        return subtitleStatus.value.status === 'running';
    },
});

export function useSubtitleJob() {
    const { t } = useI18n();

    const isSubtitleRunning = computed(
        () => subtitleStatus.value.status === 'running',
    );
    const isSubtitlePaused = computed(
        () =>
            subtitleStatus.value.status === 'paused' ||
            subtitleJob.isPaused.value,
    );
    const isSubtitleCompleted = computed(
        () => subtitleStatus.value.status === 'completed',
    );

    const openSubtitleModal = () => {
        openActivityCenter('subtitles');
    };

    const closeSubtitleModal = () => {
        closeActivityCenter();
    };

    const startHealthJob = async (
        options: {
            dry_run?: boolean;
            delete_invalid?: boolean;
            auto_rename?: boolean;
            deduplicate?: boolean;
            prune_orphans?: boolean;
            repair_embedded?: boolean;
            target_path?: string | null;
        } = {},
    ) => {
        subtitleJob.reset();
        openSubtitleModal();

        subtitleStatus.value.status = 'running';
        subtitleStatus.value.logs = [
            {
                time: new Date().toLocaleTimeString(),
                level: 'info',
                message: t('subtitles_view.health_job_starting'),
            },
        ];

        try {
            const data = await api.post<SubtitleJobResponse>(
                healthStart(),
                options,
            );
            if (data.status && typeof data.status === 'object') {
                subtitleStatus.value = data.status;
            }
            void subtitleJob.run();
        } catch (e) {
            console.error('Start subtitle job error:', e);
            subtitleStatus.value.status = 'idle';
            closeSubtitleModal();
        }
    };

    const pauseHealthJob = async () => {
        subtitleJob.pause();
        subtitleStatus.value.status = 'paused';
        try {
            const data = await api.post<SubtitleJobResponse>(healthPause());
            if (data.status) {
                subtitleStatus.value = data.status;
                subtitleStatus.value.status = 'paused';
            }
        } catch (e) {
            console.error('Pause subtitle job error:', e);
        }
    };

    const resumeHealthJob = async () => {
        subtitleJob.resume();
        subtitleStatus.value.status = 'running';
        try {
            const data = await api.post<SubtitleJobResponse>(healthResume());
            if (data.status) {
                subtitleStatus.value = data.status;
            }
            void subtitleJob.run();
        } catch (e) {
            console.error('Resume subtitle job error:', e);
        }
    };

    const cancelHealthJob = async () => {
        subtitleJob.cancel();
        subtitleStatus.value.status = 'cancelled';
        try {
            const data = await api.post<SubtitleJobResponse>(healthCancel());
            if (data.status) {
                subtitleStatus.value = data.status;
                subtitleStatus.value.status = 'cancelled';
            }
        } catch (e) {
            console.error('Cancel subtitle job error:', e);
        }
    };

    return {
        isSubtitleModalOpen: isActivityCenterOpen,
        subtitleStatus,
        isSubtitleRunning,
        isSubtitlePaused,
        isSubtitleCompleted,
        openSubtitleModal,
        closeSubtitleModal,
        fetchSubtitleStatus,
        startHealthJob,
        pauseHealthJob,
        resumeHealthJob,
        cancelHealthJob,
    };
}
