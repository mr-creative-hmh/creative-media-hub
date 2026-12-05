<script setup lang="ts">
import { Check, Clock, Loader2 } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { cn } from '@/lib/utils';
import {
    seriesName,
    type SegmentSeason,
    type SegmentSeries,
} from '@/lib/segmentSeasons';

const props = defineProps<{
    series: SegmentSeries;
    /** All of the series' seasons, so the "done" count ignores the filter. */
    allSeasons: SegmentSeason[];
    /** "Episode 21/30" of the season being checked now. */
    runningStep?: string | null;
}>();

const { t, isRTL } = useI18n();

const name = computed(() => seriesName(props.series, isRTL.value));
const doneCount = computed(
    () => props.allSeasons.filter((season) => season.state === 'done').length,
);
const donePercent = computed(() =>
    props.allSeasons.length > 0
        ? (doneCount.value / props.allSeasons.length) * 100
        : 0,
);

const tileClass: Record<SegmentSeason['state'], string> = {
    done: 'border-border/80 bg-card/60',
    running: 'border-primary/60 bg-primary/10 ring-1 ring-primary/30',
    waiting: 'border-border/60 border-dashed bg-transparent',
};
</script>

<template>
    <article class="cf-glass border-border/80 rounded-2xl border p-4 sm:p-5">
        <header class="mb-3 flex items-center justify-between gap-3">
            <h3
                class="text-foreground min-w-0 truncate text-sm font-bold"
                dir="auto"
                :title="name"
            >
                {{ name }}
            </h3>
            <span
                class="text-muted-foreground shrink-0 text-xs font-semibold tabular-nums"
            >
                {{
                    t('segments.seasons_done_of', {
                        done: doneCount,
                        total: allSeasons.length,
                    })
                }}
            </span>
        </header>

        <div
            class="bg-muted/50 mb-4 h-1 w-full overflow-hidden rounded-full"
            aria-hidden="true"
        >
            <div
                class="bg-primary h-full transition-all duration-300"
                :style="{ width: `${donePercent}%` }"
            />
        </div>

        <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
            <li
                v-for="season in series.seasons"
                :key="season.id"
                :class="cn('rounded-xl border p-2.5', tileClass[season.state])"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-foreground text-xs font-black">
                        {{
                            t('segments.season_short', {
                                number: season.season_number,
                            })
                        }}
                    </span>
                    <Check
                        v-if="season.state === 'done'"
                        class="text-success-400 size-3.5"
                        :aria-label="t('segments.state_done')"
                    />
                    <Loader2
                        v-else-if="season.state === 'running'"
                        class="text-primary size-3.5 animate-spin"
                        :aria-label="t('segments.state_running')"
                    />
                    <Clock
                        v-else
                        class="text-muted-foreground size-3.5"
                        :aria-label="t('segments.state_waiting')"
                    />
                </div>
                <p
                    v-if="season.state === 'running' && runningStep"
                    class="text-primary text-2xs mt-1 font-bold tabular-nums"
                >
                    {{ runningStep }}
                </p>
                <p
                    v-else-if="season.state === 'done'"
                    class="text-muted-foreground text-2xs mt-1 leading-relaxed tabular-nums"
                >
                    <span class="block">{{
                        t('segments.found_intros', {
                            intros: season.intros,
                            episodes: season.episodes,
                        })
                    }}</span>
                    <span class="block">{{
                        t('segments.found_credits', {
                            credits: season.credits,
                            episodes: season.episodes,
                        })
                    }}</span>
                </p>
                <p
                    v-else
                    class="text-muted-foreground text-2xs mt-1 tabular-nums"
                >
                    {{
                        t('segments.episodes_count', { count: season.episodes })
                    }}
                </p>
            </li>
        </ul>
    </article>
</template>
