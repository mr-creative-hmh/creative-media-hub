<script setup lang="ts">
import { Check, Copy, FileVideo, Folder } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import type { FixMatchItem } from './types';

defineProps<{
    item: FixMatchItem | null;
    isSeriesType: boolean;
    copiedPath: boolean;
}>();

const emit = defineEmits<{
    (e: 'copy', path: string | null | undefined): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div
        class="border-border/80 bg-card/70 flex shrink-0 flex-col justify-between gap-2.5 rounded-2xl border p-3 text-xs shadow-inner sm:flex-row sm:items-center"
    >
        <div
            class="flex min-w-0 flex-1 items-start gap-2 overflow-hidden sm:items-center"
        >
            <FileVideo
                v-if="!isSeriesType"
                class="text-primary mt-0.5 size-4 shrink-0 sm:mt-0"
            />
            <Folder
                v-else
                class="text-primary mt-0.5 size-4 shrink-0 sm:mt-0"
            />
            <div class="min-w-0 flex-1">
                <span
                    class="text-muted-foreground mb-0.5 block text-[10px] font-bold tracking-wider uppercase"
                >
                    {{ t('media_detail.fix_match.disk_location') }}
                </span>
                <span
                    class="text-foreground/90 block font-mono text-[11px] leading-tight break-all select-all"
                >
                    {{ item?.file_path || item?.folder_path || 'Unknown Path' }}
                </span>
            </div>
        </div>
        <button
            @click="emit('copy', item?.file_path || item?.folder_path)"
            type="button"
            class="border-border/80 bg-card text-foreground hover:border-primary/40 flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-semibold transition active:scale-95"
            :title="t('media_detail.fix_match.copy_path_hint')"
        >
            <Check v-if="copiedPath" class="text-success-400 size-3.5" />
            <Copy v-else class="text-primary size-3.5" />
            <span>{{
                copiedPath
                    ? t('media_detail.fix_match.copied')
                    : t('media_detail.fix_match.copy_path')
            }}</span>
        </button>
    </div>
</template>
