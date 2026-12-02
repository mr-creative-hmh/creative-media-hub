<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { DownloadItem } from '@/composables/useDownloader';
import { Check } from '@lucide/vue';
import { translateOrRaw as translateLabel } from './downloaderLabels';

defineProps<{
    item: DownloadItem;
}>();

const { t } = useI18n();

const STAGES = [
    'downloading',
    'verifying',
    'organizing',
    'scanning',
    'ready',
] as const;

function translateOrRaw(group: 'stages' | 'statuses', value: string): string {
    return translateLabel(t, group, value);
}

function getStageIndex(stage?: string | null): number {
    if (!stage) return 0;
    const idx = STAGES.indexOf(stage as (typeof STAGES)[number]);
    return idx >= 0 ? idx : 0;
}

function getStageState(
    item: DownloadItem,
    stage: (typeof STAGES)[number],
): 'completed' | 'active' | 'pending' | 'failed' {
    if (item.status === 'failed') {
        return item.workflow_stage === stage
            ? 'failed'
            : getStageIndex(item.workflow_stage) > getStageIndex(stage)
              ? 'completed'
              : 'pending';
    }

    if (
        item.workflow_stage === 'ready' ||
        (item.status === 'completed' && !item.workflow_stage)
    ) {
        return 'completed';
    }

    const currentIdx = getStageIndex(item.workflow_stage || 'downloading');
    const stageIdx = getStageIndex(stage);

    if (stageIdx < currentIdx) return 'completed';
    if (stageIdx === currentIdx)
        return item.status === 'downloading' || item.status === 'completed'
            ? 'active'
            : 'pending';
    return 'pending';
}
</script>

<template>
    <div class="border-t border-white/5 pt-2">
        <div
            class="flex items-center justify-between gap-1 overflow-x-auto py-1 sm:gap-2"
        >
            <div
                v-for="(stageKey, idx) in STAGES"
                :key="stageKey"
                class="flex min-w-[90px] flex-1 items-center gap-1.5 sm:min-w-[110px]"
            >
                <div class="flex flex-1 items-center gap-1.5">
                    <!-- Stage Badge -->
                    <div
                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-[11px] font-bold transition"
                        :class="{
                            'bg-success-500 ring-success-500/30 text-surface ring-2':
                                getStageState(item, stageKey) === 'completed',
                            'bg-accent-500 ring-accent-500/40 animate-pulse text-surface ring-2':
                                getStageState(item, stageKey) === 'active',
                            'border border-ink-faint bg-surface-overlay text-ink-muted':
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
                            class="block truncate text-[11px] font-bold capitalize"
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
                    class="h-0.5 w-3 shrink-0 rounded-full transition sm:w-6"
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
