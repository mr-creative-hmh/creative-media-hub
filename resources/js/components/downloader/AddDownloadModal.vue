<script setup lang="ts">
import { ref, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import {
    useDownloader,
    DownloaderInspection,
    DownloaderSettings,
} from '@/composables/useDownloader';
import TorrentFileSelector from '@/components/downloader/TorrentFileSelector.vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/common/ActionButton.vue';
import {
    DownloadCloud,
    Sparkles,
    HardDrive,
    Clock,
    Folder,
    Magnet,
    Zap,
    FileUp,
} from '@lucide/vue';

const props = defineProps<{
    open: boolean;
    settingsForm: DownloaderSettings;
    destinations?: {
        movies: string;
        series: string;
        default: string;
    };
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t } = useI18n();
const toast = useToast();
const { inspectUrl, inspectTorrentFile, addDownload } = useDownloader();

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

const defaultTargetFolder = computed(() => {
    if (newType.value === 'series') {
        return (
            props.settingsForm.series_download_path ||
            props.destinations?.series ||
            'H:\\Entertainment\\TV Shows'
        );
    }
    return (
        props.settingsForm.movies_download_path ||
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
        emit('close');
    } finally {
        isSubmitting.value = false;
    }
};
</script>

<template>
    <BaseModal
        :open="open"
        :title="t('downloader.add_download_torrent_job')"
        :icon="DownloadCloud"
        size="lg"
        body-class="custom-scrollbar min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4 sm:px-6"
        @close="emit('close')"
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
                            ? 'border-accent-400 bg-accent-600 shadow-accent-600/30 text-white shadow-md'
                            : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                    "
                >
                    <Magnet class="h-4 w-4" />
                    <span>🧲 {{ t('downloader.torrent_magnet_file') }}</span>
                </button>
                <button
                    type="button"
                    @click="downloadMode = 'direct'"
                    class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold transition"
                    :class="
                        downloadMode === 'direct'
                            ? 'border-accent-400 bg-accent-500 shadow-accent-500/30 text-surface font-black shadow-md'
                            : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                    "
                >
                    <Zap class="h-4 w-4" />
                    <span>⚡ {{ t('downloader.direct_http_stream') }}</span>
                </button>
            </div>
        </div>

        <!-- URL or File Input -->
        <div>
            <div class="mb-1 flex items-center justify-between">
                <label class="text-muted-foreground text-xs font-bold">
                    {{
                        downloadMode === 'torrent'
                            ? t('downloader.magnet_link_or_torrent_file_url')
                            : t('downloader.direct_file_url')
                    }}
                </label>
                <span
                    v-if="isInspecting || isUploadingTorrent"
                    class="text-accent-400 flex items-center gap-1 font-mono text-xs"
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

                <ActionButton
                    variant="outline"
                    class="h-11"
                    :loading="isInspecting"
                    :disabled="!newUrl.trim()"
                    :label="t('downloader.inspect')"
                    @click="handleInspectUrl"
                >
                    <template #icon>
                        <Sparkles class="text-accent-400 size-3.5" />
                    </template>
                </ActionButton>

                <ActionButton
                    v-if="downloadMode === 'torrent'"
                    variant="outline"
                    class="text-accent-200 hover:text-accent-200 h-11"
                    collapse="sm"
                    :loading="isUploadingTorrent"
                    :disabled="isInspecting"
                    :label="t('downloader.upload_torrent')"
                    :title="t('downloader.upload_local_torrent_file_directly')"
                    @click="triggerTorrentFileInput"
                >
                    <template #icon>
                        <FileUp class="text-accent-400 size-3.5" />
                    </template>
                </ActionButton>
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
                    class="focus:border-accent-500 bg-surface-raised h-11 w-full cursor-pointer rounded-xl border border-white/15 px-3 text-xs text-white outline-none"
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
        <TorrentFileSelector
            v-if="
                inspectionData &&
                inspectionData.files &&
                inspectionData.files.length > 0
            "
            v-model:selected-file-indexes="selectedFileIndexes"
            v-model:view-mode="viewMode"
            :inspection-data="inspectionData"
        />

        <!-- Destination Folder Selector: Default vs Custom -->
        <div class="space-y-2 border-t border-white/10 pt-1">
            <div class="flex items-center justify-between">
                <label class="text-muted-foreground block text-xs font-bold">{{
                    t('downloader.destination_download_folder')
                }}</label>
                <span class="text-ink-muted text-2xs">
                    {{ t('downloader.preserves_internal_folder_layout') }}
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
                        <div class="text-xs font-bold">
                            {{ t('downloader.default_library') }}
                        </div>
                        <div class="text-muted-foreground text-2xs truncate">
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
                        <div class="text-xs font-bold">
                            {{ t('downloader.custom_folder') }}
                        </div>
                        <div class="text-muted-foreground text-2xs">
                            {{ t('downloader.select_custom_path') }}
                        </div>
                    </div>
                </button>
            </div>

            <div v-if="destinationType === 'custom'" class="pt-1">
                <input
                    type="text"
                    v-model="customFolder"
                    placeholder="e.g. D:\Downloads\Special"
                    class="border-accent-500/40 focus:border-accent-400 text-accent-200 h-10 w-full rounded-xl border bg-white/[0.04] px-3 font-mono text-xs outline-none"
                />
            </div>
        </div>

        <template #footer>
            <Button variant="ghost" @click="emit('close')">
                {{ t('common.close') }}
            </Button>
            <ActionButton
                action="download"
                :loading="isSubmitting"
                :loading-text="t('downloader.start_download')"
                :disabled="
                    !newTitle.trim() ||
                    (downloadMode === 'torrent' &&
                        selectedFileIndexes.length === 0)
                "
                :label="t('downloader.start_download')"
                @click="handleAddSubmit"
            />
        </template>
    </BaseModal>
</template>
