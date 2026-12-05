<script setup lang="ts">
import { Sparkles, X } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import type { FixMatchItem } from './types';

defineProps<{
    item: FixMatchItem | null;
    isSeriesType: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div
        class="border-border/70 flex shrink-0 items-center justify-between border-b pb-3"
    >
        <div class="flex min-w-0 items-center gap-3">
            <div
                class="border-primary/25 bg-primary/12 text-primary shrink-0 rounded-2xl border p-2.5"
            >
                <Sparkles class="size-5 animate-pulse" />
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h3
                        class="text-foreground truncate text-lg font-bold tracking-tight"
                    >
                        {{ t('media_detail.fix_match.title') }}
                    </h3>
                    <span
                        class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-full border px-2 py-0.5 text-xs font-semibold"
                    >
                        {{
                            isSeriesType
                                ? t('media_detail.fix_match.series')
                                : t('media_detail.fix_match.movie')
                        }}
                    </span>
                </div>
                <p class="text-muted-foreground mt-0.5 truncate text-xs">
                    {{
                        item?.title ||
                        item?.file_path ||
                        item?.folder_path ||
                        ''
                    }}
                </p>
            </div>
        </div>
        <button
            :aria-label="t('common.close')"
            type="button"
            @click="emit('close')"
            class="text-muted-foreground hover:bg-muted hover:text-foreground shrink-0 rounded-xl p-2 transition-colors"
        >
            <X class="size-5" />
        </button>
    </div>
</template>
