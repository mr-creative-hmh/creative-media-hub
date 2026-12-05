<script setup lang="ts">
import IntroDetectionCard from '@/components/analytics/IntroDetectionCard.vue';
import type { IntroDetection } from '@/components/analytics/IntroDetectionCard.vue';
import { Archive, Cpu, FileX, HardDrive, ServerCrash } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';

type HealthStatus = 'ok' | 'warning' | 'critical';

export interface SystemHealth {
    disks: {
        drive: string;
        free: string;
        total: string;
        used_percent: number;
        status: HealthStatus;
    }[];
    missing_files: { count: number; examples: string[]; status: HealthStatus };
    failed_jobs: { count: number; status: HealthStatus };
    backup: {
        latest_at: string | null;
        age_days: number | null;
        status: HealthStatus;
    };
    intro_detection: IntroDetection;
    worker: { running: boolean; active_jobs: string[]; status: HealthStatus };
}

const props = defineProps<{ health: SystemHealth }>();

const { t } = useI18n();

const statusClass: Record<HealthStatus, string> = {
    ok: 'border-border/80',
    warning: 'border-warning-500/60',
    critical: 'border-destructive/70',
};

const worstDisk = computed(
    () =>
        [...props.health.disks].sort(
            (a, b) => b.used_percent - a.used_percent,
        )[0],
);

const cards = computed(() => [
    {
        key: 'disk',
        icon: HardDrive,
        label: t('analytics.health_disk'),
        status: worstDisk.value?.status ?? 'ok',
        value: props.health.disks
            .map((disk) => `${disk.drive} ${disk.free}`)
            .join(' · '),
    },
    {
        key: 'missing',
        icon: FileX,
        label: t('analytics.health_missing_files'),
        status: props.health.missing_files.status,
        value: String(props.health.missing_files.count),
        title: props.health.missing_files.examples.join('\n'),
    },
    {
        key: 'failed',
        icon: ServerCrash,
        label: t('analytics.health_failed_jobs'),
        status: props.health.failed_jobs.status,
        value: String(props.health.failed_jobs.count),
    },
    {
        key: 'backup',
        icon: Archive,
        label: t('analytics.health_backup'),
        status: props.health.backup.status,
        value:
            props.health.backup.age_days === null
                ? t('analytics.health_no_backup')
                : t('analytics.health_days_ago', {
                      days: props.health.backup.age_days,
                  }),
    },
    {
        key: 'worker',
        icon: Cpu,
        label: t('analytics.health_worker'),
        status: props.health.worker.status,
        value: props.health.worker.running
            ? t('analytics.health_worker_running')
            : t('analytics.health_worker_idle'),
    },
]);
</script>

<template>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        <div
            v-for="card in cards"
            :key="card.key"
            :title="card.title"
            class="cf-glass rounded-2xl border p-4"
            :class="statusClass[card.status]"
        >
            <div
                class="text-muted-foreground mb-2 flex items-center gap-2 text-xs font-bold"
            >
                <component :is="card.icon" class="size-4" />
                {{ card.label }}
            </div>
            <div
                class="text-foreground flex items-center gap-2 text-sm font-black"
            >
                <span
                    class="size-2 shrink-0 rounded-full"
                    :class="
                        card.status === 'ok'
                            ? 'bg-muted-foreground/50'
                            : card.status === 'warning'
                              ? 'bg-warning-500'
                              : 'bg-destructive'
                    "
                    :aria-label="card.status"
                />
                <span class="line-clamp-2 break-words tabular-nums">{{
                    card.value
                }}</span>
            </div>
        </div>
        <IntroDetectionCard :detection="health.intro_detection" />
    </div>
</template>
