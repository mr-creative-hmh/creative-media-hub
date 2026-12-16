<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { CheckCircle2, AlertTriangle, XCircle } from '@lucide/vue';

const props = defineProps<{
    status: string;
}>();

const { t } = useI18n();

const badge = computed(() => {
    switch (props.status) {
        case 'ready':
            return {
                icon: CheckCircle2,
                label: t('common.ready'),
                class: 'border-success-500/30 bg-success-500/20 text-success-300',
            };
        case 'collision_exists':
        case 'conflict':
            return {
                icon: AlertTriangle,
                label: t('organizer.status_conflict'),
                class: 'border-warning-500/30 bg-warning-500/20 text-warning-300',
            };
        case 'warning':
            return {
                icon: AlertTriangle,
                label: t('organizer.status_warning'),
                class: 'border-orange-500/30 bg-orange-500/20 text-orange-300',
            };
        case 'identical':
        case 'skipped':
        default:
            return {
                icon: XCircle,
                label: t('organizer.status_skipped'),
                class: 'border-border bg-muted/50 text-muted-foreground',
            };
    }
});
</script>

<template>
    <span
        class="text-2xs inline-flex items-center gap-1 rounded-lg border px-2 py-1 font-bold"
        :class="badge.class"
    >
        <component :is="badge.icon" class="h-3 w-3" />
        {{ badge.label }}
    </span>
</template>
