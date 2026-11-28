import {
    isActivityCenterOpen,
    openActivityCenter,
    closeActivityCenter,
} from './useActivityCenterState';
import { useBatchJob } from './useBatchJob';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    cancel as cancelRoute,
    pause as pauseRoute,
    processBatch,
    resume as resumeRoute,
    start as startRoute,
    status as statusRoute,
} from '@/routes/api/organizer/plan';
import { ref, computed } from 'vue';

export interface PlanJobLog {
    time: string;
    level: 'info' | 'success' | 'error';
    message: string;
}

export interface PlanJobStatus {
    status:
        | 'idle'
        | 'scanning'
        | 'generating'
        | 'paused'
        | 'completed'
        | 'cancelled';
    progress_percent: number;
    total_files: number;
    processed_count: number;
    current_file: string | null;
    current_action: string | null;
    logs: PlanJobLog[];
    plan_items: any[];
    started_at: string | null;
    updated_at: string | null;
}

interface PlanJobResponse {
    status?: PlanJobStatus;
    has_more?: boolean;
    busy?: boolean;
}

const isPlanModalOpen = ref(false);

const planJobStatus = ref<PlanJobStatus>({
    status: 'idle',
    progress_percent: 0,
    total_files: 0,
    processed_count: 0,
    current_file: null,
    current_action: null,
    logs: [],
    plan_items: [],
    started_at: null,
    updated_at: null,
});

const fetchPlanStatus = async (): Promise<void> => {
    try {
        const data = await api.get<PlanJobStatus>(statusRoute());
        if (data && typeof data === 'object') {
            if (planJob.isPaused.value) {
                data.status = 'paused';
            }
            if (planJob.isCancelled.value) {
                data.status = 'cancelled';
            }
            planJobStatus.value = data;
            if (
                (data.status === 'generating' || data.status === 'scanning') &&
                !planJob.isRunning.value &&
                !planJob.isPaused.value &&
                !planJob.isCancelled.value
            ) {
                isPlanModalOpen.value = true;
                void planJob.run();
            }
        }
    } catch (e) {
        console.error('Fetch plan status error:', e);
    }
};

const planJob = useBatchJob<PlanJobResponse>({
    request: () =>
        api.post<PlanJobResponse>(processBatch(), { batch_size: 15 }),
    shouldContinue: () => planJobStatus.value.status === 'generating',
    isPausedRemotely: () => planJobStatus.value.status === 'paused',
    maxConsecutiveFailures: 5,
    onProgress: (data) => {
        if (data.status && typeof data.status === 'object') {
            if (planJob.isPaused.value) {
                data.status.status = 'paused';
            }
            planJobStatus.value = data.status;
        }
    },
    isFinished: () =>
        planJobStatus.value.status === 'completed' ||
        planJobStatus.value.status === 'cancelled',
    onMaxFailures: async () => {
        await fetchPlanStatus();

        return planJobStatus.value.status === 'generating';
    },
});

export function useOrganizerPlan() {
    const { t } = useI18n();

    const isAnalyzing = computed(
        () =>
            planJobStatus.value.status === 'scanning' ||
            planJobStatus.value.status === 'generating',
    );
    const isPaused = computed(
        () => planJobStatus.value.status === 'paused' || planJob.isPaused.value,
    );
    const isCompleted = computed(
        () => planJobStatus.value.status === 'completed',
    );

    const openPlanModal = () => {
        openActivityCenter('organizer');
    };

    const closePlanModal = () => {
        closeActivityCenter();
    };

    const startPlanJob = async (params: {
        source_path: string;
        target_root: string;
        movie_template?: string;
        series_template?: string;
        source_mode?: 'virtual' | 'folder';
        recursive?: boolean;
        title_language?: 'english' | 'arabic' | 'original';
        fetch_episode_titles?: boolean;
    }) => {
        planJob.reset();
        openPlanModal();
        planJobStatus.value.status = 'scanning';
        planJobStatus.value.logs = [
            {
                time: new Date().toLocaleTimeString(),
                level: 'info',
                message: t('organizer.plan_initializing'),
            },
        ];

        try {
            const data = await api.post<PlanJobResponse>(startRoute(), params);
            if (data.status && typeof data.status === 'object') {
                planJobStatus.value = data.status;
            }
            void planJob.run();
        } catch (e) {
            planJobStatus.value.status = 'idle';
            if (isHttpError(e)) {
                alert(
                    (e.data as { message?: string } | null)?.message ||
                        t('organizer.plan_no_media_found'),
                );
            } else {
                console.error('Start plan job error:', e);
            }
            closePlanModal();
        }
    };

    const pausePlanJob = async () => {
        planJob.pause();
        planJobStatus.value.status = 'paused';
        try {
            const data = await api.post<PlanJobResponse>(pauseRoute());
            if (data.status) {
                planJobStatus.value = data.status;
                planJobStatus.value.status = 'paused';
            }
        } catch (e) {
            console.error('Pause plan job error:', e);
        }
    };

    const resumePlanJob = async () => {
        planJob.resume();
        planJobStatus.value.status = 'generating';
        try {
            const data = await api.post<PlanJobResponse>(resumeRoute());
            if (data.status) {
                planJobStatus.value = data.status;
            }
            void planJob.run();
        } catch (e) {
            console.error('Resume plan job error:', e);
        }
    };

    const cancelPlanJob = async () => {
        planJob.cancel();
        planJobStatus.value.status = 'cancelled';
        try {
            const data = await api.post<PlanJobResponse>(cancelRoute());
            if (data.status) {
                planJobStatus.value = data.status;
                planJobStatus.value.status = 'cancelled';
            }
        } catch (e) {
            console.error('Cancel plan job error:', e);
        }
    };

    return {
        isPlanModalOpen: isActivityCenterOpen,
        planJobStatus,
        isAnalyzing,
        isPaused,
        isCompleted,
        openPlanModal,
        closePlanModal,
        fetchPlanStatus,
        startPlanJob,
        pausePlanJob,
        resumePlanJob,
        cancelPlanJob,
        pauseExecution: pausePlanJob,
        resumeExecution: resumePlanJob,
        cancelExecution: cancelPlanJob,
        runBackgroundWorker: planJob.run,
    };
}
