<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    isValid: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <span
        class="text-2xs inline-flex items-center gap-1 rounded-full px-2.5 py-1 font-mono font-bold tracking-wider uppercase"
        :class="
            isValid
                ? 'border-success-500/30 bg-success-500/20 text-success-400 border'
                : 'border-destructive/30 bg-destructive/20 text-destructive border'
        "
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isValid ? 'bg-success-400' : 'bg-destructive'"
        ></span>
        <span>{{
            isValid
                ? t('subtitles.health_status_valid')
                : t('subtitles.health_status_invalid_stub')
        }}</span>
    </span>
</template>
