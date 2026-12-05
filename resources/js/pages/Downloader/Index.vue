<script setup lang="ts">
import { ref, computed, watch, onMounted, defineAsyncComponent } from 'vue';

const { play } = usePlayer();
import { Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { useDownloader, DownloadItem } from '@/composables/useDownloader';
import { usePlayer } from '@/composables/usePlayer';
import PageBanner from '@/components/common/PageBanner.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import DownloaderMetricsBar from '@/components/downloader/DownloaderMetricsBar.vue';
import DownloadItemCard from '@/components/downloader/DownloadItemCard.vue';
import AddDownloadModal from '@/components/downloader/AddDownloadModal.vue';
import DownloaderSettingsModal from '@/components/downloader/DownloaderSettingsModal.vue';
import DownloaderGuideModal from '@/components/downloader/DownloaderGuideModal.vue';

const FastOrganizeModal = defineAsyncComponent(
    () => import('@/components/scout/FastOrganizeModal.vue'),
);
import {
    DownloadCloud,
    Plus,
    FolderSync,
    HelpCircle,
    Settings,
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

const { t } = useI18n();
const toast = useToast();
const {
    downloads,
    activeDownloads,
    completedDownloads,
    totalSpeedDownFormatted,
    totalSpeedUpFormatted,
    fetchDownloads,
    stopDownload,
    organizeDownload,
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
                        class="border-danger-500/40 bg-danger-500/20 text-2xs text-danger-300 hover:bg-danger-500/30 ms-1 cursor-pointer rounded-full border px-2 py-0.5 font-bold transition"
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
        <DownloaderMetricsBar
            :speed-down-formatted="totalSpeedDownFormatted"
            :speed-up-formatted="totalSpeedUpFormatted"
            :active-count="activeDownloads.length"
            :completed-count="completedDownloads.length"
        />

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
            <DownloadItemCard
                v-for="item in paginatedDownloads"
                :key="item.id"
                :item="item"
                :expanded="!!expandedDetails[item.id]"
                :organizing="!!organizingIds[item.id]"
                :copied-hash="copiedHash"
                @toggle-details="toggleDetails"
                @organize="handleOrganize"
                @stop="handleStop"
                @copy-hash="copyInfoHash"
            />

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
        <AddDownloadModal
            :open="showAddModal"
            :settings-form="settingsForm"
            :destinations="destinations"
            @close="showAddModal = false"
        />

        <!-- Downloader Settings Modal -->
        <DownloaderSettingsModal
            v-model:settings-form="settingsForm"
            :open="showSettingsModal"
            @close="showSettingsModal = false"
        />

        <!-- Explain Modal -->
        <DownloaderGuideModal
            :open="showExplainModal"
            @close="showExplainModal = false"
        />
        <FastOrganizeModal
            v-if="showFastOrganize"
            :is-open="showFastOrganize"
            @close="showFastOrganize = false"
            @organized="fetchDownloads"
        />
    </div>
</template>
