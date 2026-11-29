<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';
import { DownloadItem } from '@/composables/useDownloader';
import { Check, Copy, FileText, Activity } from '@lucide/vue';

defineProps<{
    item: DownloadItem;
    copiedHash: string | null;
}>();

const emit = defineEmits<{
    (e: 'copyHash', hash: string): void;
}>();

const { t } = useI18n();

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
</script>

<template>
    <div
        class="glass-panel border-accent-500/20 space-y-4 rounded-xl border bg-slate-950/60 p-4 font-mono text-xs"
    >
        <!-- Metadata Grid -->
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
            <div
                v-if="item.info_hash"
                class="rounded-lg border border-white/10 bg-white/5 p-2.5"
            >
                <span
                    class="text-muted-foreground mb-1 block font-sans text-[10px] font-bold uppercase"
                    >InfoHash</span
                >
                <div class="flex items-center justify-between gap-1">
                    <span
                        class="truncate text-[11px] text-slate-300"
                        :title="item.info_hash"
                        >{{ item.info_hash }}</span
                    >
                    <button
                        @click="emit('copyHash', item.info_hash)"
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
                    {{ formatBytes(item.torrent_files.piece_length) }}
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
                    >{{ t('downloader.organized_library_path') }}</span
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
        <div v-if="getItemFiles(item).length > 0" class="space-y-2">
            <span
                class="flex items-center gap-1.5 font-sans text-[11px] font-bold text-slate-300"
            >
                <FileText class="text-accent-400 h-3.5 w-3.5" />
                <span
                    >{{ t('downloader.download_payload_files_progress') }} ({{
                        getItemFiles(item).length
                    }})</span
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
                        <div class="mt-1 flex items-center gap-2">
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
                        <span class="font-semibold text-slate-300">{{
                            formatBytes(file.completedLength)
                        }}</span>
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
                    <Activity class="text-success-400 h-3.5 w-3.5" />
                    <span>{{
                        t('downloader.ongoing_pipeline_operations_log')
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
                    <span class="mt-0.5 shrink-0 text-[10px] text-slate-500">{{
                        log.time
                    }}</span>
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
                            'text-success-300': log.level === 'success',
                            'text-danger-400': log.level === 'error',
                            'text-warning-300': log.level === 'warning',
                            'text-slate-300':
                                !log.level || log.level === 'info',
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
                {{ t('downloader.no_recorded_operations_yet_for_this') }}
            </div>
        </div>
    </div>
</template>
