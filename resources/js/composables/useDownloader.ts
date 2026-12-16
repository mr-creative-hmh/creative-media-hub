import { ref, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { formatBytes, formatSpeed } from '@/lib/formatters';
import { api, isHttpError } from '@/lib/http';
import {
    list as listDownloadsRoute,
    store as storeDownloadRoute,
    inspect as inspectDownloadRoute,
    settings as settingsRoute,
    processBatch as processBatchRoute,
    pause as pauseRoute,
    stop as stopRoute,
    resume as resumeRoute,
    retry as retryRoute,
    organize as organizeRoute,
    destroy as destroyRoute,
} from '@/routes/api/downloads';
import {
    status as daemonStatusRoute,
    stop as daemonStopRoute,
} from '@/routes/api/downloads/daemon';
import { save as saveSettingsRoute } from '@/routes/api/downloads/settings';

export interface TorrentFileItem {
    index: number;
    path: string;
    folder?: string;
    filename?: string;
    size: number;
    is_video: boolean;
    is_subtitle?: boolean;
    is_image?: boolean;
    extension?: string;
    selected: boolean;
}

export interface TorrentTreeNode {
    type: 'folder' | 'file';
    name: string;
    path: string;
    folder?: string;
    size: number;
    file_count?: number;
    video_count?: number;
    file_indexes?: number[];
    children?: TorrentTreeNode[];
    index?: number;
    is_video?: boolean;
    is_subtitle?: boolean;
    extension?: string;
}

export interface DownloadItem {
    id: number;
    title: string;
    media_type: 'movie' | 'series' | 'subtitle';
    download_type?: 'direct' | 'torrent';
    source_url?: string;
    destination_path?: string;
    destination_folder?: string;
    /** Free-form aria2/torrent metadata (files, detailed_files, logs …). */
    torrent_files?: any;
    selected_files?: unknown[] | null;
    info_hash?: string | null;
    aria2_gid?: string | null;
    total_bytes: number;
    downloaded_bytes: number;
    status: 'queued' | 'downloading' | 'paused' | 'completed' | 'failed';
    speed_bytes_sec: number;
    upload_speed_bytes_sec?: number;
    num_seeders?: number;
    connections?: number;
    workflow_stage?:
        | 'downloading'
        | 'verifying'
        | 'organizing'
        | 'scanning'
        | 'ready'
        | 'failed'
        | null;
    organize_status?:
        | 'pending'
        | 'in_progress'
        | 'success'
        | 'failed'
        | 'completed'
        | null;
    organized_path?: string | null;
    indexed_id?: number | null;
    error_message?: string;
    error_details?: string | null;
    created_at?: string;
    updated_at?: string;
}

export interface DownloaderInspection {
    download_type: 'direct' | 'torrent';
    title: string;
    media_type: 'movie' | 'series';
    total_bytes: number;
    info_hash?: string | null;
    files: TorrentFileItem[];
    tree: TorrentTreeNode[];
    folder_count?: number;
    file_count?: number;
    default_folder: string;
    destinations: {
        movies: string;
        series: string;
        default: string;
    };
}

export interface DownloaderSettings {
    default_download_path: string;
    movies_download_path: string;
    series_download_path: string;
    max_concurrent_downloads: number;
    download_speed_limit_kb: number;
}

export interface DownloaderSettingsResponse {
    settings: DownloaderSettings;
    destinations: DownloaderInspection['destinations'];
}

export interface DaemonStatus {
    running: boolean;
    responding?: boolean;
    process_count?: number;
    pids: number[];
    num_active?: number;
    num_waiting?: number;
    download_speed?: number;
    upload_speed?: number;
}

export interface OrganizeDownloadResult {
    success?: boolean;
    error?: string;
    workflow_stage?: DownloadItem['workflow_stage'];
    organize_status?: DownloadItem['organize_status'];
    item?: Partial<DownloadItem>;
}

export interface NewDownloadPayload {
    title: string;
    media_type?: 'movie' | 'series' | 'subtitle';
    source_url?: string;
    destination_path?: string;
    destination_folder?: string;
    download_type?: 'direct' | 'torrent';
    selected_files?: unknown[];
    torrent_files?: unknown[];
    info_hash?: string;
}

const downloads = ref<DownloadItem[]>([]);

/** How long a removed download can be restored before the DELETE is sent. */
const DELETE_UNDO_WINDOW_MS = 5000;

/** Downloads hidden optimistically whose DELETE has not been sent yet. */
const pendingDeleteTimers = new Map<number, ReturnType<typeof setTimeout>>();

const withoutPendingDeletes = (items: DownloadItem[]): DownloadItem[] =>
    pendingDeleteTimers.size === 0
        ? items
        : items.filter((d) => !pendingDeleteTimers.has(d.id));
const isWorkerRunning = ref(false);
const daemonStatus = ref<DaemonStatus | null>(null);
let workerInterval: ReturnType<typeof setInterval> | null = null;
let refreshHandler: (() => void) | null = null;
let visibilityHandler: (() => void) | null = null;

const isPageHidden = (): boolean =>
    typeof document !== 'undefined' && document.hidden;

export function useDownloader() {
    const { t } = useI18n();
    const toast = useToast();

    const activeDownloads = computed(() =>
        downloads.value.filter(
            (d) =>
                d.status === 'downloading' ||
                d.status === 'queued' ||
                (d.workflow_stage &&
                    d.workflow_stage !== 'ready' &&
                    d.workflow_stage !== 'failed') ||
                d.organize_status === 'in_progress',
        ),
    );

    const completedDownloads = computed(() =>
        downloads.value.filter((d) => d.status === 'completed'),
    );

    const totalSpeedBytesSec = computed(() =>
        downloads.value.reduce(
            (acc, d) =>
                d.status === 'downloading'
                    ? acc + (d.speed_bytes_sec || 0)
                    : acc,
            0,
        ),
    );

    const totalSpeedDownFormatted = computed(() =>
        formatSpeed(totalSpeedBytesSec.value),
    );

    const totalUploadSpeedBytesSec = computed(() =>
        downloads.value.reduce(
            (acc, d) =>
                d.status === 'downloading'
                    ? acc + (d.upload_speed_bytes_sec || 0)
                    : acc,
            0,
        ),
    );

    const totalSpeedUpFormatted = computed(() =>
        formatSpeed(totalUploadSpeedBytesSec.value),
    );

    const getProgressPercent = (item: DownloadItem) => {
        if (item.status === 'completed') return 100;
        if (!item.total_bytes || item.total_bytes <= 0) return 0;
        return Math.min(
            100,
            Math.round((item.downloaded_bytes / item.total_bytes) * 100),
        );
    };

    const getETA = (item: DownloadItem) => {
        if (item.status === 'completed')
            return t('downloader.status_completed');
        if (item.status === 'paused') return t('downloader.status_paused');
        if (item.status === 'queued') return t('downloader.status_in_queue');
        if (item.speed_bytes_sec <= 0)
            return t('downloader.status_calculating');

        const remainingBytes = Math.max(
            0,
            item.total_bytes - item.downloaded_bytes,
        );
        const seconds = Math.ceil(remainingBytes / item.speed_bytes_sec);

        if (seconds < 60) return `${seconds}s`;
        const mins = Math.floor(seconds / 60);
        const secs = seconds % 60;
        return `${mins}m ${secs}s`;
    };

    const seedDownloads = (items: DownloadItem[]): void => {
        downloads.value = withoutPendingDeletes(items);
    };

    const fetchDownloads = async () => {
        try {
            const data = await api.get<DownloadItem[]>(listDownloadsRoute());
            seedDownloads(data);
        } catch {}
    };

    const inspectUrl = async (
        url: string,
        type?: string,
    ): Promise<DownloaderInspection | null> => {
        try {
            return await api.post<DownloaderInspection>(
                inspectDownloadRoute(),
                { url, type },
            );
        } catch (e) {
            console.error('Failed to inspect download url:', e);
        }
        return null;
    };

    const inspectTorrentFile = async (
        file: File,
    ): Promise<DownloaderInspection | null> => {
        try {
            const formData = new FormData();
            formData.append('torrent_file', file);

            return await api.post<DownloaderInspection>(
                inspectDownloadRoute(),
                formData,
            );
        } catch (e) {
            console.error('Failed to inspect uploaded torrent file:', e);
        }
        return null;
    };

    const getSettings =
        async (): Promise<DownloaderSettingsResponse | null> => {
            try {
                return await api.get<DownloaderSettingsResponse>(
                    settingsRoute(),
                );
            } catch {}
            return null;
        };

    const saveSettings = async (
        settings: DownloaderSettings,
    ): Promise<boolean> => {
        try {
            await api.post(saveSettingsRoute(), settings);
            return true;
        } catch {
            return false;
        }
    };

    const processNextChunk = async () => {
        try {
            const data = await api.post<{ downloads?: DownloadItem[] }>(
                processBatchRoute(),
            );
            if (data?.downloads) {
                downloads.value = withoutPendingDeletes(data.downloads);
            }
        } catch {}
    };

    const fetchDaemonStatus = async () => {
        try {
            daemonStatus.value =
                await api.get<DaemonStatus>(daemonStatusRoute());
        } catch {}
    };

    const stopDaemon = async () => {
        try {
            const data = await api.post<{
                success: boolean;
                daemon: DaemonStatus;
            }>(daemonStopRoute());
            daemonStatus.value = data.daemon;
            return true;
        } catch {}
        return false;
    };

    const stopBackgroundWorker = () => {
        if (workerInterval !== null) {
            clearInterval(workerInterval);
            workerInterval = null;
        }
        if (typeof window !== 'undefined' && refreshHandler) {
            window.removeEventListener('downloads:refresh', refreshHandler);
            refreshHandler = null;
        }
        if (typeof document !== 'undefined' && visibilityHandler) {
            document.removeEventListener('visibilitychange', visibilityHandler);
            visibilityHandler = null;
        }
        isWorkerRunning.value = false;
    };

    /**
     * Singleton 1.2s worker (started by the persistent layout). It does no work while
     * the tab is hidden and catches up with a fresh list when the tab becomes visible.
     */
    const startBackgroundWorker = (options?: {
        skipInitialFetch?: boolean;
    }) => {
        if (isWorkerRunning.value || workerInterval !== null) return;
        isWorkerRunning.value = true;
        if (!options?.skipInitialFetch && !isPageHidden()) {
            void fetchDownloads();
        }

        workerInterval = setInterval(() => {
            if (isPageHidden()) {
                return;
            }
            if (activeDownloads.value.length > 0) {
                void processNextChunk();
            }
        }, 1200);

        if (typeof window !== 'undefined' && !refreshHandler) {
            refreshHandler = () => {
                void fetchDownloads();
                void processNextChunk();
            };
            window.addEventListener('downloads:refresh', refreshHandler);
        }

        if (typeof document !== 'undefined' && !visibilityHandler) {
            visibilityHandler = () => {
                if (!document.hidden) {
                    void fetchDownloads();
                }
            };
            document.addEventListener('visibilitychange', visibilityHandler);
        }
    };

    const addDownload = async (
        titleOrPayload: string | NewDownloadPayload,
        legacyMediaType: 'movie' | 'series' | 'subtitle' = 'movie',
        legacySourceUrl?: string,
        legacyDestPath?: string,
    ): Promise<DownloadItem | null> => {
        try {
            const payload: NewDownloadPayload =
                typeof titleOrPayload === 'string'
                    ? {
                          title: titleOrPayload,
                          media_type: legacyMediaType,
                          source_url: legacySourceUrl,
                          destination_path: legacyDestPath,
                      }
                    : { ...titleOrPayload };

            const newItem = await api.post<DownloadItem>(
                storeDownloadRoute(),
                payload,
            );
            downloads.value.unshift(newItem);
            return newItem;
        } catch {}
        return null;
    };

    /**
     * Apply `patch` to the download immediately, send the request, and restore the
     * previous values (with an error toast) if the request fails.
     */
    const runOptimistic = async <T>(
        id: number,
        patch: Partial<DownloadItem>,
        request: () => Promise<T>,
        notifyOnFailure = true,
    ): Promise<T | null> => {
        const item = downloads.value.find((d) => d.id === id);
        const previous: Partial<DownloadItem> = {};
        if (item) {
            for (const key of Object.keys(patch) as (keyof DownloadItem)[]) {
                (previous as Record<string, unknown>)[key] = item[key];
            }
            Object.assign(item, patch);
        }

        try {
            return await request();
        } catch (e) {
            const current = downloads.value.find((d) => d.id === id);
            if (current) {
                Object.assign(current, previous);
            }
            if (notifyOnFailure) {
                toast.error(
                    isHttpError(e) && e.message
                        ? e.message
                        : t('downloader.action_failed'),
                );
            }
            return null;
        }
    };

    const pauseDownload = async (id: number) => {
        await runOptimistic(id, { status: 'paused', speed_bytes_sec: 0 }, () =>
            api.post(pauseRoute(id)),
        );
    };

    const stopDownload = async (id: number) => {
        await runOptimistic(id, { status: 'paused', speed_bytes_sec: 0 }, () =>
            api.post(stopRoute(id)),
        );
    };

    const resumeDownload = async (id: number) => {
        await runOptimistic(id, { status: 'downloading' }, () =>
            api.post(resumeRoute(id)),
        );
    };

    const retryDownload = async (id: number) => {
        await runOptimistic(
            id,
            { downloaded_bytes: 0, status: 'downloading' },
            () => api.post(retryRoute(id)),
        );
    };

    /**
     * Organize a completed download. Rolls the optimistic stage back on failure and
     * returns null so the caller can report it.
     */
    const organizeDownload = async (
        id: number,
    ): Promise<OrganizeDownloadResult | null> => {
        const data = await runOptimistic(
            id,
            { workflow_stage: 'organizing', organize_status: 'in_progress' },
            () => api.post<OrganizeDownloadResult>(organizeRoute(id)),
            false,
        );
        if (data?.item) {
            const item = downloads.value.find((d) => d.id === id);
            if (item) {
                Object.assign(item, data.item);
            }
        }
        return data;
    };

    /**
     * Optimistically remove a download, offer an undo toast, and only send the
     * DELETE once the undo window has passed. Rolls back if the request fails.
     */
    const deleteDownload = (id: number): void => {
        const index = downloads.value.findIndex((d) => d.id === id);
        if (index === -1 || pendingDeleteTimers.has(id)) {
            return;
        }

        const removedItem = downloads.value[index];
        downloads.value = downloads.value.filter((d) => d.id !== id);

        const restore = () => {
            if (downloads.value.some((d) => d.id === id)) {
                return;
            }
            const next = [...downloads.value];
            next.splice(Math.min(index, next.length), 0, removedItem);
            downloads.value = next;
        };

        const timer = setTimeout(async () => {
            pendingDeleteTimers.delete(id);
            try {
                await api.delete(destroyRoute(id));
            } catch (err) {
                console.error('Failed to delete download', err);
                restore();
                toast.error(t('downloader.delete_failed'));
            }
        }, DELETE_UNDO_WINDOW_MS);

        pendingDeleteTimers.set(id, timer);

        const toastId = toast.show(t('downloader.download_removed'), 'info', {
            duration: DELETE_UNDO_WINDOW_MS,
            action: {
                label: t('downloader.undo'),
                onClick: () => {
                    clearTimeout(timer);
                    pendingDeleteTimers.delete(id);
                    restore();
                    toast.dismiss(toastId);
                },
            },
        });
    };

    return {
        downloads,
        activeDownloads,
        completedDownloads,
        totalSpeedDownFormatted,
        totalSpeedUpFormatted,
        formatBytes,
        getProgressPercent,
        getETA,
        fetchDownloads,
        seedDownloads,
        inspectUrl,
        inspectTorrentFile,
        getSettings,
        saveSettings,
        startBackgroundWorker,
        stopBackgroundWorker,
        addDownload,
        pauseDownload,
        stopDownload,
        resumeDownload,
        retryDownload,
        organizeDownload,
        deleteDownload,
        daemonStatus,
        fetchDaemonStatus,
        stopDaemon,
    };
}
