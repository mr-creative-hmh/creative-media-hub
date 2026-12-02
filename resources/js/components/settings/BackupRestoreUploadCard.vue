<script setup lang="ts">
import { ref, watch } from 'vue';
import { RefreshCw, UploadCloud, RotateCcw, FolderArchive } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';
import type { RestoreMode } from '@/components/settings/types';

defineProps<{
    isRestoring: boolean;
    selectedSections: string[];
}>();

const emit = defineEmits<{
    (e: 'restore'): void;
}>();

const selectedFile = defineModel<File | null>('selectedFile', {
    required: true,
});
const restoreMode = defineModel<RestoreMode>('restoreMode', {
    required: true,
});

const { t } = useI18n();

const fileInputRef = ref<HTMLInputElement | null>(null);

const onFileSelected = (e: Event) => {
    const target = e.target as HTMLInputElement;
    if (target.files && target.files[0]) {
        selectedFile.value = target.files[0];
    }
};

/** Reset the native file input once the parent clears the selection (after a successful restore). */
watch(selectedFile, (file) => {
    if (!file && fileInputRef.value) {
        fileInputRef.value.value = '';
    }
});
</script>

<template>
    <div
        class="border-border/80 bg-card/40 flex flex-col justify-between space-y-4 rounded-2xl border p-5"
    >
        <div class="space-y-3">
            <div
                class="text-foreground flex items-center gap-2 text-sm font-bold"
            >
                <UploadCloud class="text-primary size-4" />
                <span>{{ t('settings_view.restore_file_title') }}</span>
            </div>
            <p class="text-muted-foreground text-xs leading-relaxed">
                {{ t('settings_view.restore_file_description') }}
            </p>

            <!-- File Selector Dropzone -->
            <div
                class="border-border/80 hover:border-primary/45 rounded-2xl border-2 border-dashed p-4 text-center transition-colors"
            >
                <input
                    ref="fileInputRef"
                    type="file"
                    accept=".json,.sqlite,.db"
                    class="hidden"
                    @change="onFileSelected"
                    id="backup-file-input"
                />
                <label
                    for="backup-file-input"
                    class="flex cursor-pointer flex-col items-center gap-2"
                >
                    <FolderArchive class="text-primary size-7" />
                    <div class="text-foreground text-xs font-bold">
                        {{
                            selectedFile
                                ? selectedFile.name
                                : t('settings_view.choose_backup_file')
                        }}
                    </div>
                    <span
                        class="text-muted-foreground text-[11px] tabular-nums"
                    >
                        {{
                            selectedFile
                                ? formatBytes(selectedFile.size)
                                : t('settings_view.browse_files')
                        }}
                    </span>
                </label>
            </div>

            <!-- Mode Selector -->
            <div class="space-y-1.5 pt-1">
                <label class="text-foreground/85 block text-xs font-bold">
                    {{ t('settings_view.restore_mode_label') }}
                </label>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        @click="restoreMode = 'overwrite'"
                        class="tap-area-y cursor-pointer rounded-xl border p-2.5 text-start text-xs font-bold transition"
                        :class="
                            restoreMode === 'overwrite'
                                ? 'border-primary/45 bg-primary/15 text-primary ring-primary/30 ring-1'
                                : 'border-border/80 bg-card/50 text-muted-foreground hover:text-foreground'
                        "
                    >
                        <div class="font-black">
                            {{ t('settings_view.restore_mode_overwrite') }}
                        </div>
                        <span class="mt-0.5 block text-[11px] opacity-75">{{
                            t('settings_view.restore_mode_overwrite_hint')
                        }}</span>
                    </button>

                    <button
                        type="button"
                        @click="restoreMode = 'merge'"
                        class="tap-area-y cursor-pointer rounded-xl border p-2.5 text-start text-xs font-bold transition"
                        :class="
                            restoreMode === 'merge'
                                ? 'border-primary/45 bg-primary/15 text-primary ring-primary/30 ring-1'
                                : 'border-border/80 bg-card/50 text-muted-foreground hover:text-foreground'
                        "
                    >
                        <div class="font-black">
                            {{ t('settings_view.restore_mode_merge') }}
                        </div>
                        <span class="mt-0.5 block text-[11px] opacity-75">{{
                            t('settings_view.restore_mode_merge_hint')
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <button
            type="button"
            @click="emit('restore')"
            :disabled="
                !selectedFile || isRestoring || selectedSections.length === 0
            "
            class="bg-primary text-primary-foreground shadow-primary/20 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-black shadow-lg transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-40"
        >
            <RefreshCw v-if="isRestoring" class="size-4 animate-spin" />
            <RotateCcw v-else class="size-4" />
            <span>{{
                isRestoring
                    ? t('settings_view.restoring')
                    : selectedSections.length === 0
                      ? t('settings_view.select_section_hint')
                      : t('settings_view.restore_selected_button', {
                            count: selectedSections.length,
                        })
            }}</span>
        </button>
    </div>
</template>
