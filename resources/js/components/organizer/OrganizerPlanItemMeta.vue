<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import type { PlanItem } from '@/components/organizer/OrganizerItemCorrectionModal.vue';

const props = defineProps<{
    item: PlanItem;
}>();

const { t } = useI18n();

const episodeCode = computed(() => {
    const { season, episode } = props.item;
    if (season == null || episode == null) {
        return null;
    }

    return `S${String(season).padStart(2, '0')}E${String(episode).padStart(2, '0')}`;
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-1.5">
        <span
            v-if="item.type === 'movie'"
            class="border-primary/30 bg-primary/15 text-primary text-2xs rounded border px-1.5 py-0.5 font-bold"
        >
            {{ t('organizer.type_movie') }}
        </span>
        <span
            v-else
            class="border-accent-500/30 bg-accent-500/15 text-accent-300 text-2xs rounded border px-1.5 py-0.5 font-bold"
        >
            {{ t('organizer.type_tv') }}
        </span>
        <span class="text-foreground text-xs font-bold">{{
            item.clean_title
        }}</span>
        <span v-if="item.year" class="text-muted-foreground tabular-nums"
            >({{ item.year }})</span
        >
        <span
            v-if="episodeCode"
            class="text-primary font-mono font-bold tabular-nums"
        >
            {{ episodeCode }}
        </span>
    </div>
</template>
