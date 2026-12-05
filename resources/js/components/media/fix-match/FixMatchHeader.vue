<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import { DialogTitle } from '@/components/ui/dialog';
import { useI18n } from '@/i18n/useI18n';
import type { FixMatchItem } from './types';

defineProps<{
    item: FixMatchItem | null;
    isSeriesType: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="flex min-w-0 items-center justify-between">
        <div class="flex min-w-0 items-center gap-3">
            <div
                class="border-primary/25 bg-primary/12 text-primary shrink-0 rounded-2xl border p-2.5"
            >
                <Sparkles class="size-5 animate-pulse" />
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <DialogTitle
                        as="h3"
                        class="text-foreground truncate text-lg font-bold tracking-tight"
                    >
                        {{ t('media_detail.fix_match.title') }}
                    </DialogTitle>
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
    </div>
</template>
