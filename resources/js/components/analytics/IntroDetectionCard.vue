<script setup lang="ts">
import ActionButton from '@/components/common/ActionButton.vue';
import { SkipForward, Square } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    detectAll,
    status,
    stopAll,
} from '@/actions/App/Http/Controllers/MediaSegmentController';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';

type HealthStatus = 'ok' | 'warning' | 'critical';

export interface IntroDetectionRun {
    state: 'idle' | 'running' | 'stopping' | 'stalled';
    series: string | null;
    series_ar: string | null;
    season_number: number | null;
    episode: number;
    episodes: number;
    seasons_done: number;
    seasons_to_check: number;
}

export interface IntroDetection {
    checked_seasons: number;
    total_seasons: number;
    running: boolean;
    status: HealthStatus;
    run: IntroDetectionRun;
}

const props = defineProps<{ detection: IntroDetection }>();

const { t, isRTL } = useI18n();

/** While a run is going it reports after every episode; check that often. */
const POLL_MS = 4000;

const detection = ref<IntroDetection>(props.detection);
const isStarting = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

const state = computed(() =>
    isStarting.value ? 'running' : detection.value.run.state,
);
const isActive = computed(
    () => state.value === 'running' || state.value === 'stopping',
);

const statusClass: Record<HealthStatus, string> = {
    ok: 'border-border/80',
    warning: 'border-warning-500/60',
    critical: 'border-destructive/70',
};

/** "Al Zind · S1 · 21/30": the season the run is on and its episode. */
const currentStep = computed(() => {
    const run = detection.value.run;
    if (!isActive.value || run.season_number === null) {
        return null;
    }

    const series = (isRTL.value ? run.series_ar : run.series) ?? run.series;

    return t('analytics.health_detect_current', {
        series: series ?? '',
        season: run.season_number,
        episode: run.episode,
        episodes: run.episodes,
    });
});

const refresh = async (): Promise<void> => {
    try {
        detection.value = await api.get<IntroDetection>(status());
        if (detection.value.run.state !== 'idle') {
            isStarting.value = false;
        }
    } catch {
        // Keep the last known state; the next poll tries again.
    }
};

const stopPolling = (): void => {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
};

watch(
    isActive,
    (active) => {
        if (active && pollTimer === null) {
            pollTimer = setInterval(refresh, POLL_MS);
        } else if (!active) {
            stopPolling();
        }
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);

/** Start (or resume) the library-wide run; it skips seasons already checked. */
const start = async (): Promise<void> => {
    isStarting.value = true;
    try {
        await api.post(detectAll());
    } catch {
        isStarting.value = false;
    }
};

const stop = async (): Promise<void> => {
    try {
        await api.post(stopAll());
        await refresh();
    } catch {
        // The run keeps going; the button stays for another try.
    }
};
</script>

<template>
    <div
        class="cf-glass col-span-2 rounded-2xl border p-4 md:col-span-1"
        :class="statusClass[detection.status]"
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
                        checked: detection.checked_seasons,
                        total: detection.total_seasons,
                    })
                }}
            </span>
            <ActionButton
                v-if="state === 'running'"
                :icon="Square"
                :label="t('analytics.health_detect_stop')"
                @click="stop"
            />
            <span
                v-else-if="state === 'stopping'"
                class="text-muted-foreground text-xs font-bold"
                >{{ t('analytics.health_detect_stopping') }}</span
            >
            <ActionButton
                v-else-if="
                    state === 'stalled' ||
                    detection.checked_seasons < detection.total_seasons
                "
                :label="t('analytics.health_run_now')"
                @click="start"
            />
        </div>
        <p
            v-if="currentStep"
            class="text-accent-300 mt-2 truncate text-xs font-bold"
            dir="auto"
            :title="currentStep"
        >
            {{ currentStep }}
        </p>
        <p
            v-else-if="state === 'stalled'"
            class="text-warning-500 mt-2 text-xs font-bold"
        >
            {{ t('analytics.health_detect_stalled') }}
        </p>
    </div>
</template>
