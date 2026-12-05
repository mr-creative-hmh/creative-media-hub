<script setup lang="ts">
import { computed } from 'vue';
import { X, Play, Clock, Tv, Film } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { formatEpisodeTitle } from '@/lib/mediaTitle';

const props = defineProps<{
    isOpen: boolean;
    playlist: any[];
    currentItemId: number | string;
    isEpisode: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'select', item: any): void;
}>();

const { isRTL, t } = useI18n();

const getTitle = (item: any) => {
    if (props.isEpisode) {
        return formatEpisodeTitle(item, {
            isRTL: isRTL.value,
            includeSeriesName: false,
        });
    }
    if (isRTL.value && item?.title_ar) {
        return item.title_ar;
    }
    return item?.title || 'Media';
};

const formatDuration = (sec?: number) => {
    if (!sec || sec <= 0) return '';
    const mins = Math.floor(sec / 60);
    return `${mins}m`;
};
</script>

<template>
    <div
        v-if="isOpen"
        class="animate-in fade-in absolute inset-0 z-40 flex justify-end bg-black/60 backdrop-blur-md duration-200"
        @click.self="emit('close')"
    >
        <div
            class="bg-surface-raised/95 flex h-full w-full max-w-sm flex-col space-y-4 border-l border-white/10 p-6 shadow-2xl sm:max-w-md"
        >
            <!-- Header -->
            <div
                class="flex items-center justify-between border-b border-white/10 pb-3"
            >
                <div class="flex items-center gap-2">
                    <Tv v-if="isEpisode" class="text-accent-400 h-5 w-5" />
                    <Film v-else class="text-accent-400 h-5 w-5" />
                    <h3 class="text-base font-bold text-white">
                        {{
                            isEpisode
                                ? t('player.episodes_list')
                                : t('player.collection_items')
                        }}
                    </h3>
                </div>
                <button
                    :aria-label="t('common.close')"
                    @click="emit('close')"
                    class="text-muted-foreground rounded-xl p-2 transition hover:bg-white/10 hover:text-white"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- List -->
            <div class="flex-1 space-y-2 overflow-y-auto pe-1">
                <button
                    v-for="item in playlist"
                    :key="item.id"
                    @click="emit('select', item)"
                    class="group flex w-full items-center gap-3 rounded-2xl border p-3 text-start transition"
                    :class="
                        String(item.id) === String(currentItemId)
                            ? 'border-accent-500/40 bg-accent-500/20 shadow-accent-500/10 text-white shadow-md'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <!-- Thumbnail or Placeholder -->
                    <div
                        class="bg-surface-overlay relative flex h-10 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-white/10"
                    >
                        <img
                            v-if="item.still_path || item.poster_path"
                            :src="item.still_path || item.poster_path"
                            :alt="item.title"
                            class="h-full w-full object-cover"
                            loading="lazy"
                        />
                        <div
                            v-else
                            class="text-ink-muted text-[11px] font-bold"
                        >
                            {{
                                item.episode_number
                                    ? `EP ${item.episode_number}`
                                    : 'MEDIA'
                            }}
                        </div>

                        <!-- Active playing overlay -->
                        <div
                            v-if="String(item.id) === String(currentItemId)"
                            class="bg-accent-500/40 absolute inset-0 flex items-center justify-center backdrop-blur-[1px]"
                        >
                            <Play
                                class="h-4 w-4 animate-pulse fill-current text-white"
                            />
                        </div>
                    </div>

                    <!-- Meta -->
                    <div class="min-w-0 flex-1">
                        <div
                            class="group-hover:text-accent-300 truncate text-xs font-bold text-white transition-colors"
                        >
                            {{ getTitle(item) }}
                        </div>
                        <div
                            class="text-muted-foreground mt-0.5 flex items-center gap-2 text-xs"
                        >
                            <span
                                v-if="item.duration_seconds"
                                class="flex items-center gap-1 font-mono"
                            >
                                <Clock class="text-ink-muted h-3 w-3" />
                                {{ formatDuration(item.duration_seconds) }}
                            </span>
                            <span
                                v-if="item.resolution"
                                class="py-0.2 text-ink-soft rounded bg-white/10 px-1.5 text-[11px]"
                            >
                                {{ item.resolution }}
                            </span>
                        </div>
                    </div>
                </button>
            </div>
        </div>
    </div>
</template>
