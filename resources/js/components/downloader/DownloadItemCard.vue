<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { formatSpeed } from '@/lib/formatters';
import { useDownloader, DownloadItem } from '@/composables/useDownloader';
import DownloadStageStepper from '@/components/downloader/DownloadStageStepper.vue';
import DownloadDetailsDrawer from '@/components/downloader/DownloadDetailsDrawer.vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { Button } from '@/components/ui/button';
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
                            class="text-2xs rounded-full px-2 py-0.5 font-mono font-bold tracking-wider uppercase"
                            :class="{
                                'border-accent-500/30 bg-accent-500/20 text-accent-300 border':
                                    item.status === 'downloading',
                                'border-success-500/30 bg-success-500/20 text-success-300 border':
                                    item.status === 'completed',
                                'border-warning-500/30 bg-warning-500/20 text-warning-300 border':
                                    item.status === 'paused',
                                'border-info-500/30 bg-info-500/20 text-info-300 border':
                                    item.status === 'queued',
                                'border-danger-500/30 bg-danger-500/20 text-danger-300 border':
                                    item.status === 'failed',
                            }"
                        >
                            {{ translateOrRaw('statuses', item.status) }}
                        </span>
                        <span
                            v-if="item.download_type === 'torrent'"
                            class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs rounded-md border px-2 py-0.5 font-mono font-bold"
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
                            class="text-2xs flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono font-bold"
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
                            class="text-2xs flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono font-bold"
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
                                class="text-ink-muted text-2xs max-w-xs truncate"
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
                class="flex shrink-0 flex-wrap items-center justify-end gap-2 self-end md:self-center"
            >
                <Button
                    v-if="
                        (item.workflow_stage === 'ready' ||
                            item.status === 'completed') &&
                        getItemWatchUrl(item)
                    "
                    as-child
                    size="sm"
                    class="tap-area-y bg-success-500 hover:bg-success-400 text-surface shadow-success-500/20 max-sm:min-h-11"
                >
                    <Link :href="getItemWatchUrl(item)!">
                        <PlayCircle />
                        <span>{{ t('downloader.watch_now') }}</span>
                    </Link>
                </Button>

                <ActionButton
                    v-if="
                        (item.status === 'completed' ||
                            item.workflow_stage === 'failed' ||
                            (!item.organized_path &&
                                item.downloaded_bytes > 0)) &&
                        !getItemWatchUrl(item)
                    "
                    variant="outline"
                    size="sm"
                    class="text-accent-300 hover:bg-accent-500/20 hover:text-accent-300"
                    :icon="FolderCheck"
                    :loading="organizing"
                    :loading-text="t('downloader.organizing')"
                    :label="t('downloader.organize_and_scan')"
                    :title="t('downloader.organize_and_scan_into_library_now')"
                    @click="emit('organize', item)"
                />

                <Button
                    v-if="item.status === 'downloading'"
                    variant="outline"
                    size="icon-sm"
                    class="text-ink-soft hover:bg-warning-500/20 hover:text-warning-300 max-sm:size-11"
                    :title="t('common.pause')"
                    :aria-label="t('common.pause')"
                    @click="pauseDownload(item.id)"
                >
                    <Pause />
                </Button>

                <Button
                    v-if="
                        item.status === 'downloading' ||
                        item.status === 'paused'
                    "
                    variant="outline"
                    size="icon-sm"
                    class="text-ink-soft hover:bg-danger-500/20 hover:text-danger-300 max-sm:size-11"
                    :title="t('downloader.stop')"
                    :aria-label="t('downloader.stop')"
                    @click="emit('stop', item)"
                >
                    <Square />
                </Button>

                <Button
                    v-if="item.status === 'paused'"
                    variant="outline"
                    size="icon-sm"
                    class="text-ink-soft hover:bg-accent-500/20 hover:text-accent-300 max-sm:size-11"
                    :title="t('common.resume')"
                    :aria-label="t('common.resume')"
                    @click="resumeDownload(item.id)"
                >
                    <Play />
                </Button>

                <Button
                    v-if="item.status === 'failed'"
                    variant="outline"
                    size="icon-sm"
                    class="text-ink-soft hover:bg-accent-500/20 hover:text-accent-300 max-sm:size-11"
                    :title="t('downloader.retry')"
                    :aria-label="t('downloader.retry')"
                    @click="retryDownload(item.id)"
                >
                    <RotateCcw />
                </Button>

                <!-- Details Drawer Toggle -->
                <Button
                    variant="outline"
                    size="sm"
                    class="tap-area-y text-ink-soft max-sm:min-h-11"
                    @click="emit('toggleDetails', item.id)"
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
                </Button>

                <Button
                    variant="outline"
                    size="icon-sm"
                    class="text-muted-foreground hover:bg-danger-500/20 hover:text-danger-400 max-sm:size-11"
                    :title="t('common.delete')"
                    :aria-label="t('common.delete')"
                    @click="deleteDownload(item.id)"
                >
                    <Trash2 />
                </Button>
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
                <Button
                    variant="outline"
                    size="sm"
                    class="text-warning-200 hover:bg-warning-500/30 hover:text-warning-200"
                    @click="retryDownload(item.id)"
                >
                    {{ t('downloader.force_re_check') }}
                </Button>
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
