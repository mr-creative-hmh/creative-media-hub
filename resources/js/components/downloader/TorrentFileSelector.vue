<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';
import { DownloaderInspection } from '@/composables/useDownloader';
import TorrentTreeItem from '@/components/downloader/TorrentTreeItem.vue';
import {
    Check,
    Film,
    FileText,
    File,
    FolderTree,
    ListFilter,
} from '@lucide/vue';

const props = defineProps<{
    inspectionData: DownloaderInspection;
}>();

const selectedFileIndexes = defineModel<number[]>('selectedFileIndexes', {
    required: true,
});
const viewMode = defineModel<'tree' | 'flat'>('viewMode', { required: true });

const { t, isRTL } = useI18n();

const selectAllFiles = () => {
    selectedFileIndexes.value = props.inspectionData.files.map((f) => f.index);
};

const selectVideosOnly = () => {
    const vids = props.inspectionData.files
        .filter((f) => f.is_video)
        .map((f) => f.index);
    selectedFileIndexes.value =
        vids.length > 0 ? vids : props.inspectionData.files.map((f) => f.index);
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
        selectedFileIndexes.value = [...selectedFileIndexes.value, idx];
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

const selectedTotalBytes = computed(() =>
    props.inspectionData.files
        .filter((f) => selectedFileIndexes.value.includes(f.index))
        .reduce((sum, f) => sum + (f.size || 0), 0),
);
</script>

<template>
    <div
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
                    <FolderTree class="h-4 w-4 text-purple-400" />
                    <span>{{ t('downloader.torrent_files_and_folders') }}</span>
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
                        :title="t('downloader.view_hierarchical_folder_tree')"
                    >
                        <FolderTree class="h-3 w-3" />
                        <span>{{ t('downloader.tree') }}</span>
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
                        :title="t('downloader.view_flat_list_of_files')"
                    >
                        <ListFilter class="h-3 w-3" />
                        <span>{{ t('downloader.list') }}</span>
                    </button>
                </div>

                <!-- Quick Filters -->
                <div class="flex items-center gap-1 text-[10px]">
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
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <div
                        class="flex h-4 w-4 shrink-0 items-center justify-center rounded border transition"
                        :class="
                            selectedFileIndexes.includes(file.index)
                                ? 'border-purple-400 bg-purple-500 text-slate-950'
                                : 'border-slate-600 bg-black/40'
                        "
                    >
                        <Check
                            v-if="selectedFileIndexes.includes(file.index)"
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
                    <File v-else class="h-3.5 w-3.5 shrink-0 text-slate-500" />

                    <span
                        class="truncate font-mono text-[11px]"
                        :title="file.path"
                    >
                        {{ file.path }}
                    </span>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <span
                        v-if="file.is_video"
                        class="py-0.2 border-accent-500/30 bg-accent-500/15 text-accent-300 rounded border px-1.5 text-[9px] font-bold uppercase"
                    >
                        video
                    </span>
                    <span class="text-muted-foreground font-mono text-[10px]">{{
                        formatBytes(file.size)
                    }}</span>
                </div>
            </div>
        </div>

        <!-- Footer Stats -->
        <div
            class="flex items-center justify-between border-t border-purple-500/20 pt-2 font-mono text-[11px] text-purple-300"
        >
            <span class="flex items-center gap-2">
                <span>{{ t('downloader.selected_size') }}</span>
                <strong class="text-white">{{
                    formatBytes(selectedTotalBytes)
                }}</strong>
                <span class="text-[10px] text-slate-500"
                    >/ {{ formatBytes(inspectionData.total_bytes) }}</span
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
</template>
