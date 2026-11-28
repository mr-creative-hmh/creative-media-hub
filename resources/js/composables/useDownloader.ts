import { ref, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { formatBytes, formatSpeed } from '@/lib/formatters';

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
    torrent_files?: any;
    selected_files?: any[] | null;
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
const daemonStatus = ref<any>(null);
let workerInterval: ReturnType<typeof setInterval> | null = null;
let refreshHandler: (() => void) | null = null;
let visibilityHandler: (() => void) | null = null;

export function useDownloader() {
    const { isRTL, t } = useI18n();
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
            return isRTL.value ? 'مكتمل' : 'Completed';
        if (item.status === 'paused') return isRTL.value ? 'متوقف' : 'Paused';
        if (item.status === 'queued')
            return isRTL.value ? 'في الانتظار' : 'In Queue';
        if (item.speed_bytes_sec <= 0)
            return isRTL.value ? 'جاري الحساب...' : 'Calculating...';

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

    const fetchDownloads = async () => {
        try {
            const res = await fetch('/api/downloads/list');
            if (res.ok) {
                const data = await res.json();
                downloads.value = withoutPendingDeletes(data);
            }
        } catch {}
    };

    const inspectUrl = async (
        url: string,
        type?: string,
    ): Promise<DownloaderInspection | null> => {
        try {
            const res = await fetch('/api/downloads/inspect', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
                body: JSON.stringify({ url, type }),
            });
            if (res.ok) {
                return await res.json();
            }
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

            const res = await fetch('/api/downloads/inspect', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
                body: formData,
            });
            if (res.ok) {
                return await res.json();
            }
        } catch (e) {
            console.error('Failed to inspect uploaded torrent file:', e);
        }
        return null;
    };

    const getSettings = async () => {
        try {
            const res = await fetch('/api/downloads/settings');
            if (res.ok) {
                return await res.json();
            }
        } catch {}
        return null;
    };

    const saveSettings = async (settings: any) => {
        try {
            const res = await fetch('/api/downloads/settings', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
                body: JSON.stringify(settings),
            });
            return res.ok;
        } catch {
            return false;
        }
    };

    const processNextChunk = async () => {
        try {
            const res = await fetch('/api/downloads/process-batch', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
            });
            if (res.ok) {
                const data = await res.json();
                if (data.downloads) {
                    downloads.value = withoutPendingDeletes(data.downloads);
                }
            }
        } catch {}
    };

    const fetchDaemonStatus = async () => {
        try {
            const res = await fetch('/api/downloads/daemon/status');
            if (res.ok) {
                daemonStatus.value = await res.json();
            }
        } catch {}
    };

    const stopDaemon = async () => {
        try {
            const res = await fetch('/api/downloads/daemon/stop', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
            });
            if (res.ok) {
                const data = await res.json();
                daemonStatus.value = data.daemon;
                return true;
            }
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

    const startBackgroundWorker = () => {
        if (isWorkerRunning.value || workerInterval !== null) return;
        isWorkerRunning.value = true;
        void fetchDownloads();

        workerInterval = setInterval(() => {
            if (typeof document !== 'undefined' && document.hidden) {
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
        titleOrPayload:
            | string
            | {
                  title: string;
                  media_type?: 'movie' | 'series' | 'subtitle';
                  source_url?: string;
                  destination_path?: string;
                  destination_folder?: string;
                  download_type?: 'direct' | 'torrent';
                  selected_files?: any[];
                  torrent_files?: any[];
                  info_hash?: string;
              },
        legacyMediaType: 'movie' | 'series' | 'subtitle' = 'movie',
        legacySourceUrl?: string,
        legacyDestPath?: string,
    ) => {
        try {
            let payload: any = {};
            if (typeof titleOrPayload === 'string') {
                payload = {
                    title: titleOrPayload,
                    media_type: legacyMediaType,
                    source_url: legacySourceUrl,
                    destination_path: legacyDestPath,
                };
            } else {
                payload = { ...titleOrPayload };
            }

            const res = await fetch('/api/downloads', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
                body: JSON.stringify(payload),
            });
            if (res.ok) {
                const newItem = await res.json();
                downloads.value.unshift(newItem);
                return newItem;
            }
        } catch {}
        return null;
    };

    const pauseDownload = async (id: number) => {
        const item = downloads.value.find((d) => d.id === id);
        if (item) {
            item.status = 'paused';
            item.speed_bytes_sec = 0;
        }
        await fetch(`/api/downloads/${id}/pause`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    (document.querySelector('meta[name="csrf-token"]') as any)
                        ?.content || '',
            },
        });
    };

    const stopDownload = async (id: number) => {
        const item = downloads.value.find((d) => d.id === id);
        if (item) {
            item.status = 'paused';
            item.speed_bytes_sec = 0;
        }
        await fetch(`/api/downloads/${id}/stop`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    (document.querySelector('meta[name="csrf-token"]') as any)
                        ?.content || '',
            },
        });
    };

    const resumeDownload = async (id: number) => {
        const item = downloads.value.find((d) => d.id === id);
        if (item) {
            item.status = 'downloading';
        }
        await fetch(`/api/downloads/${id}/resume`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    (document.querySelector('meta[name="csrf-token"]') as any)
                        ?.content || '',
            },
        });
    };

    const retryDownload = async (id: number) => {
        const item = downloads.value.find((d) => d.id === id);
        if (item) {
            item.downloaded_bytes = 0;
            item.status = 'downloading';
        }
        await fetch(`/api/downloads/${id}/retry`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    (document.querySelector('meta[name="csrf-token"]') as any)
                        ?.content || '',
            },
        });
    };

    const organizeDownload = async (id: number) => {
        const item = downloads.value.find((d) => d.id === id);
        if (item) {
            item.workflow_stage = 'organizing';
            item.organize_status = 'in_progress';
        }
        try {
            const res = await fetch(`/api/downloads/${id}/organize`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as any
                        )?.content || '',
                },
            });
            if (res.ok) {
                const data = await res.json();
                if (data.item && item) {
                    Object.assign(item, data.item);
                }
                return data;
            }
        } catch (e) {
            console.error('Failed to organize download:', e);
        }
        return null;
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
                const res = await fetch(`/api/downloads/${id}`, {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN':
                            (
                                document.querySelector(
                                    'meta[name="csrf-token"]',
                                ) as any
                            )?.content || '',
                    },
                });

                if (!res.ok) {
                    throw new Error(
                        `Failed to delete download: HTTP ${res.status}`,
                    );
                }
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
