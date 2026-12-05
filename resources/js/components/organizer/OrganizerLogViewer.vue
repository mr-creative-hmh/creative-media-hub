<script setup lang="ts">
import { ref, watch, nextTick } from 'vue';
import { Terminal, ChevronDown, ChevronUp } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

export interface OrganizerLogItem {
    time: string;
    level: 'info' | 'success' | 'error';
    message: string;
}

const props = defineProps<{
    logs: OrganizerLogItem[];
}>();

const { t } = useI18n();

const isExpanded = ref(true);
const logContainerRef = ref<HTMLDivElement | null>(null);

watch(
    () => props.logs.length,
    () => {
        nextTick(() => {
            if (logContainerRef.value) {
                logContainerRef.value.scrollTop =
                    logContainerRef.value.scrollHeight;
            }
        });
    },
);
</script>

<template>
    <div
        class="bg-surface/80 overflow-hidden rounded-3xl border border-white/10 shadow-2xl backdrop-blur-xl"
    >
        <!-- Terminal Header -->
        <div
            @click="isExpanded = !isExpanded"
            class="flex cursor-pointer items-center justify-between border-b border-white/10 bg-white/5 px-5 py-3.5 select-none"
        >
            <div
                class="text-ink-soft flex items-center gap-2.5 font-mono text-xs font-bold"
            >
                <Terminal class="text-accent-400 h-4 w-4" />
                <span>{{
                    t('organizer.execution_logs_count', { count: logs.length })
                }}</span>
            </div>
            <button
                :aria-label="
                    isExpanded ? t('common.collapse') : t('common.expand')
                "
                :aria-expanded="isExpanded"
                class="text-muted-foreground transition-colors hover:text-white"
            >
                <ChevronUp v-if="isExpanded" class="h-4 w-4" />
                <ChevronDown v-else class="h-4 w-4" />
            </button>
        </div>

        <!-- Terminal Body -->
        <div
            v-show="isExpanded"
            ref="logContainerRef"
            class="max-h-64 scrollbar-thin space-y-1 overflow-y-auto p-4 font-mono text-xs select-text"
        >
            <div
                v-if="logs.length === 0"
                class="text-ink-muted py-4 text-center"
            >
                {{ t('organizer.waiting_for_operation_logs') }}
            </div>
            <div
                v-for="(log, idx) in logs"
                :key="idx"
                class="flex items-start gap-2 leading-relaxed"
            >
                <span class="text-ink-muted shrink-0 font-mono">{{
                    log.time
                }}</span>
                <span
                    class="shrink-0 rounded px-1 text-[11px] font-bold uppercase"
                    :class="{
                        'bg-accent-500/20 text-accent-300':
                            log.level === 'info',
                        'bg-success-500/20 text-success-300':
                            log.level === 'success',
                        'bg-danger-500/20 text-danger-300':
                            log.level === 'error',
                    }"
                >
                    {{ log.level }}
                </span>
                <span
                    class="break-all"
                    :class="{
                        'text-ink-soft': log.level === 'info',
                        'text-success-200': log.level === 'success',
                        'text-danger-200': log.level === 'error',
                    }"
                >
                    {{ log.message }}
                </span>
            </div>
        </div>
    </div>
</template>
