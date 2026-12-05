<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { Link } from '@inertiajs/vue3';
import { Clock, ChevronRight, ChevronLeft } from '@lucide/vue';
import WatchHistoryCard, {
    type WatchHistoryItem,
} from '@/components/media/WatchHistoryCard.vue';
import { api } from '@/lib/http';
import {
    deleteMethod as destroyWatchHistory,
    index as watchHistoryIndex,
} from '@/routes/api/watch-history';

const props = withDefaults(
    defineProps<{
        type?: 'all' | 'movie' | 'series' | 'episode' | 'collection';
        title?: string;
    }>(),
    {
        type: 'all',
    },
);

const { t, isRTL } = useI18n();
const toast = useToast();
const items = ref<WatchHistoryItem[]>([]);
const removingIds = ref<Set<number>>(new Set());

const emit = defineEmits(['play', 'item-removed']);

// Defense-in-depth frontend deduplication
const uniqueItems = computed(() => {
    const seen = new Set<string>();
    return items.value.filter((item) => {
        const key = `${item.watchable_type || item.type}_${item.watchable_id || item.id}`;
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
    });
});

const loadItems = async () => {
    try {
        const data = await api.get<
            WatchHistoryItem[] | { items?: WatchHistoryItem[] }
        >(
            watchHistoryIndex({
                query:
                    props.type && props.type !== 'all'
                        ? { type: props.type }
                        : undefined,
            }),
        );
        items.value = Array.isArray(data) ? data : data.items || [];
    } catch (e) {
        console.error('Failed to load watch history items', e);
    }
};

const removeItem = async (item: WatchHistoryItem, e: MouseEvent) => {
    e.stopPropagation();
    const itemId = item.history_id || item.watchable_id || item.id;
    if (removingIds.value.has(itemId)) return;

    const previousItems = [...items.value];
    const seriesId = item.series_id || item.series?.id || null;
    const watchableId = item.watchable_id || item.id;
    const isSeries =
        item.category === 'series' ||
        item.type === 'episode' ||
        item.watchable_type === 'episode';
    const watchableType =
        item.watchable_type || (isSeries ? 'episode' : 'movie');

    removingIds.value.add(itemId);

    // Optimistic UI removal
    items.value = items.value.filter((i) => {
        const idMatches = (i.history_id || i.watchable_id || i.id) === itemId;
        const seriesMatches =
            seriesId && (i.series_id || i.series?.id) === seriesId;
        return !idMatches && !seriesMatches;
    });
    emit('item-removed', item);

    try {
        await api.delete(destroyWatchHistory(itemId), undefined, {
            query: {
                type:
                    item.category ||
                    item.type ||
                    (isSeries ? 'series' : 'movie'),
                watchable_id: watchableId ? String(watchableId) : undefined,
                watchable_type: watchableType
                    ? String(watchableType)
                    : undefined,
                series_id: seriesId ? String(seriesId) : undefined,
                is_series: seriesId ? '1' : undefined,
            },
        });

        toast.success(t('watch_history.item_removed'));
    } catch (err) {
        console.error('Failed to delete watch history item', err);
        items.value = previousItems;

        toast.error(t('watch_history.remove_failed'));
    } finally {
        removingIds.value.delete(itemId);
    }
};

const playBandersnatch = (item: WatchHistoryItem, e: MouseEvent) => {
    e.stopPropagation();
    window.dispatchEvent(
        new CustomEvent('play-bandersnatch', { detail: item }),
    );
};

onMounted(() => {
    loadItems();
});
</script>

<template>
    <div v-if="uniqueItems.length > 0" class="mb-10">
        <div class="mb-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <Clock class="text-primary size-5" />
                <h3
                    class="text-foreground font-sans text-base font-black tracking-wider uppercase"
                >
                    {{ title || t('watch_history.continue_watching') }}
                </h3>
                <span
                    class="border-primary/25 bg-primary/15 text-primary rounded-full border px-2 py-0.5 font-mono text-xs font-bold tabular-nums"
                >
                    {{ uniqueItems.length }}
                </span>
            </div>

            <!-- View All Link to Dedicated Watch History Hub -->
            <Link
                href="/watch-history"
                prefetch
                class="text-primary hover:text-primary/80 group flex cursor-pointer items-center gap-1.5 text-xs font-bold transition-colors"
            >
                <span>{{ t('watch_history.view_all') }}</span>
                <component
                    :is="isRTL ? ChevronLeft : ChevronRight"
                    class="size-3.5 transition-transform group-hover:translate-x-0.5 rtl:group-hover:-translate-x-0.5"
                />
            </Link>
        </div>

        <div
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4"
        >
            <WatchHistoryCard
                v-for="item in uniqueItems"
                :key="`${item.watchable_type || item.type}_${item.watchable_id || item.id}`"
                :item="item"
                @play="(it, pl) => emit('play', it, pl)"
                @remove="(it, e) => removeItem(it, e)"
                @play-interactive="(it, e) => playBandersnatch(it, e)"
            />
        </div>
    </div>
</template>
