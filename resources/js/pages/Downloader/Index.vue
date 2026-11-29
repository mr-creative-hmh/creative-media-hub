<script setup lang="ts">
import { ref, computed, watch, onMounted, defineAsyncComponent } from 'vue';

const { play } = usePlayer();
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { formatSpeed } from '@/lib/formatters';
import {
    useDownloader,
    DownloadItem,
    DownloaderInspection,
    TorrentFileItem,
    TorrentTreeNode,
} from '@/composables/useDownloader';
import { usePlayer } from '@/composables/usePlayer';
import PageBanner from '@/components/common/PageBanner.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import TorrentTreeItem from '@/components/downloader/TorrentTreeItem.vue';

const FastOrganizeModal = defineAsyncComponent(
    () => import('@/components/scout/FastOrganizeModal.vue'),
);
import {
    DownloadCloud,
    Plus,
    CheckCircle2,
    ArrowDown,
    ArrowUp,
    Play,
    Pause,
    Trash2,
    FolderSync,
    Sparkles,
    HelpCircle,
    Info,
    HardDrive,
    ShieldCheck,
    Film,
    Tv,
    Radio,
    Clock,
    RotateCcw,
    AlertTriangle,
    ExternalLink,
    Settings,
    Check,
    Folder,
    FolderOpen,
    FolderTree,
    ListFilter,
    Magnet,
    Zap,
    FileText,
    File,
    FileUp,
    CheckSquare,
    MinusSquare,
    Square,
    ChevronDown,
    ChevronUp,
    Copy,
    Eye,
    Layers,
    Activity,
    PlayCircle,
    FolderCheck,
} from '@lucide/vue';

const props = defineProps<{
    initialDownloads?: DownloadItem[];
    destinations?: {
        movies: string;
        series: string;
        default: string;
    };
    settings?: {
        default_download_path: string;
        movies_download_path: string;
        series_download_path: string;
        max_concurrent_downloads: number;
        download_speed_limit_kb: number;
    };
}>();

const { t, isRTL } = useI18n();
const toast = useToast();
const {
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
} = useDownloader();

type DownloadFilter = 'all' | 'downloading' | 'paused' | 'completed';

const activeFilter = ref<DownloadFilter>('all');
const downloadFilters: { id: DownloadFilter; labelKey: string }[] = [
    { id: 'all', labelKey: 'downloader.filter_all' },
    { id: 'downloading', labelKey: 'downloader.filter_downloading' },
    { id: 'paused', labelKey: 'downloader.filter_paused' },
    { id: 'completed', labelKey: 'downloader.filter_completed' },
];
const showAddModal = ref(false);
const showExplainModal = ref(false);
const showSettingsModal = ref(false);
const showFastOrganize = ref(false);

// New Download Form State
const downloadMode = ref<'direct' | 'torrent'>('torrent');
const newTitle = ref('');
const newUrl = ref('');
const newType = ref<'movie' | 'series' | 'subtitle'>('movie');
const destinationType = ref<'default' | 'custom'>('default');
const customFolder = ref('');
const isInspecting = ref(false);
const isUploadingTorrent = ref(false);
const isSubmitting = ref(false);
const inspectionData = ref<DownloaderInspection | null>(null);
const selectedFileIndexes = ref<number[]>([]);
const viewMode = ref<'tree' | 'flat'>('tree');
const torrentFileInputRef = ref<HTMLInputElement | null>(null);

// Downloader Settings State
const settingsForm = ref({
    default_download_path:
        props.settings?.default_download_path || 'H:\\Entertainment\\Downloads',
    movies_download_path:
        props.settings?.movies_download_path ||
        props.destinations?.movies ||
        'H:\\Entertainment\\Movies',
    series_download_path:
        props.settings?.series_download_path ||
        props.destinations?.series ||
        'H:\\Entertainment\\TV Shows',
    max_concurrent_downloads: props.settings?.max_concurrent_downloads || 3,
    download_speed_limit_kb: props.settings?.download_speed_limit_kb || 0,
});
const isSavingSettings = ref(false);

onMounted(() => {
    fetchDaemonStatus();
    if (
        props.initialDownloads &&
        props.initialDownloads.length > 0 &&
        downloads.value.length === 0
    ) {
        downloads.value = props.initialDownloads;
    }
    fetchDownloads();
});

const filteredItems = computed(() => {
    if (activeFilter.value === 'all') return downloads.value;
    if (activeFilter.value === 'downloading') {
        return downloads.value.filter(
            (d) => d.status === 'downloading' || d.status === 'queued',
        );
    }
    return downloads.value.filter((d) => d.status === activeFilter.value);
});

const currentPage = ref(1);
const perPage = ref(10);

watch(activeFilter, () => {
    currentPage.value = 1;
});

const paginatedDownloads = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredItems.value.slice(start, start + perPage.value);
});

const defaultTargetFolder = computed(() => {
    if (newType.value === 'series') {
        return (
            settingsForm.value.series_download_path ||
            props.destinations?.series ||
            'H:\\Entertainment\\TV Shows'
        );
    }
    return (
        settingsForm.value.movies_download_path ||
        props.destinations?.movies ||
        'H:\\Entertainment\\Movies'
    );
});

const effectiveFolder = computed(() => {
    if (destinationType.value === 'custom' && customFolder.value.trim()) {
        return customFolder.value.trim();
    }
    return defaultTargetFolder.value;
});

// Expandable Details State & Diagnostics Actions
const expandedDetails = ref<Record<number, boolean>>({});
const copiedHash = ref<string | null>(null);

function toggleDetails(id: number) {
    expandedDetails.value[id] = !expandedDetails.value[id];
}

async function copyInfoHash(hash: string) {
    try {
        await navigator.clipboard.writeText(hash);
        copiedHash.value = hash;
        setTimeout(() => {
            if (copiedHash.value === hash) copiedHash.value = null;
        }, 2500);
        toast.success(t('downloader.infohash_copied_to_clipboard'));
    } catch {
        // fallback
    }
}

const STAGES = [
    'downloading',
    'verifying',
    'organizing',
    'scanning',
    'ready',
] as const;

/**
 * Translate a status/stage value, falling back to the raw value for unknown ones.
 */
function translateOrRaw(group: 'stages' | 'statuses', value: string): string {
    const key = `downloader.${group}.${value}`;
    const label = t(key);

    return label === key ? value : label;
}

function getStageIndex(stage?: string | null): number {
    if (!stage) return 0;
    const idx = STAGES.indexOf(stage as (typeof STAGES)[number]);
    return idx >= 0 ? idx : 0;
}

function getStageState(
    item: DownloadItem,
    stage: (typeof STAGES)[number],
): 'completed' | 'active' | 'pending' | 'failed' {
    if (item.status === 'failed') {
        return item.workflow_stage === stage
            ? 'failed'
            : getStageIndex(item.workflow_stage) > getStageIndex(stage)
              ? 'completed'
              : 'pending';
    }

    if (
        item.workflow_stage === 'ready' ||
        (item.status === 'completed' && !item.workflow_stage)
    ) {
        return 'completed';
    }

    const currentIdx = getStageIndex(item.workflow_stage || 'downloading');
    const stageIdx = getStageIndex(stage);

    if (stageIdx < currentIdx) return 'completed';
    if (stageIdx === currentIdx)
        return item.status === 'downloading' || item.status === 'completed'
            ? 'active'
            : 'pending';
    return 'pending';
}

function getItemWatchUrl(item: DownloadItem): string | null {
    if (!item.indexed_id) return null;
    return item.media_type === 'series'
        ? `/series/${item.indexed_id}`
        : `/movies/${item.indexed_id}`;
}

const organizingIds = ref<Record<number, boolean>>({});

const handleOrganize = async (item: DownloadItem) => {
    organizingIds.value[item.id] = true;
    try {
        const res = await organizeDownload(item.id);
        if (
            res &&
            (res.success ||
                res.workflow_stage === 'ready' ||
                res.organize_status === 'completed')
        ) {
            toast.success(
                t('downloader.successfully_organized_and_indexed_into_library'),
            );
        } else {
            toast.error(res?.error || t('downloader.could_not_organize_media'));
        }
    } catch (e) {
        toast.error(
            (e instanceof Error && e.message) || t('downloader.organize_error'),
        );
    } finally {
        organizingIds.value[item.id] = false;
        await fetchDownloads();
    }
};

const handleStop = async (item: DownloadItem) => {
    await stopDownload(item.id);
    await fetchDownloads();
    toast.info(t('downloader.download_stopped'));
};

const getItemFiles = (item: DownloadItem) => {
    const tf = item.torrent_files;
    let rawFiles: any[] = [];
    if (
        tf &&
        Array.isArray(tf.detailed_files) &&
        tf.detailed_files.length > 0
    ) {
        rawFiles = tf.detailed_files;
    } else if (tf && Array.isArray(tf.files) && tf.files.length > 0) {
        rawFiles = tf.files;
    } else if (Array.isArray(tf) && tf.length > 0) {
        rawFiles = tf;
    }

    if (rawFiles.length === 0) {
        const total = item.total_bytes || 0;
        const downloaded =
            item.status === 'completed' ? total : item.downloaded_bytes || 0;
        const pct =
            item.status === 'completed'
                ? 100
                : total > 0
                  ? Math.min(100, Math.round((downloaded / total) * 100))
                  : 0;
        const fileName = item.destination_path
            ? item.destination_path.split(/[\\/]/).pop()
            : item.title || 'Media File';

        return [
            {
                index: 1,
                path: fileName || 'Media File',
                name: fileName || 'Media File',
                length: total,
                completedLength: downloaded,
                percent: pct,
                selected: true,
            },
        ];
    }

    return rawFiles.map((f: any, idx: number) => {
        const length = Number(f.length ?? f.size ?? 0);
        let completedLength = Number(
            f.completedLength ?? f.completed_length ?? 0,
        );
        if (
            item.status === 'completed' &&
            completedLength === 0 &&
            length > 0
        ) {
            completedLength = length;
        }
        let percent = f.percent ?? f.progress_percent;
        if (percent === undefined || percent === null) {
            percent =
                length > 0
                    ? Math.min(
                          100,
                          Math.round((completedLength / length) * 100),
                      )
                    : item.status === 'completed'
                      ? 100
                      : 0;
        }
        const filePath = f.path || f.name || f.filename || `File ${idx + 1}`;
        const fileName =
            f.name ||
            f.filename ||
            filePath.split(/[\\/]/).pop() ||
            `File ${idx + 1}`;

        return {
            index: f.index ?? idx + 1,
            path: filePath,
            name: fileName,
            length,
            completedLength,
            percent: Math.min(100, Math.max(0, Number(percent) || 0)),
            selected: f.selected !== false,
        };
    });
};

interface DownloadLogEntry {
    time: string;
    stage: string;
    message: string;
    level: string;
}

const getItemLogs = (item: DownloadItem): DownloadLogEntry[] => {
    const tfLogs = item.torrent_files?.logs;
    if (Array.isArray(tfLogs) && tfLogs.length > 0) {
        return tfLogs;
    }
    const synthetic: DownloadLogEntry[] = [];
    if (item.created_at) {
        synthetic.push({
            time: new Date(item.created_at).toLocaleTimeString([], {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
            }),
            stage: 'download',
            message: 'Task created and queued for downloading.',
            level: 'info',
        });
    }
    if (item.downloaded_bytes > 0) {
        synthetic.push({
            time: item.updated_at
                ? new Date(item.updated_at).toLocaleTimeString([], {
                      hour: '2-digit',
                      minute: '2-digit',
                      second: '2-digit',
                  })
                : '--:--',
            stage: 'download',
            message:
                item.status === 'completed'
                    ? `Download payload finished (${formatBytes(item.total_bytes || item.downloaded_bytes)}).`
                    : `Downloading (${formatBytes(item.downloaded_bytes)} / ${formatBytes(item.total_bytes)}).`,
            level: item.status === 'completed' ? 'success' : 'info',
        });
    }
    if (item.organized_path) {
        synthetic.push({
            time: '--:--',
            stage: 'organize',
            message: `Organized and moved to: ${item.organized_path}`,
            level: 'success',
        });
    }
    if (item.indexed_id) {
        synthetic.push({
            time: '--:--',
            stage: 'scan',
            message: `Scanned & indexed into Virtual Library (MediaItem #${item.indexed_id}).`,
            level: 'success',
        });
    }
    if (item.workflow_stage === 'ready') {
        synthetic.push({
            time: '--:--',
            stage: 'ready',
            message: 'Media item is ready to stream!',
            level: 'success',
        });
    } else if (item.error_details) {
        synthetic.push({
            time: '--:--',
            stage: 'error',
            message: item.error_details,
            level: 'error',
        });
    }
    return synthetic;
};

// Auto or Manual URL Inspect
const handleInspectUrl = async () => {
    if (!newUrl.value.trim()) return;
    isInspecting.value = true;
    try {
        const res = await inspectUrl(newUrl.value.trim(), downloadMode.value);
        if (res) {
            applyInspectionResult(res);
        }
    } finally {
        isInspecting.value = false;
    }
};

const triggerTorrentFileInput = () => {
    if (torrentFileInputRef.value) {
        torrentFileInputRef.value.click();
    }
};

const handleTorrentFileChange = async (event: Event) => {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    if (!file) return;

    isUploadingTorrent.value = true;
    try {
        const res = await inspectTorrentFile(file);
        if (res) {
            applyInspectionResult(res);
            toast.success(
                t('downloader.torrent_file_inspected_and_folder_hierarchy'),
                t('downloader.inspected'),
            );
        } else {
            toast.error(
                t('downloader.failed_to_parse_torrent_file_please'),
                t('downloader.error'),
            );
        }
    } catch (err) {
        toast.error(
            (err instanceof Error && err.message) ||
                t('downloader.torrent_parse_error'),
        );
    } finally {
        isUploadingTorrent.value = false;
        // Reset file input so user can re-select the same file if needed
        if (target) target.value = '';
    }
};

const applyInspectionResult = (res: DownloaderInspection) => {
    inspectionData.value = res;
    downloadMode.value = res.download_type || 'torrent';
    if (res.title && (!newTitle.value || newTitle.value.trim() === '')) {
        newTitle.value = res.title;
    }
    if (res.media_type) {
        newType.value = res.media_type;
    }
    // Select video files by default
    const videoIndexes = res.files
        .filter((f) => f.is_video || f.selected)
        .map((f) => f.index);

    if (videoIndexes.length > 0) {
        selectedFileIndexes.value = videoIndexes;
    } else if (res.files.length > 0) {
        // Fallback: select all files
        selectedFileIndexes.value = res.files.map((f) => f.index);
    }
    // Default to tree view if tree nodes exist
    if (res.tree && res.tree.length > 0) {
        viewMode.value = 'tree';
    } else {
        viewMode.value = 'flat';
    }
};

const handleUrlPasteOrChange = () => {
    const url = newUrl.value.trim();
    if (url.startsWith('magnet:') || url.endsWith('.torrent')) {
        downloadMode.value = 'torrent';
    }
    if (url.length > 10) {
        handleInspectUrl();
    }
};

const selectAllFiles = () => {
    if (!inspectionData.value) return;
    selectedFileIndexes.value = inspectionData.value.files.map((f) => f.index);
};

const selectVideosOnly = () => {
    if (!inspectionData.value) return;
    const vids = inspectionData.value.files
        .filter((f) => f.is_video)
        .map((f) => f.index);
    selectedFileIndexes.value =
        vids.length > 0 ? vids : inspectionData.value.files.map((f) => f.index);
};

const clearAllFiles = () => {
    selectedFileIndexes.value = [];
};

const toggleFileSelection = (idx: number) => {
    if (selectedFileIndexes.value.includes(idx)) {
        selectedFileIndexes.value = selectedFileIndexes.value.filter(
            (i) => i !== idx,
        );
    } else {
        selectedFileIndexes.value.push(idx);
    }
};

const handleToggleFolder = (indexes: number[], targetState: boolean) => {
    if (targetState) {
        const toAdd = indexes.filter(
            (i) => !selectedFileIndexes.value.includes(i),
        );
        selectedFileIndexes.value = [...selectedFileIndexes.value, ...toAdd];
    } else {
        selectedFileIndexes.value = selectedFileIndexes.value.filter(
            (i) => !indexes.includes(i),
        );
    }
};

const selectedTotalBytes = computed(() => {
    if (!inspectionData.value) return 0;
    return inspectionData.value.files
        .filter((f) => selectedFileIndexes.value.includes(f.index))
        .reduce((sum, f) => sum + (f.size || 0), 0);
});

const handleAddSubmit = async () => {
    if (!newTitle.value.trim()) return;
    isSubmitting.value = true;
    try {
        await addDownload({
            title: newTitle.value.trim(),
            media_type: newType.value,
            source_url: newUrl.value.trim() || undefined,
            download_type: downloadMode.value,
            destination_folder: effectiveFolder.value,
            selected_files: selectedFileIndexes.value,
            torrent_files: inspectionData.value?.files || undefined,
            info_hash: inspectionData.value?.info_hash || undefined,
        });

        newTitle.value = '';
        newUrl.value = '';
        inspectionData.value = null;
        selectedFileIndexes.value = [];
        showAddModal.value = false;
    } finally {
        isSubmitting.value = false;
    }
};

const handleSaveSettings = async () => {
    isSavingSettings.value = true;
    try {
        const ok = await saveSettings(settingsForm.value);
        if (ok) {
            toast.success(
                t('downloader.downloader_settings_saved_successfully'),
                t('downloader.saved'),
            );
            showSettingsModal.value = false;
        }
    } finally {
        isSavingSettings.value = false;
    }
};
</script>

<template>
    <div>
        <Head :title="t('nav.downloads')" />
        <!-- Top Header & Metrics -->
        <PageBanner
            :icon="DownloadCloud"
            :title="t('nav.downloads')"
            :description="
                t('downloader.high_speed_background_downloads_selective_folder')
            "
            class="mb-8"
        >
            <template #meta>
                <!-- Daemon Engine Status Pill -->
                <div
                    v-if="daemonStatus"
                    class="cf-glass inline-flex items-center gap-2 rounded-full border px-3 py-1 font-mono text-xs tabular-nums"
                    :class="
                        daemonStatus.running
                            ? 'border-primary/40 bg-primary/10 text-primary'
                            : 'border-border/80 text-muted-foreground'
                    "
                >
                    <span
                        class="size-2 rounded-full"
                        :class="
                            daemonStatus.running
                                ? 'bg-primary animate-pulse'
                                : 'bg-muted-foreground'
                        "
                    ></span>
                    <span class="font-sans font-bold">{{
                        t('downloader.engine')
                    }}</span>
                    <span>{{
                        daemonStatus.running
                            ? daemonStatus.pids?.length > 0
                                ? `PID ${daemonStatus.pids[0]}`
                                : 'Active'
                            : t('downloader.idle')
                    }}</span>
                    <button
                        v-if="
                            daemonStatus.running && activeDownloads.length === 0
                        "
                        type="button"
                        @click="stopDaemon"
                        class="ms-1 cursor-pointer rounded-full border border-red-500/40 bg-red-500/20 px-2 py-0.5 text-[10px] font-bold text-red-300 transition hover:bg-red-500/30"
                        :title="t('downloader.stop_engine_and_free_ram')"
                    >
                        {{ t('downloader.stop') }}
                    </button>
                </div>
            </template>

            <template #actions>
                <!-- Primary CTA: Add Download -->
                <button
                    type="button"
                    @click="showAddModal = true"
                    class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-5 py-2.5 text-xs font-black shadow-lg transition hover:brightness-105 active:scale-95"
                >
                    <Plus class="size-4" />
                    <span>{{ t('downloader.add_download') }}</span>
                </button>

                <!-- Secondary CTA: Organize & Scan -->
                <button
                    type="button"
                    @click="showFastOrganize = true"
                    class="cf-glass border-success-500/35 text-success-300 hover:border-success-400/60 hover:bg-success-500/15 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2.5 text-xs font-bold shadow-sm transition active:scale-95"
                    :title="t('scout.organize_and_scan_help')"
                >
                    <FolderSync class="text-success-400 size-4" />
                    <span>{{ t('scout.organize_and_scan') }}</span>
                </button>

                <!-- Utility Icon Button: Settings -->
                <button
                    type="button"
                    @click="showSettingsModal = true"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex size-10 cursor-pointer items-center justify-center rounded-xl border shadow-sm transition active:scale-95"
                    :title="t('downloader.downloader_settings')"
                    :aria-label="t('downloader.downloader_settings')"
                >
                    <Settings class="text-primary size-4" />
                </button>

                <!-- Utility Icon Button: Guide -->
                <button
                    type="button"
                    @click="showExplainModal = true"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex size-10 cursor-pointer items-center justify-center rounded-xl border shadow-sm transition active:scale-95"
                    :title="t('downloader.engine_guide')"
                    :aria-label="t('downloader.engine_guide')"
                >
                    <HelpCircle class="text-primary size-4" />
                </button>
            </template>
        </PageBanner>

        <!-- Real-Time Bandwidth & Queue Metrics Bar -->
        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div
                class="cf-glass border-primary/30 bg-primary/5 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
            >
                <div>
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('downloader.download_speed') }}</span
                    >
                    <span
                        class="text-primary mt-1 block font-mono text-xl font-black"
                        >{{ totalSpeedDownFormatted }}</span
                    >
                </div>
                <div
                    class="bg-primary/15 text-primary flex size-9 items-center justify-center rounded-xl"
                >
                    <ArrowDown class="size-4" />
                </div>
            </div>

            <div
                class="cf-glass border-border/80 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
            >
                <div>
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('downloader.seeding_speed') }}</span
                    >
                    <span
                        class="text-foreground mt-1 block font-mono text-xl font-black"
                        >{{ totalSpeedUpFormatted }}</span
                    >
                </div>
                <div
                    class="bg-primary/15 text-primary flex size-9 items-center justify-center rounded-xl"
                >
                    <ArrowUp class="size-4" />
                </div>
            </div>

            <div
                class="cf-glass border-success-500/30 bg-success-500/5 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
            >
                <div>
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('downloader.active_jobs') }}</span
                    >
                    <span
                        class="text-success-400 mt-1 block font-mono text-xl font-black"
                        >{{ activeDownloads.length }}</span
                    >
                </div>
                <div
                    class="bg-success-500/20 text-success-400 flex size-9 items-center justify-center rounded-xl"
                >
                    <Radio class="size-4" />
                </div>
            </div>

            <div
                class="cf-glass border-border/80 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
            >
                <div>
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('downloader.completed') }}</span
                    >
                    <span
                        class="text-foreground mt-1 block font-mono text-xl font-black"
                        >{{ completedDownloads.length }}</span
                    >
                </div>
                <div
                    class="bg-muted text-foreground flex size-9 items-center justify-center rounded-xl"
                >
                    <CheckCircle2 class="size-4" />
                </div>
            </div>
        </div>

        <!-- Filter Pills Bar -->
        <div class="mb-6 flex items-center gap-2 overflow-x-auto pb-2">
            <button
                v-for="filter in downloadFilters"
                :key="filter.id"
                type="button"
                @click="activeFilter = filter.id"
                class="min-h-10 shrink-0 cursor-pointer rounded-full border px-4 py-2 text-xs font-bold transition active:scale-95"
                :class="
                    activeFilter === filter.id
                        ? 'border-primary bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                        : 'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                "
            >
                {{ t(filter.labelKey) }}
            </button>
        </div>

        <!-- Downloads Table / Cards -->
        <div
            v-if="filteredItems.length === 0"
            class="cf-glass border-border/80 space-y-4 rounded-3xl border p-12 text-center"
        >
            <DownloadCloud class="text-muted-foreground mx-auto size-12" />
            <h3 class="text-foreground text-base font-bold">
                {{ t('downloader.no_downloads_in_this_view') }}
            </h3>
            <p class="text-muted-foreground mx-auto max-w-sm text-xs">
                {{ t('downloader.add_a_torrent_file_magnet_link') }}
            </p>
        </div>

        <div v-else class="space-y-4">
            <div
                v-for="item in paginatedDownloads"
                :key="item.id"
                class="cf-glass border-border/80 hover:border-primary/45 group relative space-y-4 overflow-hidden rounded-2xl border p-5 tabular-nums transition"
            >
                <!-- Top Row: Icon, Title, Status Badges & Action Buttons -->
                <div
                    class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3.5">
                        <div
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border shadow-inner"
                            :class="
                                item.media_type === 'series'
                                    ? 'border-indigo-500/30 bg-indigo-500/10 text-indigo-400'
                                    : 'border-accent-500/30 bg-accent-500/10 text-accent-400'
                            "
                        >
                            <Magnet
                                v-if="item.download_type === 'torrent'"
                                class="h-5 w-5 text-purple-400"
                            />
                            <Tv
                                v-else-if="item.media_type === 'series'"
                                class="h-5 w-5"
                            />
                            <Film v-else class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2">
                                <h4
                                    class="max-w-lg truncate text-sm font-extrabold text-white sm:text-base"
                                    :title="item.title"
                                >
                                    {{ item.title }}
                                </h4>
                                <span
                                    class="rounded-full px-2 py-0.5 font-mono text-[10px] font-bold tracking-wider uppercase"
                                    :class="{
                                        'border-accent-500/30 bg-accent-500/20 text-accent-300 border':
                                            item.status === 'downloading',
                                        'border-success-500/30 bg-success-500/20 text-success-300 border':
                                            item.status === 'completed',
                                        'border-warning-500/30 bg-warning-500/20 text-warning-300 border':
                                            item.status === 'paused',
                                        'border border-blue-500/30 bg-blue-500/20 text-blue-300':
                                            item.status === 'queued',
                                        'border-danger-500/30 bg-danger-500/20 text-danger-300 border':
                                            item.status === 'failed',
                                    }"
                                >
                                    {{
                                        translateOrRaw('statuses', item.status)
                                    }}
                                </span>
                                <span
                                    v-if="item.download_type === 'torrent'"
                                    class="rounded-md border border-purple-500/30 bg-purple-500/20 px-2 py-0.5 font-mono text-[10px] font-bold text-purple-300"
                                >
                                    🧲 Torrent
                                </span>

                                <!-- Live Seeder / Peer Pills -->
                                <span
                                    v-if="
                                        item.download_type === 'torrent' &&
                                        (item.status === 'downloading' ||
                                            item.status === 'paused')
                                    "
                                    class="flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold"
                                    :class="
                                        (item.num_seeders || 0) > 0
                                            ? 'border-success-500/30 bg-success-500/10 text-success-300'
                                            : 'text-muted-foreground border-slate-700 bg-slate-800'
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            (item.num_seeders || 0) > 0
                                                ? 'bg-success-400 animate-pulse'
                                                : 'bg-slate-500'
                                        "
                                    ></span>
                                    <span
                                        >{{ item.num_seeders || 0 }}
                                        {{ t('downloader.seeds') }}</span
                                    >
                                </span>

                                <span
                                    v-if="
                                        item.download_type === 'torrent' &&
                                        (item.status === 'downloading' ||
                                            item.status === 'paused')
                                    "
                                    class="flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold"
                                    :class="
                                        (item.connections || 0) > 0
                                            ? 'border-accent-500/30 bg-accent-500/10 text-accent-300'
                                            : 'text-muted-foreground border-slate-700 bg-slate-800'
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            (item.connections || 0) > 0
                                                ? 'bg-accent-400'
                                                : 'bg-slate-500'
                                        "
                                    ></span>
                                    <span
                                        >{{ item.connections || 0 }}
                                        {{ t('downloader.peers') }}</span
                                    >
                                </span>
                            </div>

                            <!-- Progress Bar & Specs -->
                            <div class="max-w-2xl space-y-1.5">
                                <div
                                    class="bg-muted h-2 w-full overflow-hidden rounded-full shadow-inner"
                                >
                                    <div
                                        class="relative h-full rounded-full transition-all duration-300"
                                        :class="
                                            item.status === 'completed'
                                                ? 'bg-success-400 shadow-success-400/50 shadow-sm'
                                                : 'bg-primary'
                                        "
                                        :style="{
                                            width: `${getProgressPercent(item)}%`,
                                        }"
                                    ></div>
                                </div>

                                <div
                                    class="text-muted-foreground flex flex-wrap items-center gap-3 font-mono text-[11px]"
                                >
                                    <span
                                        >{{
                                            formatBytes(
                                                item.status === 'completed'
                                                    ? item.downloaded_bytes ||
                                                          item.total_bytes
                                                    : item.downloaded_bytes,
                                            )
                                        }}
                                        /
                                        {{ formatBytes(item.total_bytes) }} ({{
                                            getProgressPercent(item)
                                        }}%)</span
                                    >
                                    <span>•</span>
                                    <span
                                        v-if="item.status === 'downloading'"
                                        class="text-accent-300 font-bold"
                                    >
                                        ⚡ ⬇
                                        {{ formatSpeed(item.speed_bytes_sec) }}
                                    </span>
                                    <span
                                        v-if="
                                            item.status === 'downloading' &&
                                            (item.upload_speed_bytes_sec || 0) >
                                                0
                                        "
                                        class="text-indigo-300"
                                    >
                                        ⬆
                                        {{
                                            formatSpeed(
                                                item.upload_speed_bytes_sec ||
                                                    0,
                                            )
                                        }}
                                    </span>
                                    <span
                                        v-if="item.status === 'downloading'"
                                        class="text-slate-300"
                                        >ETA: {{ getETA(item) }}</span
                                    >
                                    <span
                                        v-if="
                                            item.destination_folder ||
                                            item.destination_path
                                        "
                                        class="max-w-xs truncate text-[10px] text-slate-500"
                                        :title="
                                            item.destination_folder ||
                                            item.destination_path
                                        "
                                    >
                                        📁
                                        {{
                                            item.destination_folder ||
                                            item.destination_path
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons & Drawer Toggle -->
                    <div
                        class="flex shrink-0 items-center gap-2 self-end md:self-center"
                    >
                        <Link
                            v-if="
                                (item.workflow_stage === 'ready' ||
                                    item.status === 'completed') &&
                                getItemWatchUrl(item)
                            "
                            :href="getItemWatchUrl(item)!"
                            class="bg-success-500 shadow-success-500/20 hover:bg-success-400 flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-black text-slate-950 shadow-lg transition"
                        >
                            <PlayCircle class="h-4 w-4" />
                            <span>{{ t('downloader.watch_now') }}</span>
                        </Link>

                        <button
                            v-if="
                                (item.status === 'completed' ||
                                    item.workflow_stage === 'failed' ||
                                    (!item.organized_path &&
                                        item.downloaded_bytes > 0)) &&
                                !getItemWatchUrl(item)
                            "
                            @click="handleOrganize(item)"
                            :disabled="organizingIds[item.id]"
                            class="border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition disabled:opacity-50"
                            :title="
                                t(
                                    'downloader.organize_and_scan_into_library_now',
                                )
                            "
                        >
                            <FolderCheck
                                class="h-4 w-4"
                                :class="{
                                    'animate-spin': organizingIds[item.id],
                                }"
                            />
                            <span>{{
                                organizingIds[item.id]
                                    ? t('downloader.organizing')
                                    : t('downloader.organize_and_scan')
                            }}</span>
                        </button>

                        <button
                            v-if="item.status === 'downloading'"
                            @click="pauseDownload(item.id)"
                            class="hover:border-warning-500/40 hover:bg-warning-500/20 hover:text-warning-300 cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition"
                            :title="t('common.pause')"
                        >
                            <Pause class="h-4 w-4" />
                        </button>

                        <button
                            v-if="
                                item.status === 'downloading' ||
                                item.status === 'paused'
                            "
                            @click="handleStop(item)"
                            class="hover:border-danger-500/40 hover:bg-danger-500/20 hover:text-danger-300 cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition"
                            :title="t('downloader.stop')"
                        >
                            <Square class="h-4 w-4" />
                        </button>

                        <button
                            v-if="item.status === 'paused'"
                            @click="resumeDownload(item.id)"
                            class="hover:border-accent-500/40 hover:bg-accent-500/20 hover:text-accent-300 cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition"
                            :title="t('common.resume')"
                        >
                            <Play class="h-4 w-4" />
                        </button>

                        <button
                            v-if="item.status === 'failed'"
                            @click="retryDownload(item.id)"
                            class="hover:border-accent-500/40 hover:bg-accent-500/20 hover:text-accent-300 cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition"
                            :title="t('downloader.retry')"
                        >
                            <RotateCcw class="h-4 w-4" />
                        </button>

                        <!-- Details Drawer Toggle -->
                        <button
                            @click="toggleDetails(item.id)"
                            class="flex cursor-pointer items-center gap-1.5 rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-slate-300 transition hover:bg-white/10"
                            :title="
                                t('downloader.toggle_torrent_details_and_files')
                            "
                        >
                            <Layers class="text-accent-400 h-3.5 w-3.5" />
                            <span class="hidden sm:inline">{{
                                t('common.details')
                            }}</span>
                            <ChevronDown
                                v-if="!expandedDetails[item.id]"
                                class="text-muted-foreground h-3.5 w-3.5"
                            />
                            <ChevronUp
                                v-else
                                class="text-accent-400 h-3.5 w-3.5"
                            />
                        </button>

                        <button
                            @click="deleteDownload(item.id)"
                            class="text-muted-foreground hover:border-danger-500/40 hover:bg-danger-500/20 hover:text-danger-400 cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 transition"
                            :title="t('common.delete')"
                            :aria-label="t('common.delete')"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- 5-Stage Post-Download Workflow Stepper -->
                <div class="border-t border-white/5 pt-2">
                    <div
                        class="flex items-center justify-between gap-1 overflow-x-auto py-1 sm:gap-2"
                    >
                        <div
                            v-for="(stageKey, idx) in STAGES"
                            :key="stageKey"
                            class="flex min-w-[90px] flex-1 items-center gap-1.5 sm:min-w-[110px]"
                        >
                            <div class="flex flex-1 items-center gap-1.5">
                                <!-- Stage Badge -->
                                <div
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-[11px] font-bold transition"
                                    :class="{
                                        'bg-success-500 ring-success-500/30 text-slate-950 ring-2':
                                            getStageState(item, stageKey) ===
                                            'completed',
                                        'bg-accent-500 ring-accent-500/40 animate-pulse text-slate-950 ring-2':
                                            getStageState(item, stageKey) ===
                                            'active',
                                        'border border-slate-700 bg-slate-800 text-slate-500':
                                            getStageState(item, stageKey) ===
                                            'pending',
                                        'bg-danger-500 text-white':
                                            getStageState(item, stageKey) ===
                                            'failed',
                                    }"
                                >
                                    <Check
                                        v-if="
                                            getStageState(item, stageKey) ===
                                            'completed'
                                        "
                                        class="h-3.5 w-3.5 stroke-[3]"
                                    />
                                    <span v-else>{{ idx + 1 }}</span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-[11px] font-bold capitalize"
                                        :class="{
                                            'text-success-300':
                                                getStageState(
                                                    item,
                                                    stageKey,
                                                ) === 'completed',
                                            'text-accent-300 font-black':
                                                getStageState(
                                                    item,
                                                    stageKey,
                                                ) === 'active',
                                            'text-slate-500':
                                                getStageState(
                                                    item,
                                                    stageKey,
                                                ) === 'pending',
                                            'text-danger-400':
                                                getStageState(
                                                    item,
                                                    stageKey,
                                                ) === 'failed',
                                        }"
                                    >
                                        {{ translateOrRaw('stages', stageKey) }}
                                    </span>
                                </div>
                            </div>

                            <!-- Connector Line (except for last step) -->
                            <div
                                v-if="idx < STAGES.length - 1"
                                class="h-0.5 w-3 shrink-0 rounded-full transition sm:w-6"
                                :class="
                                    getStageState(item, STAGES[idx + 1]) ===
                                        'completed' ||
                                    getStageState(item, STAGES[idx]) ===
                                        'completed'
                                        ? 'bg-success-500/50'
                                        : 'bg-slate-800'
                                "
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Stalled / Error Warning Banner -->
                <div
                    v-if="
                        item.error_details &&
                        item.error_details.includes('Stalled')
                    "
                    class="border-warning-500/30 bg-warning-500/10 text-warning-300 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-xs"
                >
                    <div class="flex items-center gap-2">
                        <AlertTriangle
                            class="text-warning-400 h-4 w-4 shrink-0"
                        />
                        <span>{{ item.error_details }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            @click="retryDownload(item.id)"
                            class="border-warning-500/40 bg-warning-500/20 text-warning-200 hover:bg-warning-500/30 cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold transition"
                        >
                            {{ t('downloader.force_re_check') }}
                        </button>
                    </div>
                </div>

                <!-- Expandable Torrent Details Drawer -->
                <transition name="fade">
                    <div
                        v-if="expandedDetails[item.id]"
                        class="glass-panel border-accent-500/20 space-y-4 rounded-xl border bg-slate-950/60 p-4 font-mono text-xs"
                    >
                        <!-- Metadata Grid -->
                        <div
                            class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4"
                        >
                            <div
                                v-if="item.info_hash"
                                class="rounded-lg border border-white/10 bg-white/5 p-2.5"
                            >
                                <span
                                    class="text-muted-foreground mb-1 block font-sans text-[10px] font-bold uppercase"
                                    >InfoHash</span
                                >
                                <div
                                    class="flex items-center justify-between gap-1"
                                >
                                    <span
                                        class="truncate text-[11px] text-slate-300"
                                        :title="item.info_hash"
                                        >{{ item.info_hash }}</span
                                    >
                                    <button
                                        @click="copyInfoHash(item.info_hash)"
                                        class="hover:bg-accent-500/20 hover:text-accent-300 shrink-0 cursor-pointer rounded bg-white/10 p-1 text-slate-300"
                                        :title="t('downloader.copy_hash')"
                                    >
                                        <Check
                                            v-if="copiedHash === item.info_hash"
                                            class="text-success-400 h-3.5 w-3.5"
                                        />
                                        <Copy v-else class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="item.aria2_gid"
                                class="rounded-lg border border-white/10 bg-white/5 p-2.5"
                            >
                                <span
                                    class="text-muted-foreground mb-1 block font-sans text-[10px] font-bold uppercase"
                                    >Aria2 GID</span
                                >
                                <span class="text-accent-300 text-[11px]">{{
                                    item.aria2_gid
                                }}</span>
                            </div>

                            <div
                                v-if="item.torrent_files?.piece_length"
                                class="rounded-lg border border-white/10 bg-white/5 p-2.5"
                            >
                                <span
                                    class="text-muted-foreground mb-1 block font-sans text-[10px] font-bold uppercase"
                                    >{{ t('downloader.piece_size') }}</span
                                >
                                <span class="text-[11px] text-slate-300">
                                    {{
                                        formatBytes(
                                            item.torrent_files.piece_length,
                                        )
                                    }}
                                    • {{ item.torrent_files.num_pieces || 0 }}
                                    {{ t('downloader.pieces') }}
                                </span>
                            </div>

                            <div
                                v-if="item.organized_path"
                                class="rounded-lg border border-white/10 bg-white/5 p-2.5"
                            >
                                <span
                                    class="text-muted-foreground mb-1 block font-sans text-[10px] font-bold uppercase"
                                    >{{
                                        t('downloader.organized_library_path')
                                    }}</span
                                >
                                <span
                                    class="text-success-300 block truncate text-[11px]"
                                    :title="item.organized_path"
                                >
                                    {{ item.organized_path }}
                                </span>
                            </div>
                        </div>

                        <!-- Per-File Breakdown List -->
                        <div
                            v-if="getItemFiles(item).length > 0"
                            class="space-y-2"
                        >
                            <span
                                class="flex items-center gap-1.5 font-sans text-[11px] font-bold text-slate-300"
                            >
                                <FileText class="text-accent-400 h-3.5 w-3.5" />
                                <span
                                    >{{
                                        t(
                                            'downloader.download_payload_files_progress',
                                        )
                                    }}
                                    ({{ getItemFiles(item).length }})</span
                                >
                            </span>

                            <div
                                class="custom-scrollbar max-h-56 space-y-1.5 overflow-y-auto pr-1"
                            >
                                <div
                                    v-for="file in getItemFiles(item)"
                                    :key="file.index"
                                    class="flex items-center justify-between gap-3 rounded-lg border border-white/5 bg-white/[0.03] p-2 text-[11px]"
                                >
                                    <div class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-mono text-slate-300"
                                            :title="file.path"
                                            >{{ file.name || file.path }}</span
                                        >
                                        <div
                                            class="mt-1 flex items-center gap-2"
                                        >
                                            <div
                                                class="h-1.5 w-28 overflow-hidden rounded-full bg-white/10"
                                            >
                                                <div
                                                    class="from-accent-500 to-success-400 h-full rounded-full bg-gradient-to-r transition-all duration-300"
                                                    :style="{
                                                        width: `${file.percent}%`,
                                                    }"
                                                ></div>
                                            </div>
                                            <span
                                                class="text-accent-400 font-mono text-[10px] font-bold"
                                                >{{ file.percent }}%</span
                                            >
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-end font-mono">
                                        <span
                                            class="font-semibold text-slate-300"
                                            >{{
                                                formatBytes(
                                                    file.completedLength,
                                                )
                                            }}</span
                                        >
                                        <span class="text-slate-500"> / </span>
                                        <span class="text-muted-foreground">{{
                                            formatBytes(file.length)
                                        }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ongoing Pipeline Operations & Event Log -->
                        <div class="space-y-2 border-t border-white/5 pt-3">
                            <div class="flex items-center justify-between">
                                <span
                                    class="flex items-center gap-1.5 font-sans text-[11px] font-bold text-slate-300"
                                >
                                    <Activity
                                        class="text-success-400 h-3.5 w-3.5"
                                    />
                                    <span>{{
                                        t(
                                            'downloader.ongoing_pipeline_operations_log',
                                        )
                                    }}</span>
                                </span>
                                <span
                                    v-if="getItemLogs(item).length > 0"
                                    class="font-mono text-[10px] text-slate-500"
                                >
                                    {{ getItemLogs(item).length }}
                                    {{ t('downloader.events') }}
                                </span>
                            </div>

                            <div
                                v-if="getItemLogs(item).length > 0"
                                class="custom-scrollbar max-h-40 space-y-1.5 overflow-y-auto rounded-xl border border-white/5 bg-black/40 p-3 pr-1 font-mono text-[11px]"
                            >
                                <div
                                    v-for="(log, lIdx) in getItemLogs(item)"
                                    :key="lIdx"
                                    class="flex items-start gap-2 py-0.5 leading-relaxed"
                                >
                                    <span
                                        class="mt-0.5 shrink-0 text-[10px] text-slate-500"
                                        >{{ log.time }}</span
                                    >
                                    <span
                                        class="py-0.2 shrink-0 rounded px-1.5 text-[9px] font-bold uppercase"
                                        :class="{
                                            'border-accent-500/30 bg-accent-500/20 text-accent-300 border':
                                                log.stage === 'download',
                                            'border border-purple-500/30 bg-purple-500/20 text-purple-300':
                                                log.stage === 'verify',
                                            'border border-indigo-500/30 bg-indigo-500/20 text-indigo-300':
                                                log.stage === 'organize',
                                            'border-warning-500/30 bg-warning-500/20 text-warning-300 border':
                                                log.stage === 'scan',
                                            'border-success-500/30 bg-success-500/20 text-success-300 border':
                                                log.stage === 'ready',
                                            'border-danger-500/30 bg-danger-500/20 text-danger-300 border':
                                                log.stage === 'error',
                                        }"
                                    >
                                        {{ log.stage }}
                                    </span>
                                    <span
                                        class="min-w-0 flex-1 break-words"
                                        :class="{
                                            'text-success-300':
                                                log.level === 'success',
                                            'text-danger-400':
                                                log.level === 'error',
                                            'text-warning-300':
                                                log.level === 'warning',
                                            'text-slate-300':
                                                !log.level ||
                                                log.level === 'info',
                                        }"
                                    >
                                        {{ log.message }}
                                    </span>
                                </div>
                            </div>
                            <div
                                v-else
                                class="rounded-lg bg-black/20 p-2.5 text-[11px] text-slate-500 italic"
                            >
                                {{
                                    t(
                                        'downloader.no_recorded_operations_yet_for_this',
                                    )
                                }}
                            </div>
                        </div>
                    </div>
                </transition>
            </div>

            <ClientPagination
                :current-page="currentPage"
                :total-items="filteredItems.length"
                :per-page="perPage"
                :per-page-options="[10, 20, 50]"
                :scroll-to-top="true"
                @update:current-page="currentPage = $event"
                @update:per-page="
                    perPage = $event;
                    currentPage = 1;
                "
            />
        </div>

        <!-- Add Download Modal with Torrent File Selection & Folder Settings -->
        <transition name="fade">
            <div
                v-if="showAddModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
                @click.self="showAddModal = false"
            >
                <div
                    class="cf-glass-elevated border-border/80 flex max-h-[92vh] w-full max-w-2xl flex-col space-y-5 rounded-3xl border p-6 shadow-2xl sm:p-8"
                >
                    <div
                        class="border-border/70 flex items-center justify-between border-b pb-3"
                    >
                        <h3
                            class="text-foreground flex items-center gap-2 text-base font-extrabold"
                        >
                            <DownloadCloud class="text-primary size-5" />
                            <span>{{
                                t('downloader.add_download_torrent_job')
                            }}</span>
                        </h3>
                    </div>

                    <div
                        class="custom-scrollbar flex-1 space-y-4 overflow-y-auto pr-1"
                    >
                        <!-- Mode Selector: Direct vs Torrent -->
                        <div>
                            <label
                                class="text-muted-foreground mb-1.5 block text-xs font-bold"
                                >{{ t('downloader.download_mode') }}</label
                            >
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="downloadMode = 'torrent'"
                                    class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold transition"
                                    :class="
                                        downloadMode === 'torrent'
                                            ? 'border-purple-400 bg-purple-600 text-white shadow-md shadow-purple-600/30'
                                            : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                                    "
                                >
                                    <Magnet class="h-4 w-4" />
                                    <span
                                        >🧲
                                        {{
                                            t('downloader.torrent_magnet_file')
                                        }}</span
                                    >
                                </button>
                                <button
                                    type="button"
                                    @click="downloadMode = 'direct'"
                                    class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold transition"
                                    :class="
                                        downloadMode === 'direct'
                                            ? 'border-accent-400 bg-accent-500 shadow-accent-500/30 font-black text-slate-950 shadow-md'
                                            : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                                    "
                                >
                                    <Zap class="h-4 w-4" />
                                    <span
                                        >⚡
                                        {{
                                            t('downloader.direct_http_stream')
                                        }}</span
                                    >
                                </button>
                            </div>
                        </div>

                        <!-- URL or File Input -->
                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <label
                                    class="text-muted-foreground text-xs font-bold"
                                >
                                    {{
                                        downloadMode === 'torrent'
                                            ? t(
                                                  'downloader.magnet_link_or_torrent_file_url',
                                              )
                                            : t('downloader.direct_file_url')
                                    }}
                                </label>
                                <span
                                    v-if="isInspecting || isUploadingTorrent"
                                    class="text-accent-400 flex items-center gap-1 font-mono text-[11px]"
                                >
                                    <Clock class="h-3 w-3 animate-spin" />
                                    {{ t('downloader.inspecting_files') }}
                                </span>
                            </div>

                            <!-- Hidden file input for .torrent uploads -->
                            <input
                                type="file"
                                ref="torrentFileInputRef"
                                accept=".torrent"
                                class="hidden"
                                @change="handleTorrentFileChange"
                            />

                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    v-model="newUrl"
                                    @blur="handleUrlPasteOrChange"
                                    @keyup.enter="handleInspectUrl"
                                    :placeholder="
                                        downloadMode === 'torrent'
                                            ? 'magnet:?xt=urn:btih:... or https://.../file.torrent'
                                            : 'https://example.com/movie.mp4'
                                    "
                                    class="text-accent-300 focus:border-accent-500 h-11 flex-1 rounded-xl border border-white/15 bg-white/[0.04] px-4 font-mono text-xs outline-none"
                                />

                                <button
                                    type="button"
                                    @click="handleInspectUrl"
                                    :disabled="isInspecting || !newUrl.trim()"
                                    class="flex h-11 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-white/10 px-3.5 text-xs font-bold text-white transition hover:bg-white/20 disabled:opacity-40"
                                    :title="
                                        t(
                                            'downloader.inspect_url_and_parse_files',
                                        )
                                    "
                                >
                                    <Sparkles
                                        class="text-accent-400 h-3.5 w-3.5"
                                    />
                                    <span>{{ t('downloader.inspect') }}</span>
                                </button>

                                <button
                                    v-if="downloadMode === 'torrent'"
                                    type="button"
                                    @click="triggerTorrentFileInput"
                                    :disabled="
                                        isUploadingTorrent || isInspecting
                                    "
                                    class="flex h-11 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border border-purple-500/40 bg-purple-600/25 px-3.5 text-xs font-bold text-purple-200 shadow-sm transition hover:bg-purple-600/40 hover:text-white disabled:opacity-40"
                                    :title="
                                        t(
                                            'downloader.upload_local_torrent_file_directly',
                                        )
                                    "
                                >
                                    <FileUp
                                        v-if="!isUploadingTorrent"
                                        class="h-3.5 w-3.5 text-purple-400"
                                    />
                                    <Clock
                                        v-else
                                        class="h-3.5 w-3.5 animate-spin text-purple-400"
                                    />
                                    <span class="hidden sm:inline">{{
                                        t('downloader.upload_torrent')
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Media Title & Type -->
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label
                                    class="text-muted-foreground mb-1 block text-xs font-bold"
                                    >{{ t('downloader.title_and_year') }}</label
                                >
                                <input
                                    type="text"
                                    v-model="newTitle"
                                    placeholder="e.g. Inception (2010)"
                                    class="focus:border-accent-500 h-11 w-full rounded-xl border border-white/15 bg-white/[0.04] px-4 text-xs text-white outline-none"
                                />
                            </div>

                            <div>
                                <label
                                    class="text-muted-foreground mb-1 block text-xs font-bold"
                                    >{{ t('downloader.media_type') }}</label
                                >
                                <select
                                    v-model="newType"
                                    class="focus:border-accent-500 h-11 w-full cursor-pointer rounded-xl border border-white/15 bg-slate-900 px-3 text-xs text-white outline-none"
                                >
                                    <option value="movie">
                                        🎬 {{ t('downloader.movie') }}
                                    </option>
                                    <option value="series">
                                        📺 {{ t('downloader.series') }}
                                    </option>
                                    <option value="subtitle">
                                        💬 {{ t('downloader.subtitle') }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Multi-File & Folder Selection for Torrent Mode -->
                        <div
                            v-if="
                                inspectionData &&
                                inspectionData.files &&
                                inspectionData.files.length > 0
                            "
                            class="space-y-3 rounded-2xl border border-purple-500/30 bg-purple-950/20 p-4"
                        >
                            <!-- Header with view toggle and filter actions -->
                            <div
                                class="flex flex-wrap items-center justify-between gap-2.5 border-b border-purple-500/20 pb-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="flex items-center gap-1.5 text-xs font-bold text-purple-200"
                                    >
                                        <FolderTree
                                            class="h-4 w-4 text-purple-400"
                                        />
                                        <span>{{
                                            t(
                                                'downloader.torrent_files_and_folders',
                                            )
                                        }}</span>
                                    </span>
                                    <span
                                        class="rounded-full border border-purple-500/30 bg-purple-500/20 px-2 py-0.5 font-mono text-[10px] text-purple-300"
                                    >
                                        {{ selectedFileIndexes.length }}/{{
                                            inspectionData.files.length
                                        }}
                                    </span>
                                </div>

                                <div class="flex items-center gap-2">
                                    <!-- View Mode Tabs (Tree vs Flat) -->
                                    <div
                                        class="flex items-center rounded-lg border border-white/10 bg-black/40 p-0.5 text-[11px]"
                                    >
                                        <button
                                            type="button"
                                            @click="viewMode = 'tree'"
                                            class="flex cursor-pointer items-center gap-1 rounded-md px-2.5 py-1 font-medium transition"
                                            :class="
                                                viewMode === 'tree'
                                                    ? 'bg-purple-600 text-white shadow-sm'
                                                    : 'text-muted-foreground hover:text-white'
                                            "
                                            :title="
                                                t(
                                                    'downloader.view_hierarchical_folder_tree',
                                                )
                                            "
                                        >
                                            <FolderTree class="h-3 w-3" />
                                            <span>{{
                                                t('downloader.tree')
                                            }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="viewMode = 'flat'"
                                            class="flex cursor-pointer items-center gap-1 rounded-md px-2.5 py-1 font-medium transition"
                                            :class="
                                                viewMode === 'flat'
                                                    ? 'bg-purple-600 text-white shadow-sm'
                                                    : 'text-muted-foreground hover:text-white'
                                            "
                                            :title="
                                                t(
                                                    'downloader.view_flat_list_of_files',
                                                )
                                            "
                                        >
                                            <ListFilter class="h-3 w-3" />
                                            <span>{{
                                                t('downloader.list')
                                            }}</span>
                                        </button>
                                    </div>

                                    <!-- Quick Filters -->
                                    <div
                                        class="flex items-center gap-1 text-[10px]"
                                    >
                                        <button
                                            @click="selectAllFiles"
                                            type="button"
                                            class="cursor-pointer rounded-md bg-white/10 px-2 py-1 text-white transition hover:bg-white/20"
                                        >
                                            {{ t('downloader.all') }}
                                        </button>
                                        <button
                                            @click="selectVideosOnly"
                                            type="button"
                                            class="cursor-pointer rounded-md bg-purple-500/30 px-2 py-1 text-purple-200 transition hover:bg-purple-500/50"
                                        >
                                            {{ t('downloader.videos') }}
                                        </button>
                                        <button
                                            @click="clearAllFiles"
                                            type="button"
                                            class="text-muted-foreground cursor-pointer rounded-md bg-white/5 px-2 py-1 transition hover:bg-white/15"
                                        >
                                            {{ t('common.clear') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- TREE VIEW -->
                            <div
                                v-if="
                                    viewMode === 'tree' &&
                                    inspectionData.tree &&
                                    inspectionData.tree.length > 0
                                "
                                class="custom-scrollbar max-h-64 space-y-1 overflow-y-auto pr-1 sm:max-h-72"
                            >
                                <TorrentTreeItem
                                    v-for="node in inspectionData.tree"
                                    :key="node.path"
                                    :node="node"
                                    :selected-indexes="selectedFileIndexes"
                                    :is-r-t-l="isRTL"
                                    @toggle-file="toggleFileSelection"
                                    @toggle-folder="handleToggleFolder"
                                />
                            </div>

                            <!-- FLAT LIST VIEW -->
                            <div
                                v-else
                                class="custom-scrollbar max-h-64 space-y-1.5 overflow-y-auto pr-1 sm:max-h-72"
                            >
                                <div
                                    v-for="file in inspectionData.files"
                                    :key="file.index"
                                    @click="toggleFileSelection(file.index)"
                                    class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-2 text-xs transition"
                                    :class="
                                        selectedFileIndexes.includes(file.index)
                                            ? 'border-purple-500/40 bg-purple-500/20 text-white shadow-sm'
                                            : 'text-muted-foreground border-transparent bg-black/20 hover:bg-white/5'
                                    "
                                >
                                    <div
                                        class="flex min-w-0 flex-1 items-center gap-2"
                                    >
                                        <div
                                            class="flex h-4 w-4 shrink-0 items-center justify-center rounded border transition"
                                            :class="
                                                selectedFileIndexes.includes(
                                                    file.index,
                                                )
                                                    ? 'border-purple-400 bg-purple-500 text-slate-950'
                                                    : 'border-slate-600 bg-black/40'
                                            "
                                        >
                                            <Check
                                                v-if="
                                                    selectedFileIndexes.includes(
                                                        file.index,
                                                    )
                                                "
                                                class="h-3 w-3 stroke-[3]"
                                            />
                                        </div>

                                        <Film
                                            v-if="file.is_video"
                                            class="text-accent-400 h-3.5 w-3.5 shrink-0"
                                        />
                                        <FileText
                                            v-else-if="file.is_subtitle"
                                            class="text-success-400 h-3.5 w-3.5 shrink-0"
                                        />
                                        <File
                                            v-else
                                            class="h-3.5 w-3.5 shrink-0 text-slate-500"
                                        />

                                        <span
                                            class="truncate font-mono text-[11px]"
                                            :title="file.path"
                                        >
                                            {{ file.path }}
                                        </span>
                                    </div>

                                    <div
                                        class="flex shrink-0 items-center gap-2"
                                    >
                                        <span
                                            v-if="file.is_video"
                                            class="py-0.2 border-accent-500/30 bg-accent-500/15 text-accent-300 rounded border px-1.5 text-[9px] font-bold uppercase"
                                        >
                                            video
                                        </span>
                                        <span
                                            class="text-muted-foreground font-mono text-[10px]"
                                            >{{ formatBytes(file.size) }}</span
                                        >
                                    </div>
                                </div>
                            </div>

                            <!-- Footer Stats -->
                            <div
                                class="flex items-center justify-between border-t border-purple-500/20 pt-2 font-mono text-[11px] text-purple-300"
                            >
                                <span class="flex items-center gap-2">
                                    <span>{{
                                        t('downloader.selected_size')
                                    }}</span>
                                    <strong class="text-white">{{
                                        formatBytes(selectedTotalBytes)
                                    }}</strong>
                                    <span class="text-[10px] text-slate-500"
                                        >/
                                        {{
                                            formatBytes(
                                                inspectionData.total_bytes,
                                            )
                                        }}</span
                                    >
                                </span>

                                <span
                                    v-if="inspectionData.folder_count"
                                    class="text-muted-foreground text-[10px]"
                                >
                                    {{ inspectionData.folder_count }}
                                    {{ t('downloader.folders') }}
                                </span>
                            </div>
                        </div>

                        <!-- Destination Folder Selector: Default vs Custom -->
                        <div class="space-y-2 border-t border-white/10 pt-1">
                            <div class="flex items-center justify-between">
                                <label
                                    class="text-muted-foreground block text-xs font-bold"
                                    >{{
                                        t(
                                            'downloader.destination_download_folder',
                                        )
                                    }}</label
                                >
                                <span class="text-[10px] text-slate-500">
                                    {{
                                        t(
                                            'downloader.preserves_internal_folder_layout',
                                        )
                                    }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="destinationType = 'default'"
                                    class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-2 text-start text-xs font-bold transition"
                                    :class="
                                        destinationType === 'default'
                                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                            : 'text-muted-foreground border-white/10 bg-white/5'
                                    "
                                >
                                    <Folder class="h-3.5 w-3.5 shrink-0" />
                                    <div class="truncate">
                                        <div class="text-[11px] font-bold">
                                            {{
                                                t('downloader.default_library')
                                            }}
                                        </div>
                                        <div
                                            class="text-muted-foreground truncate text-[9px]"
                                        >
                                            {{ defaultTargetFolder }}
                                        </div>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    @click="destinationType = 'custom'"
                                    class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-2 text-start text-xs font-bold transition"
                                    :class="
                                        destinationType === 'custom'
                                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                            : 'text-muted-foreground border-white/10 bg-white/5'
                                    "
                                >
                                    <HardDrive class="h-3.5 w-3.5 shrink-0" />
                                    <div>
                                        <div class="text-[11px] font-bold">
                                            {{ t('downloader.custom_folder') }}
                                        </div>
                                        <div
                                            class="text-muted-foreground text-[9px]"
                                        >
                                            {{
                                                t(
                                                    'downloader.select_custom_path',
                                                )
                                            }}
                                        </div>
                                    </div>
                                </button>
                            </div>

                            <div
                                v-if="destinationType === 'custom'"
                                class="pt-1"
                            >
                                <input
                                    type="text"
                                    v-model="customFolder"
                                    placeholder="e.g. D:\Downloads\Special"
                                    class="border-accent-500/40 focus:border-accent-400 h-10 w-full rounded-xl border bg-white/[0.04] px-3 font-mono text-xs text-cyan-200 outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        class="border-border/70 flex items-center justify-end gap-3 border-t pt-3"
                    >
                        <button
                            type="button"
                            @click="showAddModal = false"
                            class="text-muted-foreground hover:bg-muted hover:text-foreground cursor-pointer rounded-xl px-4 py-2 text-xs font-bold"
                        >
                            {{ t('common.close') }}
                        </button>
                        <button
                            type="button"
                            @click="handleAddSubmit"
                            :disabled="
                                isSubmitting ||
                                !newTitle.trim() ||
                                (downloadMode === 'torrent' &&
                                    selectedFileIndexes.length === 0)
                            "
                            class="bg-primary text-primary-foreground shadow-primary/25 cursor-pointer rounded-xl px-6 py-2.5 text-xs font-black shadow-lg hover:brightness-105 disabled:opacity-50"
                        >
                            {{ t('downloader.start_download') }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- Downloader Settings Modal -->
        <transition name="fade">
            <div
                v-if="showSettingsModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
                @click.self="showSettingsModal = false"
            >
                <div
                    class="cf-glass-elevated border-border/80 w-full max-w-lg space-y-5 rounded-3xl border p-6 shadow-2xl sm:p-8"
                >
                    <div
                        class="flex items-center justify-between border-b border-white/10 pb-3"
                    >
                        <h3
                            class="flex items-center gap-2 text-base font-extrabold text-white"
                        >
                            <Settings class="text-accent-400 h-5 w-5" />
                            <span>{{
                                t(
                                    'downloader.downloader_and_destination_folders',
                                )
                            }}</span>
                        </h3>
                    </div>

                    <div class="space-y-3.5 text-xs">
                        <div>
                            <label
                                class="mb-1 block font-bold text-slate-300"
                                >{{
                                    t('downloader.default_movies_destination')
                                }}</label
                            >
                            <input
                                type="text"
                                v-model="settingsForm.movies_download_path"
                                class="text-accent-300 focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs outline-none"
                            />
                        </div>

                        <div>
                            <label
                                class="mb-1 block font-bold text-slate-300"
                                >{{
                                    t('downloader.default_series_destination')
                                }}</label
                            >
                            <input
                                type="text"
                                v-model="settingsForm.series_download_path"
                                class="h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-indigo-300 outline-none focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <label
                                class="mb-1 block font-bold text-slate-300"
                                >{{
                                    t(
                                        'downloader.default_download_staging_directory',
                                    )
                                }}</label
                            >
                            <input
                                type="text"
                                v-model="settingsForm.default_download_path"
                                class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-slate-300 outline-none"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-3 pt-1">
                            <div>
                                <label
                                    class="mb-1 block font-bold text-slate-300"
                                    >{{ t('downloader.max_concurrent') }}</label
                                >
                                <input
                                    type="number"
                                    min="1"
                                    max="10"
                                    v-model.number="
                                        settingsForm.max_concurrent_downloads
                                    "
                                    class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                                />
                            </div>
                            <div>
                                <label
                                    class="mb-1 block font-bold text-slate-300"
                                    >{{
                                        t('downloader.speed_limit_kb_s')
                                    }}</label
                                >
                                <input
                                    type="number"
                                    min="0"
                                    v-model.number="
                                        settingsForm.download_speed_limit_kb
                                    "
                                    class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-end gap-3 border-t border-white/10 pt-3"
                    >
                        <button
                            type="button"
                            @click="showSettingsModal = false"
                            class="cursor-pointer rounded-xl bg-white/5 px-4 py-2 text-xs font-bold text-slate-300 hover:bg-white/10"
                        >
                            {{ t('common.close') }}
                        </button>
                        <button
                            type="button"
                            @click="handleSaveSettings"
                            :disabled="isSavingSettings"
                            class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 cursor-pointer rounded-xl px-5 py-2.5 text-xs font-black text-slate-950 shadow-lg"
                        >
                            {{
                                isSavingSettings
                                    ? t('downloader.saving')
                                    : t('downloader.save_settings')
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- Explain Modal -->
        <transition name="fade">
            <div
                v-if="showExplainModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
                @click.self="showExplainModal = false"
            >
                <div
                    class="glass-panel border-accent-500/30 w-full max-w-lg space-y-5 rounded-3xl border p-6 shadow-2xl sm:p-8"
                >
                    <div
                        class="flex items-center justify-between border-b border-white/10 pb-3"
                    >
                        <h3
                            class="flex items-center gap-2 text-base font-extrabold text-white"
                        >
                            <Info class="text-accent-400 h-5 w-5" />
                            <span>{{
                                t('downloader.downloader_engine_guide')
                            }}</span>
                        </h3>
                    </div>

                    <div
                        class="space-y-3 text-xs leading-relaxed text-slate-300"
                    >
                        <div
                            class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                        >
                            <span class="text-accent-400 block font-bold"
                                >1.
                                {{
                                    t(
                                        'downloader.torrent_inspection_and_folder_tree',
                                    )
                                }}</span
                            >
                            <p class="text-muted-foreground">
                                {{
                                    t(
                                        'downloader.inspects_the_full_torrent_hierarchy_and',
                                    )
                                }}
                            </p>
                        </div>

                        <div
                            class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                        >
                            <span class="block font-bold text-indigo-400"
                                >2.
                                {{
                                    t(
                                        'downloader.direct_bittorrent_and_stream_engine',
                                    )
                                }}</span
                            >
                            <p class="text-muted-foreground">
                                {{
                                    t(
                                        'downloader.downloads_real_files_with_genuine_chunk',
                                    )
                                }}
                            </p>
                        </div>

                        <div
                            class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                        >
                            <span class="text-success-400 block font-bold"
                                >3.
                                {{
                                    t('downloader.optional_disk_organizer')
                                }}</span
                            >
                            <p class="text-muted-foreground">
                                {{
                                    t(
                                        'downloader.your_files_stay_in_their_original',
                                    )
                                }}
                            </p>
                        </div>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button
                            type="button"
                            @click="showExplainModal = false"
                            class="bg-accent-500 hover:bg-accent-400 cursor-pointer rounded-xl px-5 py-2.5 text-xs font-black text-slate-950"
                        >
                            {{ t('downloader.got_it') }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>
        <FastOrganizeModal
            v-if="showFastOrganize"
            :is-open="showFastOrganize"
            @close="showFastOrganize = false"
            @organized="fetchDownloads"
        />
    </div>
</template>
