<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { AlertTriangle, CheckCircle2, Tag, Trash2 } from '@lucide/vue';

defineProps<{
    action?: string | null;
    targetFilename?: string | null;
}>();

const { t } = useI18n();
</script>

<template>
    <div
        v-if="action === 'deleted' || action === 'deleted_invalid'"
        class="text-destructive flex items-center gap-1 text-xs font-bold"
    >
        <Trash2 class="h-3.5 w-3.5" />
        <span>{{ t('subtitles.deleted') }}</span>
    </div>
    <div
        v-else-if="action === 'flagged_for_deletion'"
        class="text-destructive flex items-center gap-1 text-xs font-bold"
    >
        <AlertTriangle class="h-3.5 w-3.5" />
        <span>{{ t('subtitles.flagged_for_deletion') }}</span>
    </div>
    <div
        v-else-if="action === 'renamed'"
        class="text-primary text-xs font-bold"
    >
        <div class="flex items-center gap-1">
            <Tag class="text-primary h-3.5 w-3.5 shrink-0" />
            <span class="truncate">{{ targetFilename }}</span>
        </div>
        <span class="text-success-400 text-2xs">{{
            t('subtitles.renamed')
        }}</span>
    </div>
    <div
        v-else-if="action === 'would_rename'"
        class="text-accent-400 text-xs font-bold"
    >
        <div class="flex items-center gap-1">
            <Tag class="text-accent-400 h-3.5 w-3.5 shrink-0" />
            <span class="truncate">{{ targetFilename }}</span>
        </div>
        <span class="text-muted-foreground text-2xs">{{
            t('subtitles.target_standard_name')
        }}</span>
    </div>
    <div
        v-else-if="
            action === 'deduplicated' || action === 'deduplicated_replaced'
        "
        class="text-warning-400 text-xs font-bold"
    >
        <div class="flex items-center gap-1">
            <Tag class="text-warning-400 h-3.5 w-3.5 shrink-0" />
            <span class="truncate">{{ targetFilename }}</span>
        </div>
        <span class="text-muted-foreground text-2xs">{{
            action === 'deduplicated_replaced'
                ? t('subtitles.deduplicated_replaced')
                : t('subtitles.deduplicated')
        }}</span>
    </div>
    <div
        v-else-if="action === 'would_deduplicate'"
        class="text-warning-300 text-xs font-bold"
    >
        <div class="flex items-center gap-1">
            <Tag class="text-warning-300 h-3.5 w-3.5 shrink-0" />
            <span class="truncate">{{ targetFilename }}</span>
        </div>
        <span class="text-muted-foreground text-2xs">{{
            t('subtitles.would_deduplicate')
        }}</span>
    </div>
    <div
        v-else-if="action === 'unmatched_media'"
        class="text-warning-400 flex items-center gap-1 text-xs font-bold"
    >
        <AlertTriangle class="h-3.5 w-3.5 shrink-0" />
        <span>{{ t('subtitles.unmatched_media') }}</span>
    </div>
    <div
        v-else-if="
            action === 'already_standard' ||
            action === 'normalized_utf8' ||
            action === 'would_normalize_utf8'
        "
        class="text-success-400 flex items-center gap-1 text-xs font-bold"
    >
        <CheckCircle2 class="h-3.5 w-3.5" />
        <span>{{
            action === 'normalized_utf8'
                ? t('subtitles.normalized_utf8')
                : action === 'would_normalize_utf8'
                  ? t('subtitles.would_normalize_utf8')
                  : t('subtitles.already_standard')
        }}</span>
    </div>
</template>
