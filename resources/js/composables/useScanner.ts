import {
    isActivityCenterOpen,
    openActivityCenter,
    closeActivityCenter,
} from './useActivityCenterState';
import { useBatchJob } from './useBatchJob';
import { api } from '@/lib/http';
import {
    cancel as cancelRoute,
    clearCatalog as clearCatalogRoute,
    pause as pauseRoute,
    processBatch,
    rescanFresh as rescanFreshRoute,
    resume as resumeRoute,
    scanFolder as scanFolderRoute,
    start as startRoute,
    status as statusRoute,
} from '@/routes/api/scanner';
import { executeScanOrganized } from '@/routes/api/organizer';
import { ref, computed } from 'vue';

export interface ScanLog {
    time: string;
    level: 'info' | 'success' | 'warning' | 'error';
    message: string;
}

export interface ScanJobStatus {
    status: 'idle' | 'scanning' | 'paused' | 'completed' | 'cancelled';
    total_files: number;
    processed_files: number;
    progress_percent: number;
    current_file: string | null;
    scanned_items?: Record<string, unknown>[];
    logs?: ScanLog[];
    started_at?: string;
    updated_at?: string;
}

export interface LibraryStats {
    total_movies: number;
    total_series: number;
    total_episodes: number;
    total_subtitles: number;
    total_collections: number;
    storage_size_formatted: string;
}

type ScanStatusResponse = ScanJobStatus & { stats?: LibraryStats };

interface ScanActionResponse {
    status?: ScanStatusResponse;
}

export interface OrganizedScanResponse extends ScanActionResponse {
    init?: { total_files: number; status: string; scan_mode: string };
    folders?: string[];
    skipped_outside_library?: number;
    copy_duplicates?: number;
}

interface ScanBatchResponse {
    /** A full status object, or just the status string when the server reports `busy`. */
    status?: ScanStatusResponse | ScanJobStatus['status'];
    stats?: LibraryStats;
    has_more?: boolean;
    busy?: boolean;
}

// Global shared reactive state
const liveStats = ref<LibraryStats | null>(null);

const scanStatus = ref<ScanJobStatus>({
    status: 'idle',
    total_files: 0,
    processed_files: 0,
    progress_percent: 0,
    current_file: '',
    scanned_items: [],
    logs: [],
});

const applyScanStatus = (data: ScanStatusResponse): void => {
    if (!data || typeof data !== 'object' || !data.status) {
        return;
    }

    if (scanJob.isCancelled.value) {
        data.status = 'cancelled';
    } else if (scanJob.isPaused.value) {
        data.status = 'paused';
    }

    scanStatus.value = data;
    if (data.stats) {
        liveStats.value = data.stats;
    }

    if (
        data.status === 'scanning' &&
        !scanJob.isRunning.value &&
        !scanJob.isPaused.value &&
        !scanJob.isCancelled.value
    ) {
        void scanJob.run();
    }
};

const fetchStatus = async (): Promise<void> => {
    try {
        const data = await api.get<ScanStatusResponse>(statusRoute());
        applyScanStatus(data);
    } catch {}
};

const scanJob = useBatchJob<ScanBatchResponse>({
    request: () =>
        api.post<ScanBatchResponse>(processBatch(), { batch_size: 10 }),
    shouldContinue: () => scanStatus.value.status === 'scanning',
    isPausedRemotely: () => scanStatus.value.status === 'paused',
    maxConsecutiveFailures: 6,
    onProgress: (data) => {
        if (data.status && typeof data.status === 'object') {
            if (scanJob.isPaused.value) {
                data.status.status = 'paused';
            }
            scanStatus.value = data.status;
        }

        if (data.stats) {
            liveStats.value = data.stats;
        } else if (
            data.status &&
            typeof data.status === 'object' &&
            data.status.stats
        ) {
            liveStats.value = data.status.stats;
        }
    },
    isFinished: () =>
        scanStatus.value.status === 'completed' ||
        scanStatus.value.status === 'cancelled',
    onMaxFailures: async () => {
        await fetchStatus();

        return scanStatus.value.status === 'scanning';
    },
});

/** Applies a start/rescan response and kicks off the batch loop. */
const startWith = async (
    request: Promise<ScanActionResponse>,
): Promise<void> => {
    scanJob.reset();
    try {
        const data = await request;
        if (data.status) {
            scanStatus.value = data.status;
        }
        void scanJob.run();
    } catch {}
};

/**
 * Index the files written by the last organizer run. Unlike the other starters this rethrows
 * HTTP errors (409 scan already running, 422 nothing to scan) so the caller can show them.
 */
const scanOrganizedFiles = async (): Promise<OrganizedScanResponse> => {
    scanJob.reset();
    const data = await api.post<OrganizedScanResponse>(executeScanOrganized());
    if (data.status) {
        scanStatus.value = data.status;
    }
    if ((data.init?.total_files ?? 0) > 0) {
        void scanJob.run();
    }

    return data;
};

export function useScanner() {
    const isScanning = computed(
        () =>
            scanStatus.value.status === 'scanning' &&
            !scanJob.isPaused.value &&
            !scanJob.isCancelled.value,
    );
    const isPaused = computed(
        () => scanStatus.value.status === 'paused' || scanJob.isPaused.value,
    );

    const openScanModal = () => {
        openActivityCenter('scanner');
        void fetchStatus();
    };

    const closeScanModal = () => {
        closeActivityCenter();
    };

    const startFullScan = async (
        directories?: unknown[],
        scanMode: 'incremental' | 'fresh' = 'incremental',
    ) => {
        await startWith(
            api.post<ScanActionResponse>(startRoute(), {
                directories: directories || [],
                scan_mode: scanMode,
            }),
        );
    };

    const rescanFresh = async () => {
        await startWith(api.post<ScanActionResponse>(rescanFreshRoute(), {}));
    };

    const scanFolder = async (
        path: string,
        type: string = 'mixed',
        fresh: boolean = false,
        scanMode: 'incremental' | 'fresh' = 'incremental',
    ) => {
        await startWith(
            api.post<ScanActionResponse>(scanFolderRoute(), {
                path,
                type,
                fresh,
                scan_mode: scanMode,
            }),
        );
    };

    const clearCatalog = async (): Promise<boolean> => {
        try {
            const data =
                await api.post<ScanActionResponse>(clearCatalogRoute());
            if (data.status) {
                scanStatus.value = data.status;
            }

            return true;
        } catch {}

        return false;
    };

    const pauseScan = async () => {
        scanJob.pause();
        scanStatus.value.status = 'paused';
        try {
            const data = await api.post<ScanActionResponse>(pauseRoute());
            if (data.status) {
                scanStatus.value = data.status;
                scanStatus.value.status = 'paused';
            }
        } catch {}
    };

    const resumeScan = async () => {
        scanJob.reset();
        scanStatus.value.status = 'scanning';
        try {
            const data = await api.post<ScanActionResponse>(resumeRoute());
            if (data.status) {
                scanStatus.value = data.status;
            }
            void scanJob.run();
        } catch {}
    };

    const cancelScan = async () => {
        scanJob.cancel();
        scanStatus.value.status = 'cancelled';
        try {
            const data = await api.post<ScanActionResponse>(cancelRoute());
            if (data.status) {
                scanStatus.value = data.status;
                scanStatus.value.status = 'cancelled';
            }
        } catch {}
    };

    return {
        isScanModalOpen: isActivityCenterOpen,
        scanStatus,
        liveStats,
        isScanning,
        isPaused,
        openScanModal,
        closeScanModal,
        fetchStatus,
        seedScanStatus: applyScanStatus,
        startFullScan,
        rescanFresh,
        scanFolder,
        scanOrganizedFiles,
        clearCatalog,
        pauseScan,
        resumeScan,
        cancelScan,
        runBackgroundWorker: scanJob.run,
    };
}
