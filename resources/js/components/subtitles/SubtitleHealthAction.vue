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
        v-else-if="action === 'already_standard'"
        class="text-success-400 flex items-center gap-1 text-xs font-bold"
    >
        <CheckCircle2 class="h-3.5 w-3.5" />
        <span>{{ t('subtitles.already_standard') }}</span>
    </div>
</template>
