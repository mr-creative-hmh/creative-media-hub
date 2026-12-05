<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { DownloadItem } from '@/composables/useDownloader';
import { Check } from '@lucide/vue';
import { translateOrRaw as translateLabel } from './downloaderLabels';
import {
    DOWNLOAD_STAGES as STAGES,
    getStageState,
    getStageSummary,
} from './downloadStages';

const props = defineProps<{
    item: DownloadItem;
}>();

const { t } = useI18n();

function translateOrRaw(group: 'stages' | 'statuses', value: string): string {
    return translateLabel(t, group, value);
}

const summary = computed(() => getStageSummary(props.item));
</script>

<template>
    <div class="border-t border-white/5 pt-2">
        <!-- Compact summary (phones) -->
        <div class="space-y-1.5 py-1 sm:hidden">
            <p class="text-xs font-bold">
                <span class="text-ink-muted tabular-nums">{{
                    t('downloader.stage_of_total', {
                        current: summary.current,
                        total: summary.total,
                    })
                }}</span>
                <span class="text-ink-muted"> · </span>
                <span
                    :class="{
                        'text-success-300': summary.state === 'completed',
                        'text-accent-300 font-black':
                            summary.state === 'active',
                        'text-ink-muted': summary.state === 'pending',
                        'text-danger-400': summary.state === 'failed',
                    }"
                    >{{ translateOrRaw('stages', summary.stage) }}</span
                >
            </p>
            <div
                class="bg-surface-overlay h-1 overflow-hidden rounded-full"
                role="progressbar"
                :aria-valuenow="summary.current"
                aria-valuemin="0"
                :aria-valuemax="summary.total"
                :aria-label="translateOrRaw('stages', summary.stage)"
            >
                <div
                    class="h-full rounded-full transition-[width] motion-reduce:transition-none"
                    :class="{
                        'bg-success-500': summary.state === 'completed',
                        'bg-accent-500': summary.state === 'active',
                        'bg-ink-faint': summary.state === 'pending',
                        'bg-danger-500': summary.state === 'failed',
                    }"
                    :style="{ width: `${summary.percent}%` }"
                ></div>
            </div>
        </div>

        <!-- Full stepper (sm and up) -->
        <div
            class="hidden items-center justify-between gap-2 overflow-x-auto py-1 sm:flex"
        >
            <div
                v-for="(stageKey, idx) in STAGES"
                :key="stageKey"
                class="flex min-w-[110px] flex-1 items-center gap-1.5"
            >
                <div class="flex flex-1 items-center gap-1.5">
                    <!-- Stage Badge -->
                    <div
                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-xs font-bold transition"
                        :class="{
                            'bg-success-500 ring-success-500/30 text-surface ring-2':
                                getStageState(item, stageKey) === 'completed',
                            'bg-accent-500 ring-accent-500/40 text-surface animate-pulse ring-2 motion-reduce:animate-none':
                                getStageState(item, stageKey) === 'active',
                            'border-ink-faint bg-surface-overlay text-ink-muted border':
                                getStageState(item, stageKey) === 'pending',
                            'bg-danger-500 text-white':
                                getStageState(item, stageKey) === 'failed',
                        }"
                    >
                        <Check
                            v-if="getStageState(item, stageKey) === 'completed'"
                            class="h-3.5 w-3.5 stroke-[3]"
                        />
                        <span v-else>{{ idx + 1 }}</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <span
                            class="block truncate text-xs font-bold capitalize"
                            :class="{
                                'text-success-300':
                                    getStageState(item, stageKey) ===
                                    'completed',
                                'text-accent-300 font-black':
                                    getStageState(item, stageKey) === 'active',
                                'text-ink-muted':
                                    getStageState(item, stageKey) === 'pending',
                                'text-danger-400':
                                    getStageState(item, stageKey) === 'failed',
                            }"
                        >
                            {{ translateOrRaw('stages', stageKey) }}
                        </span>
                    </div>
                </div>

                <!-- Connector Line (except for last step) -->
                <div
                    v-if="idx < STAGES.length - 1"
                    class="h-0.5 w-6 shrink-0 rounded-full transition"
                    :class="
                        getStageState(item, STAGES[idx + 1]) === 'completed' ||
                        getStageState(item, STAGES[idx]) === 'completed'
                            ? 'bg-success-500/50'
                            : 'bg-surface-overlay'
                    "
                ></div>
            </div>
        </div>
    </div>
</template>
