import { computed, ref } from 'vue';
import { useBatchJob } from './useBatchJob';
import { useScanner } from './useScanner';
import { useToast } from './useToast';
import { openActivityCenter } from './useActivityCenterState';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    executeBatch,
    executeCancel,
    executeInit,
    executePause,
    executeResume,
    executeStatus,
} from '@/routes/api/organizer';

export type ExecutionState =
    | 'idle'
    | 'running'
    | 'paused'
    | 'completed'
    | 'cancelled'
    | 'error';

export interface ExecutionLog {
    time: string;
    level: 'info' | 'success' | 'error';
    message: string;
}

export type LibraryScanState = 'idle' | 'starting' | 'started' | 'failed';

interface ServerExecutionLog {
    time?: string;
    level?: string;
    type?: string;
    message?: string;
}

interface ServerExecutionStatus {
    is_active?: boolean;
    is_completed?: boolean;
    is_cancelled?: boolean;
    is_paused?: boolean;
    total_items?: number;
    processed_count?: number;
    successful_count?: number;
    failed_count?: number;
    progress_percent?: number;
    current_file?: string | null;
    current_action?: string | null;
    logs?: ServerExecutionLog[];
}

interface ExecutionResponse {
    status?: ServerExecutionStatus;
    has_more?: boolean;
    busy?: boolean;
}

// One app-wide run: the loop lives here (not in the Organizer page), so moving files keeps
// going while the user browses elsewhere, and a reload picks the run back up.
const executionStatus = ref<ExecutionState>('idle');
const totalItems = ref(0);
const processedCount = ref(0);
const failedCount = ref(0);
const currentFile = ref<string | null>(null);
const currentAction = ref<string | null>(null);
const logs = ref<ExecutionLog[]>([]);

const AUTO_SCAN_STORAGE_KEY = 'cmh_organizer_auto_scan';
const libraryScan = ref<LibraryScanState>('idle');
const autoScanLibrary = ref(true);
try {
    autoScanLibrary.value =
        window.localStorage.getItem(AUTO_SCAN_STORAGE_KEY) !== 'false';
} catch {}

const normaliseLogs = (lines: ServerExecutionLog[]): ExecutionLog[] =>
    lines.map((line) => {
        const raw = (line.level ?? line.type ?? 'info').toLowerCase();
        const level: ExecutionLog['level'] =
            raw === 'success' ? 'success' : raw === 'error' ? 'error' : 'info';

        return { time: line.time ?? '', level, message: line.message ?? '' };
    });

const applyStatus = (status: ServerExecutionStatus): void => {
    totalItems.value = status.total_items ?? totalItems.value;
    processedCount.value = status.processed_count ?? processedCount.value;
    failedCount.value = status.failed_count ?? failedCount.value;
    currentFile.value = status.current_file ?? null;
    currentAction.value = status.current_action ?? null;
    if (status.logs && status.logs.length > 0) {
        logs.value = normaliseLogs(status.logs);
    }
};

/**
 * Add the moved files to the library. Rethrown HTTP errors (409 scan running, 422 nothing to
 * scan) are shown as toasts.
 */
const scanOrganizedIntoLibrary = async (): Promise<void> => {
    if (libraryScan.value === 'starting' || libraryScan.value === 'started') {
        return;
    }

    const { t } = useI18n();
    const toast = useToast();
    const { scanOrganizedFiles } = useScanner();

    libraryScan.value = 'starting';
    try {
        const result = await scanOrganizedFiles();
        const newFiles = result.init?.total_files ?? 0;
        libraryScan.value = 'started';

        if (newFiles > 0) {
            toast.success(
                t('organizer.library_scan_started_toast', {
                    count: newFiles,
                    folders: result.folders?.length ?? 0,
                }),
            );
            openActivityCenter('scanner');
        } else {
            toast.info(t('organizer.library_scan_nothing_new'));
        }

        if (result.skipped_outside_library) {
            toast.warning(
                t('organizer.library_scan_outside_library', {
                    count: result.skipped_outside_library,
                }),
            );
        }
        if (result.copy_duplicates) {
            toast.warning(
                t('organizer.library_scan_copy_duplicates', {
                    count: result.copy_duplicates,
                }),
            );
        }
    } catch (e) {
        libraryScan.value = 'failed';
        toast.error(
            isHttpError(e)
                ? e.message
                : useI18n().t('organizer.library_scan_failed'),
        );
    }
};

const finish = (): void => {
    if (executionStatus.value === 'completed') {
        return;
    }

    executionStatus.value = 'completed';
    processedCount.value = totalItems.value;
    useToast().success(
        useI18n().t('organizer.all_operations_completed_on_disk'),
    );
    if (autoScanLibrary.value) {
        void scanOrganizedIntoLibrary();
    }
};

const executionJob = useBatchJob<ExecutionResponse>({
    request: () =>
        api.post<ExecutionResponse>(executeBatch(), { batch_size: 1 }),
    shouldContinue: () => executionStatus.value === 'running',
    delayMs: 60,
    onProgress: (data) => {
        if (!data.status) {
            return;
        }

        applyStatus(data.status);
        if (data.status.is_cancelled) {
            executionStatus.value = 'cancelled';
        } else if (data.status.is_paused) {
            // Paused from another tab or device: stop driving until resumed here.
            executionStatus.value = 'paused';
        }
    },
    isFinished: () => executionStatus.value !== 'running',
    onComplete: () => {
        if (executionStatus.value === 'running') {
            finish();
        }
    },
    onMaxFailures: () => {
        executionStatus.value = 'error';
        useToast().error(useI18n().t('organizer.batch_network_error'));

        return false;
    },
});

/**
 * Apply an organizer execution status payload and resume background polling if active.
 */
const seedExecutionStatus = (status: ServerExecutionStatus): void => {
    if (
        !status ||
        !status.is_active ||
        status.is_completed ||
        status.is_cancelled
    ) {
        return;
    }

    applyStatus(status);
    if (status.is_paused) {
        executionStatus.value = 'paused';
        return;
    }

    executionStatus.value = 'running';
    executionJob.reset();
    void executionJob.run();
};

/**
 * Pick up a run that is still active on the server (after a reload, or from another device).
 */
const resumeIfActive = async (): Promise<void> => {
    if (executionJob.isRunning.value) {
        return;
    }

    try {
        const status = await api.get<ServerExecutionStatus>(executeStatus());
        seedExecutionStatus(status);
    } catch {}
};

export function useOrganizerExecution() {
    const { t } = useI18n();
    const toast = useToast();

    const progressPercent = computed(() =>
        totalItems.value > 0
            ? Math.min(100, (processedCount.value / totalItems.value) * 100)
            : 0,
    );
    const isMoving = computed(() => executionStatus.value === 'running');
    const isMovePaused = computed(() => executionStatus.value === 'paused');

    const start = async (
        plan: unknown[],
        mode: 'move' | 'copy',
        cleanupEmptyFolders: boolean,
        conflictStrategy:
            | 'skip'
            | 'overwrite'
            | 'rename'
            | 'keep_higher_quality' = 'rename',
    ): Promise<void> => {
        executionJob.reset();
        executionStatus.value = 'running';
        libraryScan.value = 'idle';
        totalItems.value = plan.length;
        processedCount.value = 0;
        failedCount.value = 0;
        logs.value = [];

        try {
            const data = await api.post<ExecutionResponse>(executeInit(), {
                plan,
                mode,
                cleanup_empty_folders: cleanupEmptyFolders,
                conflict_strategy: conflictStrategy,
            });
            if (data.status) {
                applyStatus(data.status);
            }
            if (data.status?.is_completed) {
                finish();
                return;
            }

            void executionJob.run();
        } catch (e) {
            executionStatus.value = 'error';
            toast.error(
                isHttpError(e)
                    ? t('organizer.execution_init_failed')
                    : t('organizer.execution_request_failed'),
            );
        }
    };

    const pause = async (): Promise<void> => {
        executionStatus.value = 'paused';
        executionJob.pause();
        try {
            await api.post(executePause());
        } catch {}
    };

    const resume = async (): Promise<void> => {
        executionStatus.value = 'running';
        executionJob.reset();
        try {
            await api.post(executeResume());
        } catch {}
        void executionJob.run();
    };

    const cancel = async (): Promise<void> => {
        executionStatus.value = 'cancelled';
        executionJob.cancel();
        try {
            await api.post(executeCancel());
        } catch {}
    };

    /** Back to step 1 after a finished run (does not touch a run in progress). */
    const reset = (): void => {
        if (isMoving.value || isMovePaused.value) {
            return;
        }

        executionStatus.value = 'idle';
        totalItems.value = 0;
        processedCount.value = 0;
        failedCount.value = 0;
        currentFile.value = null;
        currentAction.value = null;
        logs.value = [];
        libraryScan.value = 'idle';
    };

    const setAutoScanLibrary = (enabled: boolean): void => {
        autoScanLibrary.value = enabled;
        try {
            window.localStorage.setItem(AUTO_SCAN_STORAGE_KEY, String(enabled));
        } catch {}
    };

    return {
        executionStatus,
        totalItems,
        processedCount,
        failedCount,
        currentFile,
        currentAction,
        logs,
        progressPercent,
        isMoving,
        isMovePaused,
        libraryScan,
        autoScanLibrary,
        start,
        pause,
        resume,
        cancel,
        reset,
        resumeIfActive,
        seedExecutionStatus,
        setAutoScanLibrary,
        scanOrganizedIntoLibrary,
    };
}
