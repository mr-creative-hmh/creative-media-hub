<script setup lang="ts">
import {
    Archive,
    Cpu,
    FileX,
    HardDrive,
    ServerCrash,
    SkipForward,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { detectAll } from '@/actions/App/Http/Controllers/MediaSegmentController';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';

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
    intro_detection: {
        checked_seasons: number;
        total_seasons: number;
        running: boolean;
        status: HealthStatus;
    };
    worker: { running: boolean; active_jobs: string[]; status: HealthStatus };
}

const props = defineProps<{ health: SystemHealth }>();

const { t } = useI18n();

const introDetection = computed(() => props.health.intro_detection);
const introStarted = ref(false);
const introRunning = computed(
    () => introDetection.value.running || introStarted.value,
);

/** Start the library-wide intro / credits run (it skips seasons already checked). */
const startIntroDetection = async (): Promise<void> => {
    introStarted.value = true;
    try {
        await api.post(detectAll());
    } catch {
        introStarted.value = false;
    }
};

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
            class="cf-glass col-span-2 rounded-2xl border p-4 md:col-span-1"
            :class="statusClass[introDetection.status]"
        >
            <div
                class="text-muted-foreground mb-2 flex items-center gap-2 text-xs font-bold"
            >
                <SkipForward class="size-4" />
                {{ t('analytics.health_intro_detection') }}
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-foreground text-sm font-black tabular-nums">
                    {{
                        t('analytics.health_seasons_checked', {
                            checked: introDetection.checked_seasons,
                            total: introDetection.total_seasons,
                        })
                    }}
                </span>
                <span
                    v-if="introRunning"
                    class="text-accent-300 text-xs font-bold"
                    >{{ t('analytics.health_worker_running') }}</span
                >
                <button
                    v-else-if="
                        introDetection.checked_seasons <
                        introDetection.total_seasons
                    "
                    type="button"
                    class="bg-primary text-primary-foreground hover:bg-primary/90 focus-visible:ring-primary inline-flex min-h-11 items-center rounded-xl px-3 text-xs font-bold transition focus-visible:ring-2 focus-visible:outline-none"
                    @click="startIntroDetection"
                >
                    {{ t('analytics.health_run_now') }}
                </button>
            </div>
        </div>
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
                <span class="truncate tabular-nums">{{ card.value }}</span>
            </div>
        </div>
    </div>
</template>
