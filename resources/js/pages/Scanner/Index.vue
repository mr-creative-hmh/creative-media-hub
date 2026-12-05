<script setup lang="ts">
import { ref, onMounted, onUnmounted, computed, watch, nextTick } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { useScanner } from '@/composables/useScanner';
import PageBanner from '@/components/common/PageBanner.vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import type { ScanJobStatus } from '@/composables/useScanner';
import { api } from '@/lib/http';
import { enrichMissing } from '@/routes/api/library';
import {
    add as addDirectoryRoute,
    remove as removeDirectoryRoute,
} from '@/routes/api/scanner/directories';
import { index as subtitlesIndex } from '@/routes/subtitles';
import {
    ScanLine,
    FolderPlus,
    Play,
    Pause,
    XCircle,
    RotateCcw,
    CheckCircle2,
    HardDrive,
    Terminal,
    Layers,
    RefreshCw,
    Trash2,
    Folder,
    Film,
    Tv,
    Sparkles,
    ShieldCheck,
    MessageSquare,
    SlidersHorizontal,
    ChevronDown,
} from '@lucide/vue';

interface MonitoredDirectory {
    id?: string;
    path: string;
    type: string;
    count?: number;
}

interface DirectoriesResponse {
    directories?: MonitoredDirectory[];
}

interface EnrichMissingResponse {
    result?: { enriched_count?: number; total?: number };
}

const props = defineProps<{
    directories: MonitoredDirectory[];
    scanStatus: ScanJobStatus;
    stats: {
        total_movies: number;
        total_series: number;
        total_episodes: number;
        total_subtitles: number;
        total_collections?: number;
        storage_size_formatted: string;
    };
}>();

const { t } = useI18n();
const {
    scanStatus,
    liveStats,
    isScanning,
    isPaused,
    pauseScan,
    resumeScan,
    cancelScan,
    startFullScan,
    rescanFresh,
    scanFolder,
    clearCatalog,
    fetchStatus,
} = useScanner();

const currentStats = computed(() => {
    return liveStats.value || props.stats;
});

const monitoredDirs = ref([...props.directories]);
const newDirPath = ref('');
const newDirType = ref('mixed');
const isAddingDir = ref(false);
const isBatchEnriching = ref(false);
const isClearing = ref(false);
const isToolsMenuOpen = ref(false);
const toolsMenuRef = ref<HTMLElement | null>(null);
const toast = useToast();
const toastMessage = ref('');
watch(toastMessage, (val: string) => {
    if (val) {
        toast.info(val);
        toastMessage.value = '';
    }
});
const terminalFilter = ref<'all' | 'success' | 'info' | 'error'>('all');

const confirmModal = ref<{
    show: boolean;
    title: string;
    message: string;
    confirmText: string;
    cancelText?: string;
    type: 'danger' | 'warning' | 'info';
    action: () => Promise<void> | void;
}>({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'danger',
    action: () => {},
});

const filteredLogs = computed(() => {
    const logs = scanStatus.value.logs || [];
    if (terminalFilter.value === 'all') return logs;
    return logs.filter((l) => l.level === terminalFilter.value);
});

const addDirectory = async () => {
    if (!newDirPath.value.trim()) return;
    isAddingDir.value = true;
    try {
        const data = await api.post<DirectoriesResponse>(addDirectoryRoute(), {
            path: newDirPath.value.trim(),
            type: newDirType.value,
        });
        monitoredDirs.value = data.directories ?? [];
        newDirPath.value = '';
        toastMessage.value = t('scanner_view.toast_directory_added');
    } catch {
    } finally {
        isAddingDir.value = false;
    }
};

const promptRemoveDirectory = (idx: number, dir: MonitoredDirectory) => {
    confirmModal.value = {
        show: true,
        title: t('scanner_view.remove_monitored_folder'),
        message: t('scanner_view.remove_directory_message', { path: dir.path }),
        confirmText: t('scanner_view.remove_folder'),
        type: 'danger',
        action: async () => {
            confirmModal.value.show = false;
            try {
                const data = await api.delete<DirectoriesResponse>(
                    removeDirectoryRoute(idx),
                );
                monitoredDirs.value = data.directories || [];
                toastMessage.value = t('scanner_view.toast_directory_removed');
            } catch {}
        },
    };
};

const startScan = async () => {
    if (monitoredDirs.value.length === 0) {
        toastMessage.value = t(
            'scanner_view.please_add_at_least_one_folder_to',
        );
        return;
    }
    await startFullScan(monitoredDirs.value, 'incremental');
    toastMessage.value = t('scanner_view.incremental_library_scan_started_in');
};

const promptRescanIncremental = () => {
    confirmModal.value = {
        show: true,
        title: t('scanner_view.incremental_library_rescan'),
        message: t('scanner_view.this_will_scan_monitored_folders_and'),
        confirmText: t('scanner_view.start_incremental_scan'),
        type: 'info',
        action: async () => {
            confirmModal.value.show = false;
            await startFullScan(monitoredDirs.value, 'incremental');
            toastMessage.value = t(
                'scanner_view.incremental_library_scan_started',
            );
        },
    };
};

const promptRescanFresh = () => {
    confirmModal.value = {
        show: true,
        title: t('scanner.fresh_rescan_title'),
        message: t('scanner_view.are_you_sure_you_want_to_wipe_the'),
        confirmText: t('scanner.start_fresh_scan'),
        type: 'warning',
        action: async () => {
            confirmModal.value.show = false;
            await rescanFresh();
            toastMessage.value = t(
                'scanner_view.previous_index_wiped_fresh_scan',
            );
        },
    };
};

const promptClearCatalog = () => {
    confirmModal.value = {
        show: true,
        title: t('scanner.clear_catalog_title'),
        message: t('scanner.clear_catalog_desc'),
        confirmText: t('scanner.wipe_catalog'),
        type: 'danger',
        action: async () => {
            confirmModal.value.show = false;
            isClearing.value = true;
            try {
                await clearCatalog();
                toastMessage.value = t(
                    'scanner_view.library_catalog_analytics_cleared',
                );
                // Partial reload keeps this page's state (and the toast) intact.
                router.reload({ only: ['scanStatus', 'stats'] });
            } finally {
                isClearing.value = false;
            }
        },
    };
};

const scanSingleFolder = async (dir: { path: string; type: string }) => {
    await scanFolder(dir.path, dir.type, false, 'incremental');
    toastMessage.value = t('scanner_view.toast_folder_incremental_started', {
        path: dir.path,
    });
};

const promptFreshRescanFolder = (dir: { path: string; type: string }) => {
    confirmModal.value = {
        show: true,
        title: t('scanner_view.fresh_rescan_folder'),
        message: t('scanner_view.fresh_folder_message', { path: dir.path }),
        confirmText: t('scanner.fresh_rescan_btn'),
        type: 'warning',
        action: async () => {
            confirmModal.value.show = false;
            await scanFolder(dir.path, dir.type, true, 'fresh');
            toastMessage.value = t('scanner_view.toast_folder_fresh_started', {
                path: dir.path,
            });
        },
    };
};

const enrichMissingPosters = async () => {
    isBatchEnriching.value = true;
    try {
        const data = await api.post<EnrichMissingResponse>(enrichMissing());
        toastMessage.value = t('scanner_view.toast_enriched', {
            count: data.result?.enriched_count || data.result?.total || 0,
        });
        router.reload({ only: ['scanStatus', 'stats'] });
    } catch {
    } finally {
        isBatchEnriching.value = false;
    }
};

const triggerConfirmAction = async () => {
    if (confirmModal.value.action) {
        await confirmModal.value.action();
    }
};

watch(
    () => scanStatus.value.logs?.length,
    async () => {
        await nextTick();
        const term = document.getElementById('terminal-feed');
        if (term) term.scrollTop = term.scrollHeight;
    },
);

const handleDocumentClick = (e: MouseEvent) => {
    if (
        isToolsMenuOpen.value &&
        toolsMenuRef.value &&
        !toolsMenuRef.value.contains(e.target as Node)
    ) {
        isToolsMenuOpen.value = false;
    }
};

const handleDocumentKeydown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && isToolsMenuOpen.value) {
        isToolsMenuOpen.value = false;
    }
};

onMounted(() => {
    fetchStatus();
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleDocumentKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleDocumentKeydown);
});
</script>

<template>
    <div>
        <Head :title="t('scanner_view.title')" />

        <!-- Header PageBanner -->
        <PageBanner
            class="mb-8"
            :icon="ScanLine"
            :title="t('scanner_view.title')"
            :description="t('scanner_view.subtitle')"
            :badge="`${monitoredDirs.length} ${t('scanner_view.folders_badge')}`"
        >
            <template #actions>
                <button
                    type="button"
                    @click="startScan"
                    :disabled="isScanning"
                    class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-5 py-2 text-xs font-black shadow-lg transition hover:brightness-105 active:scale-95 disabled:opacity-50"
                >
                    <Play class="h-4 w-4 fill-current" />
                    <span>{{ t('scanner_view.start_incremental_scan') }}</span>
                </button>

                <button
                    type="button"
                    @click="enrichMissingPosters"
                    :disabled="isBatchEnriching"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold transition active:scale-95 disabled:opacity-50"
                >
                    <RefreshCw
                        v-if="isBatchEnriching"
                        class="text-primary h-4 w-4 animate-spin"
                    />
                    <Sparkles v-else class="text-primary h-4 w-4" />
                    <span>{{ t('scanner_view.auto_download_artwork') }}</span>
                </button>

                <div ref="toolsMenuRef" class="relative">
                    <button
                        type="button"
                        @click.stop="isToolsMenuOpen = !isToolsMenuOpen"
                        :aria-expanded="isToolsMenuOpen"
                        aria-haspopup="menu"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold transition active:scale-95"
                    >
                        <SlidersHorizontal class="text-primary h-4 w-4" />
                        <span>{{ t('scanner_view.tools') }}</span>
                        <ChevronDown
                            class="text-muted-foreground h-3.5 w-3.5 transition-transform duration-200"
                            :class="isToolsMenuOpen ? 'rotate-180' : ''"
                        />
                    </button>

                    <div
                        v-if="isToolsMenuOpen"
                        role="menu"
                        class="cf-glass-popover border-border/80 absolute end-0 top-full z-40 mt-2 min-w-[230px] rounded-2xl border p-1.5 shadow-2xl"
                    >
                        <button
                            type="button"
                            role="menuitem"
                            :disabled="isScanning"
                            @click="
                                isToolsMenuOpen = false;
                                promptRescanIncremental();
                            "
                            class="text-foreground hover:bg-primary/10 hover:text-primary flex w-full cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-bold transition-colors disabled:opacity-50"
                        >
                            <RotateCcw class="text-primary h-4 w-4 shrink-0" />
                            <span>{{
                                t('scanner_view.incremental_rescan')
                            }}</span>
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            :disabled="isScanning"
                            @click="
                                isToolsMenuOpen = false;
                                promptRescanFresh();
                            "
                            class="text-warning-300 hover:bg-warning-500/15 flex w-full cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-bold transition-colors disabled:opacity-50"
                        >
                            <RotateCcw class="h-4 w-4 shrink-0" />
                            <span>{{
                                t('scanner_view.fresh_full_rescan')
                            }}</span>
                        </button>

                        <Link
                            :href="
                                subtitlesIndex.url({
                                    query: { tab: 'checker' },
                                })
                            "
                            role="menuitem"
                            @click="isToolsMenuOpen = false"
                            class="text-foreground hover:bg-primary/10 hover:text-primary flex w-full cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-bold transition-colors"
                        >
                            <ShieldCheck
                                class="text-primary h-4 w-4 shrink-0"
                            />
                            <span>{{
                                t('scanner_view.subtitle_checker')
                            }}</span>
                        </Link>

                        <div class="border-border/70 my-1 border-t" />

                        <button
                            type="button"
                            role="menuitem"
                            :disabled="isClearing || isScanning"
                            @click="
                                isToolsMenuOpen = false;
                                promptClearCatalog();
                            "
                            class="text-destructive hover:bg-destructive/15 flex w-full cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-bold transition-colors disabled:opacity-50"
                        >
                            <Trash2 class="h-4 w-4 shrink-0" />
                            <span>{{
                                t('scanner_view.clear_library_catalog')
                            }}</span>
                        </button>
                    </div>
                </div>
            </template>
        </PageBanner>

        <!-- 1. Stats Bento Row (Live Reactive Stats + 5th Collections Card) -->
        <div class="mb-8 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <div
                class="cf-glass border-border/80 flex items-center gap-4 rounded-2xl border p-5"
            >
                <div
                    class="bg-primary/15 text-primary flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                >
                    <Film class="h-5 w-5" />
                </div>
                <div>
                    <span
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                        >{{ t('scanner_view.indexed_movies') }}</span
                    >
                    <span
                        class="text-foreground mt-0.5 block text-2xl font-black tabular-nums"
                        >{{ currentStats.total_movies }}</span
                    >
                </div>
            </div>

            <div
                class="cf-glass border-border/80 flex items-center gap-4 rounded-2xl border p-5"
            >
                <div
                    class="bg-accent-500/15 text-accent-400 flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                >
                    <Tv class="h-5 w-5" />
                </div>
                <div>
                    <span
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                        >{{ t('scanner_view.tv_series') }}</span
                    >
                    <span
                        class="text-foreground mt-0.5 block text-2xl font-black tabular-nums"
                        >{{ currentStats.total_series }}
                        <span class="text-muted-foreground text-xs"
                            >({{ currentStats.total_episodes }}
                            {{ t('scanner_view.episodes_short') }})</span
                        ></span
                    >
                </div>
            </div>

            <div
                class="cf-glass border-border/80 flex items-center gap-4 rounded-2xl border p-5"
            >
                <div
                    class="bg-warning-500/15 text-warning-400 flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                >
                    <Layers class="h-5 w-5" />
                </div>
                <div>
                    <span
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                        >{{ t('scanner_view.collections') }}</span
                    >
                    <span
                        class="text-foreground mt-0.5 block text-2xl font-black tabular-nums"
                        >{{ currentStats.total_collections || 0 }}</span
                    >
                </div>
            </div>

            <div
                class="cf-glass border-border/80 flex items-center gap-4 rounded-2xl border p-5"
            >
                <div
                    class="bg-success-500/15 text-success-400 flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                >
                    <HardDrive class="h-5 w-5" />
                </div>
                <div>
                    <span
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                        >{{ t('scanner_view.indexed_size') }}</span
                    >
                    <span
                        class="text-foreground mt-0.5 block text-2xl font-black tabular-nums"
                        >{{ currentStats.storage_size_formatted }}</span
                    >
                </div>
            </div>

            <div
                class="cf-glass border-border/80 col-span-2 flex items-center gap-4 rounded-2xl border p-5 sm:col-span-1"
            >
                <div
                    class="bg-accent-500/15 text-accent-400 flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                >
                    <MessageSquare class="h-5 w-5" />
                </div>
                <div>
                    <span
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                        >{{ t('scanner_view.subtitles') }}</span
                    >
                    <span
                        class="text-foreground mt-0.5 block text-2xl font-black tabular-nums"
                        >{{ currentStats.total_subtitles }}</span
                    >
                </div>
            </div>
        </div>

        <!-- 2. Active Scan Progress & Control Bar -->
        <div
            v-if="
                isScanning ||
                scanStatus.status === 'scanning' ||
                scanStatus.status === 'paused'
            "
            class="cf-glass-elevated border-primary/35 shadow-primary/10 relative mb-8 space-y-4 overflow-hidden rounded-3xl border p-6 shadow-lg"
        >
            <div
                class="ambient-glow bg-primary/15 pointer-events-none absolute -end-20 -top-20 h-80 w-80"
            ></div>

            <div
                class="relative z-10 flex flex-wrap items-center justify-between gap-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="bg-primary/20 text-primary flex h-9 w-9 items-center justify-center rounded-xl"
                    >
                        <RefreshCw class="h-5 w-5 animate-spin" />
                    </div>
                    <div>
                        <h3
                            class="text-foreground flex items-center gap-2 text-sm font-extrabold"
                        >
                            <span>{{
                                t(
                                    'scanner_view.virtual_scanner_active_indexing',
                                )
                            }}</span>
                            <span
                                class="cinema-badge border-primary/35 bg-primary/15 text-primary border text-[11px] tabular-nums"
                            >
                                {{ scanStatus.processed_files }} /
                                {{ scanStatus.total_files }}
                            </span>
                        </h3>
                        <p
                            class="text-muted-foreground mt-0.5 max-w-lg truncate text-xs"
                        >
                            {{
                                scanStatus.current_file ||
                                t('scanner_view.processing_media_streams')
                            }}
                        </p>
                    </div>
                </div>

                <!-- Control Buttons -->
                <div class="flex items-center gap-2">
                    <button
                        v-if="isScanning"
                        type="button"
                        @click="pauseScan"
                        class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-1.5 text-xs font-bold"
                    >
                        <Pause class="h-3.5 w-3.5" />
                        <span>{{ t('common.pause') }}</span>
                    </button>
                    <button
                        v-if="isPaused"
                        type="button"
                        @click="resumeScan"
                        class="bg-primary text-primary-foreground flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold hover:brightness-105"
                    >
                        <Play class="h-3.5 w-3.5 fill-current" />
                        <span>{{ t('common.resume') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="cancelScan"
                        class="border-destructive/35 bg-destructive/20 text-destructive hover:bg-destructive/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-1.5 text-xs font-bold"
                    >
                        <XCircle class="h-3.5 w-3.5" />
                        <span>{{ t('common.cancel') }}</span>
                    </button>
                </div>
            </div>

            <!-- Progress Bar -->
            <div class="relative z-10 space-y-1">
                <div
                    class="border-border/80 bg-muted/40 h-3 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary relative h-full transition-all duration-300"
                        :style="{
                            width: `${scanStatus.progress_percent || 0}%`,
                        }"
                    ></div>
                </div>
                <div
                    class="text-muted-foreground flex justify-between text-xs font-bold tabular-nums"
                >
                    <span
                        >{{ t('common.progress') }}:
                        {{ scanStatus.progress_percent || 0 }}%</span
                    >
                    <span
                        >{{ scanStatus.processed_files }} /
                        {{ scanStatus.total_files }}
                        {{ t('common.files') }}</span
                    >
                </div>
            </div>
        </div>

        <!-- 3. Monitored Folders Grid (CreativeFlow Style) -->
        <div class="mb-8 space-y-4">
            <div class="flex items-center justify-between">
                <h3
                    class="text-foreground flex items-center gap-2 text-base font-bold"
                >
                    <Folder class="text-primary h-4 w-4" />
                    <span>{{
                        t('scanner_view.monitored_library_directories')
                    }}</span>
                </h3>
            </div>

            <!-- Folders List or Empty State -->
            <div
                v-if="monitoredDirs.length > 0"
                class="grid grid-cols-1 gap-4 md:grid-cols-2"
            >
                <div
                    v-for="(dir, idx) in monitoredDirs"
                    :key="dir.path"
                    class="cf-glass group border-border/80 hover:border-primary/45 flex flex-col justify-between space-y-4 rounded-2xl border p-5 transition"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <div
                                class="bg-primary/15 text-primary mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                            >
                                <Folder class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <h4
                                    class="text-foreground truncate font-mono text-xs font-bold"
                                    :title="dir.path"
                                >
                                    {{ dir.path }}
                                </h4>
                                <div class="mt-1 flex items-center gap-2">
                                    <span
                                        class="cinema-badge border-primary/35 bg-primary/15 text-primary border text-[11px]"
                                    >
                                        {{
                                            dir.type === 'movies'
                                                ? t('scanner_view.movies')
                                                : dir.type === 'series'
                                                  ? t('scanner_view.tv_series')
                                                  : t('scanner_view.mixed')
                                        }}
                                    </span>
                                    <span class="text-muted-foreground text-xs">
                                        {{ t('scanner_view.active_index') }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="promptRemoveDirectory(idx, dir)"
                            class="tap-area-y text-muted-foreground hover:bg-destructive/15 hover:text-destructive cursor-pointer rounded-lg p-1.5 transition-colors"
                            :title="t('scanner_view.remove_folder_2')"
                            :aria-label="t('scanner_view.remove_folder_2')"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </div>

                    <div
                        class="border-border/60 flex flex-wrap items-center justify-between gap-2 border-t pt-3"
                    >
                        <span
                            class="text-muted-foreground flex items-center gap-1 text-xs"
                        >
                            <CheckCircle2
                                class="text-success-400 h-3.5 w-3.5"
                            />
                            <span>{{ t('common.ready') }}</span>
                        </span>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="scanSingleFolder(dir)"
                                :disabled="isScanning"
                                class="tap-area-y border-primary/35 bg-primary/15 text-primary hover:bg-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition active:scale-95 disabled:opacity-50"
                            >
                                <Play class="h-3 w-3 fill-current" />
                                <span>{{ t('scanner_view.inc_scan') }}</span>
                            </button>

                            <button
                                type="button"
                                @click="promptFreshRescanFolder(dir)"
                                :disabled="isScanning"
                                class="cf-glass border-border/80 text-warning-300 hover:border-warning-500/40 hover:bg-warning-500/15 flex cursor-pointer items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-xs font-bold transition active:scale-95 disabled:opacity-50"
                                :title="
                                    t(
                                        'scanner_view.wipe_previous_items_from_this_folder',
                                    )
                                "
                            >
                                <RotateCcw class="h-3 w-3" />
                                <span>{{ t('scanner_view.fresh') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Clean Empty State when no folders added -->
            <div
                v-else
                class="cf-glass border-border/80 text-muted-foreground space-y-2 rounded-3xl border p-10 text-center"
            >
                <Folder class="text-primary/60 mx-auto h-8 w-8" />
                <p class="text-foreground text-sm font-bold">
                    {{ t('scanner_view.no_media_folders_added_yet') }}
                </p>
                <p class="text-muted-foreground mx-auto max-w-md text-xs">
                    {{ t('scanner_view.enter_your_movies_or_tv_shows_folder') }}
                </p>
            </div>

            <!-- Add Folder Form -->
            <form
                @submit.prevent="addDirectory"
                class="cf-glass border-border/80 flex flex-col items-center gap-3 rounded-2xl border p-4 sm:flex-row"
            >
                <div class="relative w-full flex-1">
                    <input
                        v-model="newDirPath"
                        :aria-label="t('scanner_view.add_folder')"
                        type="text"
                        :placeholder="
                            t(
                                'scanner_view.e_g_d_movies_or_c_users_hasan_videos',
                            )
                        "
                        class="cf-field border-border/80 bg-card/80 text-foreground placeholder:text-muted-foreground focus:border-primary h-10 w-full rounded-xl border ps-10 pe-4 text-xs focus:outline-none"
                    />
                    <FolderPlus
                        class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                    />
                </div>

                <div class="flex w-full items-center gap-2 sm:w-auto">
                    <select
                        v-model="newDirType"
                        :aria-label="t('scanner_view.content_type')"
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 cursor-pointer rounded-xl border px-3 text-xs font-bold focus:outline-none"
                    >
                        <option value="mixed" class="bg-card text-foreground">
                            {{ t('scanner_view.mixed_content') }}
                        </option>
                        <option value="movies" class="bg-card text-foreground">
                            {{ t('scanner_view.movies_only') }}
                        </option>
                        <option value="series" class="bg-card text-foreground">
                            {{ t('scanner_view.tv_series_only') }}
                        </option>
                    </select>

                    <button
                        type="submit"
                        :disabled="isAddingDir || !newDirPath.trim()"
                        class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-10 cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold whitespace-nowrap shadow-sm transition hover:brightness-105 active:scale-95 disabled:opacity-50"
                    >
                        <FolderPlus class="h-4 w-4" />
                        <span>{{ t('scanner_view.add_folder_2') }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- 4. Real-time Diagnostic Terminal Feed -->
        <div class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6">
            <div
                class="border-border/70 flex flex-wrap items-center justify-between gap-3 border-b pb-4"
            >
                <div class="flex items-center gap-2">
                    <Terminal class="text-primary h-4 w-4" />
                    <h3 class="text-foreground text-sm font-extrabold">
                        {{ t('scanner_view.diagnostic_real_time_console') }}
                    </h3>
                </div>

                <!-- Filter badges -->
                <div class="flex items-center gap-1 text-[11px]">
                    <button
                        v-for="flt in [
                            'all',
                            'success',
                            'info',
                            'error',
                        ] as const"
                        :key="flt"
                        type="button"
                        @click="terminalFilter = flt"
                        class="tap-area-y cursor-pointer rounded-lg px-2.5 py-1 font-bold uppercase transition"
                        :class="
                            terminalFilter === flt
                                ? 'bg-primary text-primary-foreground font-black shadow-xs'
                                : 'bg-muted/50 text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ flt }}
                    </button>
                </div>
            </div>

            <!-- Terminal Output Window -->
            <div
                id="terminal-feed"
                class="custom-scrollbar border-border/60 h-64 space-y-1.5 overflow-y-auto rounded-2xl border bg-black/80 p-4 font-mono text-xs tabular-nums"
            >
                <div
                    v-for="(log, idx) in filteredLogs"
                    :key="idx"
                    class="flex items-start gap-2.5 leading-relaxed"
                >
                    <span class="text-ink-muted shrink-0 select-none"
                        >[{{ log.time }}]</span
                    >
                    <span
                        :class="{
                            'text-success-400': log.level === 'success',
                            'text-primary': log.level === 'info',
                            'text-warning-400': log.level === 'warning',
                            'text-destructive font-bold': log.level === 'error',
                        }"
                    >
                        {{ log.message }}
                    </span>
                </div>

                <div
                    v-if="filteredLogs.length === 0"
                    class="text-muted-foreground py-12 text-center italic"
                >
                    {{ t('scanner_view.scanner_console_idle_start_a_scan_to') }}
                </div>
            </div>
        </div>

        <!-- Custom Confirm Modal -->
        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            :confirm-text="confirmModal.confirmText"
            :type="confirmModal.type"
            @confirm="triggerConfirmAction"
            @cancel="confirmModal.show = false"
        />
    </div>
</template>
