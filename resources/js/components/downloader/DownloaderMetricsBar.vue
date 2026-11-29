<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { ArrowDown, ArrowUp, Radio, CheckCircle2 } from '@lucide/vue';

defineProps<{
    speedDownFormatted: string;
    speedUpFormatted: string;
    activeCount: number;
    completedCount: number;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div
            class="cf-glass border-primary/30 bg-primary/5 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
        >
            <div>
                <span
                    class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                    >{{ t('downloader.download_speed') }}</span
                >
                <span
                    class="text-primary mt-1 block font-mono text-xl font-black"
                    >{{ speedDownFormatted }}</span
                >
            </div>
            <div
                class="bg-primary/15 text-primary flex size-9 items-center justify-center rounded-xl"
            >
                <ArrowDown class="size-4" />
            </div>
        </div>

        <div
            class="cf-glass border-border/80 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
        >
            <div>
                <span
                    class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                    >{{ t('downloader.seeding_speed') }}</span
                >
                <span
                    class="text-foreground mt-1 block font-mono text-xl font-black"
                    >{{ speedUpFormatted }}</span
                >
            </div>
            <div
                class="bg-primary/15 text-primary flex size-9 items-center justify-center rounded-xl"
            >
                <ArrowUp class="size-4" />
            </div>
        </div>

        <div
            class="cf-glass border-success-500/30 bg-success-500/5 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
        >
            <div>
                <span
                    class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                    >{{ t('downloader.active_jobs') }}</span
                >
                <span
                    class="text-success-400 mt-1 block font-mono text-xl font-black"
                    >{{ activeCount }}</span
                >
            </div>
            <div
                class="bg-success-500/20 text-success-400 flex size-9 items-center justify-center rounded-xl"
            >
                <Radio class="size-4" />
            </div>
        </div>

        <div
            class="cf-glass border-border/80 flex items-center justify-between rounded-2xl border p-4 tabular-nums"
        >
            <div>
                <span
                    class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                    >{{ t('downloader.completed') }}</span
                >
                <span
                    class="text-foreground mt-1 block font-mono text-xl font-black"
                    >{{ completedCount }}</span
                >
            </div>
            <div
                class="bg-muted text-foreground flex size-9 items-center justify-center rounded-xl"
            >
                <CheckCircle2 class="size-4" />
            </div>
        </div>
    </div>
</template>
