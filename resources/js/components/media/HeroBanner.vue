<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import {
    useDocumentVisibility,
    useFocusWithin,
    usePreferredReducedMotion,
} from '@vueuse/core';
import { useI18n } from '@/i18n/useI18n';
import {
    Pause,
    Play,
    Info,
    Star,
    ChevronLeft,
    ChevronRight,
    Clock,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { MediaItem, Series } from '@/types';

/** A spotlight slide: either a movie or a series (optionally tagged with `type`). */
type HeroSlide = Partial<MediaItem> &
    Partial<Series> & { id: number; title: string; type?: string };

const props = defineProps<{
    items?: HeroSlide[];
    item?: HeroSlide | null;
    featuredItems?: HeroSlide[];
}>();

const emit = defineEmits(['play', 'details', 'info']);

const { t, isRTL } = useI18n();

const slides = computed<HeroSlide[]>(() => {
    if (props.items && Array.isArray(props.items) && props.items.length > 0) {
        return props.items;
    }
    if (
        props.featuredItems &&
        Array.isArray(props.featuredItems) &&
        props.featuredItems.length > 0
    ) {
        return props.featuredItems;
    }
    if (props.item) {
        return [props.item];
    }
    return [];
});

const currentIndex = ref(0);
const bannerRef = ref<HTMLElement | null>(null);
const isHovered = ref(false);
const isAutoplayStoppedByUser = ref(false);
const documentVisibility = useDocumentVisibility();
const preferredMotion = usePreferredReducedMotion();
const { focused: hasFocusWithin } = useFocusWithin(bannerRef);

// Never auto-advance for users who asked the OS for reduced motion.
watch(
    preferredMotion,
    (motion) => {
        if (motion === 'reduce') {
            isAutoplayStoppedByUser.value = true;
        }
    },
    { immediate: true },
);

const isPaused = computed(
    () =>
        isHovered.value ||
        isAutoplayStoppedByUser.value ||
        hasFocusWithin.value ||
        documentVisibility.value !== 'visible',
);

const toggleAutoplay = () => {
    isAutoplayStoppedByUser.value = !isAutoplayStoppedByUser.value;
};

let autoplayTimer: ReturnType<typeof setInterval> | null = null;

// Touch swipe handling
let touchStartX = 0;
let touchEndX = 0;

const currentSlide = computed(() => {
    if (slides.value.length === 0) return null;
    return slides.value[currentIndex.value] || slides.value[0];
});

const nextSlide = () => {
    if (slides.value.length <= 1) return;
    currentIndex.value = (currentIndex.value + 1) % slides.value.length;
};

const prevSlide = () => {
    if (slides.value.length <= 1) return;
    currentIndex.value =
        (currentIndex.value - 1 + slides.value.length) % slides.value.length;
};

const goToSlide = (idx: number) => {
    currentIndex.value = idx;
};

const startAutoplay = () => {
    stopAutoplay();
    if (slides.value.length > 1) {
        autoplayTimer = setInterval(() => {
            // No slide changes (or backdrop downloads) while the tab is in the background.
            if (!isPaused.value && !document.hidden) {
                nextSlide();
            }
        }, 6000);
    }
};

const stopAutoplay = () => {
    if (autoplayTimer) {
        clearInterval(autoplayTimer);
        autoplayTimer = null;
    }
};

const handleTouchStart = (e: TouchEvent) => {
    touchStartX = e.changedTouches[0].screenX;
};

const handleTouchEnd = (e: TouchEvent) => {
    touchEndX = e.changedTouches[0].screenX;
    if (touchStartX - touchEndX > 50) {
        nextSlide();
    } else if (touchEndX - touchStartX > 50) {
        prevSlide();
    }
};

const handlePlay = () => {
    if (!currentSlide.value) return;
    stopAutoplay();
    emit('play', currentSlide.value);
};

const handleDetails = () => {
    if (!currentSlide.value) return;
    emit('details', currentSlide.value);
    emit('info', currentSlide.value);
};

watch(
    () => slides.value.length,
    () => {
        currentIndex.value = 0;
        startAutoplay();
    },
);

onMounted(() => {
    startAutoplay();
});

onUnmounted(() => {
    stopAutoplay();
});
</script>

<template>
    <div
        v-if="currentSlide"
        ref="bannerRef"
        @mouseenter="isHovered = true"
        @mouseleave="isHovered = false"
        @touchstart="handleTouchStart"
        @touchend="handleTouchEnd"
        class="border-border/80 bg-background group relative mb-8 overflow-hidden rounded-3xl border shadow-2xl select-none"
    >
        <!-- Ambient Backdrop Images with Cross-Fade Transition -->
        <div
            class="bg-background relative aspect-[21/9] min-h-[380px] w-full overflow-hidden sm:aspect-[24/9] sm:min-h-[440px]"
        >
            <transition name="hero-fade">
                <img
                    :key="`${currentSlide.type || (currentSlide.seasons ? 'series' : 'movie')}-${currentSlide.id}-${currentIndex}`"
                    :src="
                        currentSlide.backdrop_path ||
                        currentSlide.poster_path ||
                        undefined
                    "
                    :alt="currentSlide.title"
                    class="h-full w-full object-cover object-center opacity-85 transition-transform duration-1000 group-hover:scale-103"
                />
            </transition>

            <!-- Multi-layer Cinematic Gradients -->
            <div
                class="from-background via-background/65 absolute inset-0 bg-gradient-to-t to-transparent"
            ></div>
            <div
                class="from-background/95 via-background/40 absolute inset-0 bg-gradient-to-r to-transparent"
                :class="
                    isRTL
                        ? 'from-background/95 via-background/40 bg-gradient-to-l to-transparent'
                        : ''
                "
            ></div>
        </div>

        <!-- Spotlight Content Overlay -->
        <div
            class="absolute inset-x-0 bottom-0 z-10 flex max-w-3xl flex-col justify-end p-6 sm:p-10"
        >
            <!-- Badges & Quality -->
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <span
                    v-if="
                        currentSlide.type === 'series' || currentSlide.seasons
                    "
                    class="cinema-badge border-primary/50 bg-primary/25 text-primary border text-xs font-bold tracking-wider uppercase backdrop-blur-md"
                >
                    {{ t('series.title') }}
                </span>
                <span
                    v-if="currentSlide.resolution"
                    class="cinema-badge border-primary/40 bg-primary/20 text-primary border font-mono text-xs font-bold tabular-nums backdrop-blur-md"
                >
                    {{ currentSlide.resolution }}
                </span>
                <span
                    class="cinema-badge border-warning-500/40 bg-warning-500/20 text-warning-300 flex items-center gap-1 border text-xs font-bold tabular-nums backdrop-blur-md"
                >
                    <Star class="size-3 fill-current" />
                    {{ currentSlide.rating || '8.5' }}
                </span>
                <span
                    v-if="currentSlide.release_year"
                    class="cinema-badge text-ink border border-white/15 bg-black/60 text-xs tabular-nums"
                >
                    {{ currentSlide.release_year }}
                </span>
                <span
                    v-if="currentSlide.runtime_minutes"
                    class="cinema-badge text-ink-soft flex items-center gap-1 border border-white/10 bg-black/60 text-xs tabular-nums"
                >
                    <Clock class="text-primary size-3" />
                    {{ currentSlide.runtime_minutes }} {{ t('common.minutes') }}
                </span>
                <span
                    v-for="g in currentSlide.genres?.slice(0, 3)"
                    :key="g.id"
                    class="cinema-badge text-ink border border-white/10 bg-black/50 text-xs"
                >
                    {{ isRTL && g.name_ar ? g.name_ar : g.name_en }}
                </span>
            </div>

            <!-- Title -->
            <h1
                class="text-foreground mb-2.5 text-3xl leading-tight font-black tracking-tight drop-shadow-lg sm:text-5xl"
            >
                {{
                    isRTL && currentSlide.title_ar
                        ? currentSlide.title_ar
                        : currentSlide.title
                }}
            </h1>

            <!-- Tagline / Synopsis -->
            <p
                class="text-shadow text-ink mb-6 line-clamp-2 max-w-2xl text-xs leading-relaxed font-normal drop-shadow sm:line-clamp-3 sm:text-sm"
            >
                {{
                    isRTL && currentSlide.overview_ar
                        ? currentSlide.overview_ar
                        : currentSlide.overview
                }}
            </p>

            <!-- CTA Action Buttons -->
            <div class="flex items-center gap-3.5">
                <Button size="lg" @click.stop="handlePlay">
                    <Play class="fill-current" />
                    <span>{{ t('common.play_now') }}</span>
                </Button>
                <Button
                    variant="outline"
                    size="lg"
                    class="hover:border-primary/40 border-white/15 bg-white/10 text-white hover:bg-white/15 hover:text-white dark:border-white/15 dark:bg-white/10 dark:hover:bg-white/15"
                    @click.stop="handleDetails"
                >
                    <Info class="text-primary" />
                    <span>{{ t('common.details') }}</span>
                </Button>
            </div>
        </div>

        <!-- Top End Slide Counter / Badges -->
        <div
            v-if="slides.length > 1"
            class="absolute end-5 top-5 z-20 flex items-center gap-2 sm:end-7 sm:top-7"
        >
            <button
                type="button"
                @click.stop="toggleAutoplay"
                class="group/autoplay -m-2 flex size-11 cursor-pointer items-center justify-center rounded-full focus-visible:outline-none"
                :title="
                    isAutoplayStoppedByUser
                        ? t('media.play_slideshow')
                        : t('media.pause_slideshow')
                "
                :aria-label="
                    isAutoplayStoppedByUser
                        ? t('media.play_slideshow')
                        : t('media.pause_slideshow')
                "
            >
                <span
                    class="group-hover/autoplay:bg-primary group-hover/autoplay:text-primary-foreground group-focus-visible/autoplay:ring-primary/60 text-ink flex size-7 items-center justify-center rounded-full border border-white/15 bg-black/60 transition-colors group-focus-visible/autoplay:ring-2"
                >
                    <Play
                        v-if="isAutoplayStoppedByUser"
                        class="size-3.5 fill-current"
                    />
                    <Pause v-else class="size-3.5 fill-current" />
                </span>
            </button>
            <div
                class="text-ink-soft rounded-full border border-white/15 bg-black/60 px-3 py-1 font-mono text-xs font-bold tabular-nums backdrop-blur-md"
            >
                <span class="text-primary font-extrabold">{{
                    String(currentIndex + 1).padStart(2, '0')
                }}</span>
                <span class="mx-1 opacity-40">/</span>
                <span>{{ String(slides.length).padStart(2, '0') }}</span>
            </div>
        </div>

        <!-- Floating Navigation Arrows -->
        <div
            v-if="slides.length > 1"
            class="pointer-events-none absolute inset-x-3 inset-y-0 z-20 flex items-center justify-between"
        >
            <button
                type="button"
                @click.stop="prevSlide"
                class="hover:bg-primary hover:text-primary-foreground pointer-events-auto flex size-10 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/60 text-white opacity-0 shadow-lg backdrop-blur-md transition group-hover:opacity-100 hover:scale-110 focus-visible:opacity-100"
                :title="t('common.previous')"
                :aria-label="t('common.previous')"
            >
                <component
                    :is="isRTL ? ChevronRight : ChevronLeft"
                    class="size-5"
                />
            </button>
            <button
                type="button"
                @click.stop="nextSlide"
                class="hover:bg-primary hover:text-primary-foreground pointer-events-auto flex size-10 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/60 text-white opacity-0 shadow-lg backdrop-blur-md transition group-hover:opacity-100 hover:scale-110 focus-visible:opacity-100"
                :title="t('common.next')"
                :aria-label="t('common.next')"
            >
                <component
                    :is="isRTL ? ChevronLeft : ChevronRight"
                    class="size-5"
                />
            </button>
        </div>

        <!-- Bottom Animated Slide Indicators -->
        <div
            v-if="slides.length > 1"
            class="absolute end-6 bottom-1 z-20 flex items-center sm:end-10 sm:bottom-3"
        >
            <!-- 32px-tall touch target around each 6px dot -->
            <button
                v-for="(_, idx) in slides"
                :key="idx"
                type="button"
                @click.stop="goToSlide(idx)"
                class="group/dot flex h-8 cursor-pointer items-center px-1"
                :aria-label="t('media.slide_number', { num: idx + 1 })"
                :aria-current="idx === currentIndex ? 'true' : undefined"
            >
                <span
                    class="block h-1.5 overflow-hidden rounded-full transition-all duration-500"
                    :class="
                        idx === currentIndex
                            ? 'bg-primary shadow-primary/50 w-8 shadow-md'
                            : 'w-2.5 bg-white/20 group-hover/dot:bg-white/40'
                    "
                ></span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.hero-fade-enter-active,
.hero-fade-leave-active {
    transition: opacity 0.35s ease-in-out;
}
.hero-fade-enter-from,
.hero-fade-leave-to {
    opacity: 0;
}
</style>
