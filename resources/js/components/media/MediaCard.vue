<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { Play, Star, Heart } from '@lucide/vue';
import type { MediaItem, Series } from '@/types';

/** A movie or a series card (both share id/title/poster/rating). */
type MediaCardItem = Partial<MediaItem> &
    Partial<Series> & { id: number; title: string };

const props = defineProps<{
    item: MediaCardItem;
}>();

const emit = defineEmits(['play', 'details', 'toggleFavorite']);

const { t, isRTL } = useI18n();

const hasArSub = props.item.subtitles?.some((s) => s.language === 'ar');
const hasEnSub = props.item.subtitles?.some((s) => s.language === 'en');

const displayTitle = computed<string>(() =>
    isRTL.value && props.item.title_ar ? props.item.title_ar : props.item.title,
);

const favoriteLabel = computed<string>(() =>
    props.item.is_favorite
        ? t('media.remove_from_favorites')
        : t('media.add_to_favorites'),
);
</script>

<template>
    <div
        role="button"
        tabindex="0"
        :aria-label="displayTitle"
        @click="emit('details', item)"
        @keydown.enter.self.prevent="emit('details', item)"
        @keydown.space.self.prevent="emit('details', item)"
        class="bg-card border-border/80 hover:border-primary/50 group relative flex cursor-pointer flex-col overflow-hidden rounded-2xl border shadow-sm transition duration-200 hover:-translate-y-1 hover:shadow-xl"
    >
        <!-- Poster Container -->
        <div class="bg-muted/40 relative aspect-[2/3] w-full overflow-hidden">
            <img
                :src="item.poster_path || '/placeholder.jpg'"
                :alt="item.title"
                class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                loading="lazy"
            />

            <!-- Dark Overlay on Hover -->
            <div
                class="from-background via-background/30 absolute inset-0 bg-gradient-to-t to-transparent opacity-60 transition-opacity group-hover:opacity-80"
            ></div>

            <!-- Top Quality & Favorite Badges (z-30, strictly above hover overlay and blur) -->
            <div
                class="pointer-events-none absolute inset-x-2.5 top-2.5 z-30 flex items-center justify-between"
            >
                <span
                    v-if="item.resolution"
                    class="cinema-badge border-primary/35 text-primary pointer-events-auto border bg-black/75 font-mono text-[10px] tabular-nums"
                >
                    {{ item.resolution }}
                </span>
                <span v-else aria-hidden="true"></span>
                <!-- 44px hit area around a 28px visual circle -->
                <button
                    type="button"
                    @click.stop="emit('toggleFavorite', item)"
                    class="group/fav pointer-events-auto z-40 -m-2 flex size-11 cursor-pointer items-center justify-center rounded-full"
                    :title="favoriteLabel"
                    :aria-label="favoriteLabel"
                    :aria-pressed="!!item.is_favorite"
                >
                    <span
                        class="flex size-7 items-center justify-center rounded-full border border-white/10 bg-black/75 shadow-md transition group-hover/fav:scale-115 group-hover/fav:bg-black/90 group-active/fav:scale-90"
                    >
                        <Heart
                            class="size-3.5 transition-colors"
                            :class="
                                item.is_favorite
                                    ? 'fill-red-500 text-red-500'
                                    : 'text-white group-hover/fav:text-red-400'
                            "
                        />
                    </span>
                </button>
            </div>

            <!-- Subtitle Badges on Poster (z-30, strictly above hover overlay) -->
            <div
                class="pointer-events-none absolute inset-x-2.5 bottom-2.5 z-30 flex items-center justify-between"
            >
                <div class="pointer-events-auto flex items-center gap-1">
                    <span
                        v-if="hasArSub"
                        class="bg-success-500/90 rounded px-1.5 py-0.5 text-[9px] font-bold text-white shadow-sm"
                        :title="t('media.arabic_subtitles_available')"
                    >
                        AR
                    </span>
                    <span
                        v-if="hasEnSub"
                        class="rounded bg-blue-500/90 px-1.5 py-0.5 text-[9px] font-bold text-white shadow-sm"
                        :title="t('media.english_subtitles_available')"
                    >
                        EN
                    </span>
                </div>

                <!-- Rating -->
                <div
                    v-if="item.rating"
                    class="text-warning-300 pointer-events-auto flex items-center gap-1 rounded-md border border-white/10 bg-black/75 px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                >
                    <Star class="size-3 fill-current" />
                    <span>{{ item.rating }}</span>
                </div>
            </div>

            <!-- Quick Play Overlay: hover / keyboard focus on desktop, always visible on touch (only the button is tappable there) -->
            <div
                @click.stop="emit('play', item)"
                class="absolute inset-0 z-20 flex items-center justify-center bg-black/35 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 group-has-[:focus-visible]:opacity-100 [@media(hover:none)]:pointer-events-none [@media(hover:none)]:bg-transparent [@media(hover:none)]:opacity-100"
            >
                <button
                    type="button"
                    :aria-label="`${t('common.play_now')}: ${displayTitle}`"
                    class="bg-primary text-primary-foreground shadow-primary/40 pointer-events-auto flex size-12 cursor-pointer items-center justify-center rounded-full shadow-xl transition-transform group-hover:scale-110 active:scale-95"
                >
                    <Play class="ms-0.5 size-6 fill-current" />
                </button>
            </div>
        </div>

        <!-- Bottom Info -->
        <div class="bg-card flex flex-1 flex-col justify-between p-3">
            <h3
                class="text-foreground group-hover:text-primary truncate text-sm font-bold transition-colors"
            >
                {{ displayTitle }}
            </h3>
            <div
                class="text-muted-foreground mt-1 flex items-center justify-between text-[11px] tabular-nums"
            >
                <span>{{ item.release_year }}</span>
                <span v-if="item.runtime_minutes"
                    >{{ item.runtime_minutes }} {{ t('common.minutes') }}</span
                >
                <span v-else-if="item.seasons?.length"
                    >{{ item.seasons.length }} {{ t('common.seasons') }}</span
                >
            </div>
        </div>
    </div>
</template>
