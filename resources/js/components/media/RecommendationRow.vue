<script setup lang="ts">
import { Play } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

export interface RecommendationCard {
    id: number;
    type: 'movie' | 'series';
    title: string;
    title_ar?: string | null;
    slug?: string | null;
    poster_path?: string | null;
    release_year?: number | null;
    rating?: number | null;
}

defineProps<{
    heading: string;
    items: RecommendationCard[];
}>();

const emit = defineEmits<{
    select: [item: RecommendationCard];
}>();

const { isRTL } = useI18n();
</script>

<template>
    <section class="mb-10" :aria-label="heading">
        <h2
            class="text-foreground mb-4 text-lg font-black tracking-tight sm:text-xl"
        >
            {{ heading }}
        </h2>
        <div
            class="custom-scrollbar -mx-1 flex snap-x gap-4 overflow-x-auto px-1 pb-2"
        >
            <button
                v-for="item in items"
                :key="`${item.type}-${item.id}`"
                type="button"
                class="cf-glass border-border/80 hover:border-primary/50 focus-visible:ring-primary group flex w-36 shrink-0 snap-start flex-col overflow-hidden rounded-2xl border text-start shadow-sm transition duration-200 hover:-translate-y-1 hover:shadow-xl focus-visible:ring-2 focus-visible:outline-none sm:w-40"
                @click="emit('select', item)"
            >
                <div
                    class="bg-muted/40 relative aspect-[2/3] w-full overflow-hidden"
                >
                    <img
                        :src="item.poster_path || '/placeholder.jpg'"
                        :alt="item.title"
                        loading="lazy"
                        class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                    />
                    <div
                        class="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition-opacity group-hover:opacity-100"
                    >
                        <div
                            class="bg-primary text-primary-foreground flex size-10 items-center justify-center rounded-full shadow-lg"
                        >
                            <Play class="ms-0.5 size-4 fill-current" />
                        </div>
                    </div>
                </div>
                <div class="bg-card/85 p-2.5">
                    <h3
                        class="text-foreground group-hover:text-primary truncate text-xs font-bold transition-colors"
                    >
                        {{ isRTL && item.title_ar ? item.title_ar : item.title }}
                    </h3>
                    <div
                        class="text-muted-foreground mt-1 flex items-center justify-between text-[11px] tabular-nums"
                    >
                        <span>{{ item.release_year }}</span>
                        <span
                            v-if="item.rating"
                            class="text-warning-400 font-bold"
                        >
                            ★ {{ item.rating }}
                        </span>
                    </div>
                </div>
            </button>
        </div>
    </section>
</template>
