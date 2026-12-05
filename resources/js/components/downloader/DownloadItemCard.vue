<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { formatSpeed } from '@/lib/formatters';
import { useDownloader, DownloadItem } from '@/composables/useDownloader';
import DownloadStageStepper from '@/components/downloader/DownloadStageStepper.vue';
import DownloadDetailsDrawer from '@/components/downloader/DownloadDetailsDrawer.vue';
import { translateOrRaw as translateLabel } from './downloaderLabels';
import {
    Play,
    Pause,
    Trash2,
    Film,
    Tv,
    RotateCcw,
    AlertTriangle,
    Magnet,
    Square,
    ChevronDown,
    ChevronUp,
    Layers,
    PlayCircle,
    FolderCheck,
} from '@lucide/vue';

defineProps<{
    item: DownloadItem;
    expanded: boolean;
    organizing: boolean;
    copiedHash: string | null;
}>();

const emit = defineEmits<{
    (e: 'toggleDetails', id: number): void;
    (e: 'organize', item: DownloadItem): void;
    (e: 'stop', item: DownloadItem): void;
    (e: 'copyHash', hash: string): void;
}>();

const { t } = useI18n();
const {
    formatBytes,
    getProgressPercent,
    getETA,
    pauseDownload,
    resumeDownload,
    retryDownload,
    deleteDownload,
} = useDownloader();

function translateOrRaw(group: 'stages' | 'statuses', value: string): string {
    return translateLabel(t, group, value);
}

function getItemWatchUrl(item: DownloadItem): string | null {
    if (!item.indexed_id) return null;
    return item.media_type === 'series'
        ? `/series/${item.indexed_id}`
        : `/movies/${item.indexed_id}`;
}
</script>

<template>
    <div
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
                            ? 'border-accent-500/30 bg-accent-500/10 text-accent-400'
                            : 'border-accent-500/30 bg-accent-500/10 text-accent-400'
                    "
                >
                    <Magnet
                        v-if="item.download_type === 'torrent'"
                        class="text-accent-400 h-5 w-5"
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
                            class="rounded-full px-2 py-0.5 font-mono text-[11px] font-bold tracking-wider uppercase"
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
                            {{ translateOrRaw('statuses', item.status) }}
                        </span>
                        <span
                            v-if="item.download_type === 'torrent'"
                            class="border-accent-500/30 bg-accent-500/20 text-accent-300 rounded-md border px-2 py-0.5 font-mono text-[11px] font-bold"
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
                            class="flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[11px] font-bold"
                            :class="
                                (item.num_seeders || 0) > 0
                                    ? 'border-success-500/30 bg-success-500/10 text-success-300'
                                    : 'text-muted-foreground border-ink-faint bg-surface-overlay'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    (item.num_seeders || 0) > 0
                                        ? 'bg-success-400 animate-pulse'
                                        : 'bg-ink-muted'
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
                            class="flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[11px] font-bold"
                            :class="
                                (item.connections || 0) > 0
                                    ? 'border-accent-500/30 bg-accent-500/10 text-accent-300'
                                    : 'text-muted-foreground border-ink-faint bg-surface-overlay'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    (item.connections || 0) > 0
                                        ? 'bg-accent-400'
                                        : 'bg-ink-muted'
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
                            class="text-muted-foreground flex flex-wrap items-center gap-3 font-mono text-xs"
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
                                    (item.upload_speed_bytes_sec || 0) > 0
                                "
                                class="text-accent-300"
                            >
                                ⬆
                                {{
                                    formatSpeed(
                                        item.upload_speed_bytes_sec || 0,
                                    )
                                }}
                            </span>
                            <span
                                v-if="item.status === 'downloading'"
                                class="text-ink-soft"
                                >ETA: {{ getETA(item) }}</span
                            >
                            <span
                                v-if="
                                    item.destination_folder ||
                                    item.destination_path
                                "
                                class="text-ink-muted max-w-xs truncate text-[11px]"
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
                    class="tap-area-y bg-success-500 shadow-success-500/20 hover:bg-success-400 text-surface flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-black shadow-lg transition"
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
                    @click="emit('organize', item)"
                    :disabled="organizing"
                    class="border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition disabled:opacity-50"
                    :title="t('downloader.organize_and_scan_into_library_now')"
                >
                    <FolderCheck
                        class="h-4 w-4"
                        :class="{
                            'animate-spin': organizing,
                        }"
                    />
                    <span>{{
                        organizing
                            ? t('downloader.organizing')
                            : t('downloader.organize_and_scan')
                    }}</span>
                </button>

                <button
                    v-if="item.status === 'downloading'"
                    @click="pauseDownload(item.id)"
                    class="hover:border-warning-500/40 hover:bg-warning-500/20 hover:text-warning-300 text-ink-soft cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 transition"
                    :title="t('common.pause')"
                    :aria-label="t('common.pause')"
                >
                    <Pause class="h-4 w-4" />
                </button>

                <button
                    v-if="
                        item.status === 'downloading' ||
                        item.status === 'paused'
                    "
                    @click="emit('stop', item)"
                    class="hover:border-danger-500/40 hover:bg-danger-500/20 hover:text-danger-300 text-ink-soft cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 transition"
                    :title="t('downloader.stop')"
                    :aria-label="t('downloader.stop')"
                >
                    <Square class="h-4 w-4" />
                </button>

                <button
                    v-if="item.status === 'paused'"
                    @click="resumeDownload(item.id)"
                    class="hover:border-accent-500/40 hover:bg-accent-500/20 hover:text-accent-300 text-ink-soft cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 transition"
                    :title="t('common.resume')"
                    :aria-label="t('common.resume')"
                >
                    <Play class="h-4 w-4" />
                </button>

                <button
                    v-if="item.status === 'failed'"
                    @click="retryDownload(item.id)"
                    class="hover:border-accent-500/40 hover:bg-accent-500/20 hover:text-accent-300 text-ink-soft cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 transition"
                    :title="t('downloader.retry')"
                    :aria-label="t('downloader.retry')"
                >
                    <RotateCcw class="h-4 w-4" />
                </button>

                <!-- Details Drawer Toggle -->
                <button
                    @click="emit('toggleDetails', item.id)"
                    class="tap-area-y text-ink-soft flex cursor-pointer items-center gap-1.5 rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold transition hover:bg-white/10"
                    :title="t('downloader.toggle_torrent_details_and_files')"
                    :aria-label="
                        t('downloader.toggle_torrent_details_and_files')
                    "
                >
                    <Layers class="text-accent-400 h-3.5 w-3.5" />
                    <span class="hidden sm:inline">{{
                        t('common.details')
                    }}</span>
                    <ChevronDown
                        v-if="!expanded"
                        class="text-muted-foreground h-3.5 w-3.5"
                    />
                    <ChevronUp v-else class="text-accent-400 h-3.5 w-3.5" />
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

        <DownloadStageStepper :item="item" />

        <!-- Stalled / Error Warning Banner -->
        <div
            v-if="item.error_details && item.error_details.includes('Stalled')"
            class="border-warning-500/30 bg-warning-500/10 text-warning-300 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-xs"
        >
            <div class="flex items-center gap-2">
                <AlertTriangle class="text-warning-400 h-4 w-4 shrink-0" />
                <span>{{ item.error_details }}</span>
            </div>
            <div class="flex items-center gap-2">
                <button
                    @click="retryDownload(item.id)"
                    class="border-warning-500/40 bg-warning-500/20 text-warning-200 hover:bg-warning-500/30 cursor-pointer rounded-lg border px-2.5 py-1 text-xs font-bold transition"
                >
                    {{ t('downloader.force_re_check') }}
                </button>
            </div>
        </div>

        <!-- Expandable Torrent Details Drawer -->
        <transition name="fade">
            <DownloadDetailsDrawer
                v-if="expanded"
                :item="item"
                :copied-hash="copiedHash"
                @copy-hash="emit('copyHash', $event)"
            />
        </transition>
    </div>
</template>
