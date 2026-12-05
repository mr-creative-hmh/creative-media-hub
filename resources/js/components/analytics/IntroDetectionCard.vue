<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, SkipForward } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { index as segmentsRoute } from '@/routes/segments';
import {
    useSegmentDetectionJob,
    type HealthStatus,
    type IntroDetection,
} from '@/composables/useSegmentDetectionJob';

export type { IntroDetection } from '@/composables/useSegmentDetectionJob';

const props = defineProps<{ detection: IntroDetection }>();

const { t } = useI18n();
const { detection: live, seedSegmentJob } = useSegmentDetectionJob();

// The health report already has the run's state; the shared job keeps it fresh from here.
onMounted(() => seedSegmentJob(props.detection));

const current = computed(() => live.value ?? props.detection);
const runState = computed(() => current.value.run.state);
const remaining = computed(
    () => current.value.total_seasons - current.value.checked_seasons,
);
const percent = computed(() =>
    current.value.total_seasons > 0
        ? Math.floor(
              (current.value.checked_seasons / current.value.total_seasons) *
                  100,
          )
        : 0,
);

const statusClass: Record<HealthStatus, string> = {
    ok: 'border-border/80',
    warning: 'border-warning-500/60',
    critical: 'border-destructive/70',
};

/** One short line under the count: what the run is doing. */
const stateLine = computed(() => {
    if (runState.value === 'running')
        return t('analytics.health_detect_running', {
            percent: percent.value,
        });
    if (runState.value === 'stopping') return t('jobs.segments_pausing');
    if (runState.value === 'stalled')
        return t('analytics.health_detect_stalled');
    if (remaining.value <= 0) return t('jobs.segments_done');
    if (current.value.run.last_run?.outcome === 'paused')
        return t('jobs.paused');
    return t('analytics.health_detect_not_started');
});

const dotClass = computed(() =>
    runState.value === 'running'
        ? 'bg-primary animate-pulse'
        : current.value.status === 'ok'
          ? 'bg-muted-foreground/50'
          : 'bg-warning-500',
);
</script>

<template>
    <Link
        :href="segmentsRoute.url()"
        class="cf-glass group focus-ring hover:border-primary/50 block rounded-2xl border p-4 transition-colors"
        :class="statusClass[current.status]"
    >
        <div
            class="text-muted-foreground mb-2 flex items-center gap-2 text-xs font-bold"
        >
            <SkipForward class="size-4" />
            <span class="min-w-0 flex-1 truncate">{{
                t('analytics.health_intro_detection')
            }}</span>
            <ChevronRight
                class="size-4 shrink-0 transition-transform group-hover:translate-x-0.5 rtl:rotate-180 rtl:group-hover:-translate-x-0.5"
            />
        </div>
        <div class="text-foreground flex items-center gap-2 text-sm font-black">
            <span
                class="size-2 shrink-0 rounded-full"
                :class="dotClass"
                aria-hidden="true"
            />
            <span class="truncate tabular-nums">
                {{ current.checked_seasons }} / {{ current.total_seasons }}
            </span>
        </div>
        <p class="text-muted-foreground mt-1 truncate text-xs">
            {{ stateLine }}
        </p>
    </Link>
</template>
