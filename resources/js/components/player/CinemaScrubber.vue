<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import {
    computeSpriteTileStyle,
    type SeekSpriteManifest,
} from '@/lib/player/seekSprite';

const props = defineProps<{
    currentTime: number;
    duration: number;
    bufferedPercent: number;
    progressPercent: number;
    formatTime: (sec: number) => string;
    /** URL of a still frame near the given second, or null when previews are unavailable. */
    previewUrl?: (seconds: number) => string | null;
    /** Single sprite sheet manifest when pre-built for this video. */
    spriteManifest?: SeekSpriteManifest | null;
}>();

const emit = defineEmits<{
    (e: 'seek', seconds: number): void;
    (e: 'seek-relative', seconds: number): void;
}>();

const { t } = useI18n();

const trackRef = ref<HTMLDivElement | null>(null);
const isHovering = ref(false);
const isDragging = ref(false);
const pointerPercent = ref(0);

const hasDuration = computed(() => props.duration > 0);
const pointerTime = computed(
    () => (pointerPercent.value / 100) * props.duration,
);
const showTooltip = computed(
    () => hasDuration.value && (isHovering.value || isDragging.value),
);

// While dragging, the bar follows the finger; the real seek happens on release.
const displayedPercent = computed(() =>
    isDragging.value ? pointerPercent.value : props.progressPercent,
);

const percentFromClientX = (clientX: number): number => {
    if (!trackRef.value) {
        return 0;
    }

    const rect = trackRef.value.getBoundingClientRect();
    const x = Math.max(0, Math.min(clientX - rect.left, rect.width));

    return rect.width > 0 ? (x / rect.width) * 100 : 0;
};

const spriteLoaded = ref(false);
watch(
    () => props.spriteManifest?.image_url ?? null,
    () => {
        spriteLoaded.value = false;
    },
);

const hasSprite = computed(
    () =>
        Boolean(props.spriteManifest?.ready) &&
        spriteLoaded.value &&
        (props.spriteManifest?.count ?? 0) > 0 &&
        (props.spriteManifest?.columns ?? 0) > 0 &&
        (props.spriteManifest?.rows ?? 0) > 0,
);

const spriteTileStyle = computed(() =>
    computeSpriteTileStyle(props.spriteManifest, pointerTime.value),
);

// Preview frames are requested only after the pointer rests briefly, so sweeping
// across the bar does not fire a burst of frame extractions on the server.
const previewSrc = ref<string | null>(null);
const previewLoaded = ref(false);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
watch([pointerTime, showTooltip, hasSprite], ([time, visible, usingSprite]) => {
    clearTimeout(previewTimer);
    if (!visible || usingSprite || !props.previewUrl) {
        return;
    }

    previewTimer = setTimeout(() => {
        const next = props.previewUrl?.(time) ?? null;
        if (next !== previewSrc.value) {
            previewLoaded.value = false;
            previewSrc.value = next;
        }
    }, 120);
});

const onPointerDown = (e: PointerEvent) => {
    if (!hasDuration.value || e.button > 0) {
        return;
    }

    isDragging.value = true;
    pointerPercent.value = percentFromClientX(e.clientX);
    (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
};

const onPointerMove = (e: PointerEvent) => {
    if (!hasDuration.value) {
        return;
    }

    pointerPercent.value = percentFromClientX(e.clientX);
};

const onPointerUp = (e: PointerEvent) => {
    if (!isDragging.value) {
        return;
    }

    isDragging.value = false;
    pointerPercent.value = percentFromClientX(e.clientX);
    emit('seek', pointerTime.value);
};

const onPointerCancel = () => {
    isDragging.value = false;
};

/**
 * Slider keys. Arrow keys are handled here (and kept from the player's global shortcuts)
 * so a focused seek bar does not seek twice.
 */
const onKeyDown = (e: KeyboardEvent) => {
    if (!hasDuration.value) {
        return;
    }

    const steps: Record<string, () => void> = {
        ArrowLeft: () => emit('seek-relative', -5),
        ArrowRight: () => emit('seek-relative', 5),
        PageDown: () => emit('seek-relative', -60),
        PageUp: () => emit('seek-relative', 60),
        Home: () => emit('seek', 0),
        End: () => emit('seek', Math.max(0, props.duration - 5)),
    };

    const action = steps[e.key];
    if (action) {
        e.preventDefault();
        e.stopPropagation();
        action();
    }
};

onBeforeUnmount(() => clearTimeout(previewTimer));
</script>

<template>
    <div
        ref="trackRef"
        role="slider"
        tabindex="0"
        :aria-label="t('player.seek_bar')"
        aria-valuemin="0"
        :aria-valuemax="Math.round(duration)"
        :aria-valuenow="Math.round(currentTime)"
        :aria-valuetext="`${formatTime(currentTime)} / ${formatTime(duration)}`"
        class="group relative cursor-pointer touch-none py-3 select-none focus-visible:outline-none"
        @pointerenter="isHovering = true"
        @pointerleave="isHovering = false"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerCancel"
        @keydown="onKeyDown"
    >
        <!-- Hidden sprite preloader (one HTTP request per video) -->
        <img
            v-if="spriteManifest?.ready && spriteManifest.image_url"
            :src="spriteManifest.image_url"
            alt=""
            class="pointer-events-none absolute h-0 w-0 opacity-0"
            @load="spriteLoaded = true"
            @error="spriteLoaded = false"
        />

        <!-- Preview: sprite tile or single-frame fallback and time at the pointer -->
        <div
            v-if="showTooltip"
            class="pointer-events-none absolute bottom-8 flex -translate-x-1/2 flex-col items-center gap-1.5"
            :style="{
                left: `clamp(4.5rem, ${pointerPercent}%, calc(100% - 4.5rem))`,
            }"
        >
            <div
                v-if="hasSprite && spriteTileStyle"
                data-testid="seek-sprite-tile"
                class="aspect-video w-36 overflow-hidden rounded-lg border border-white/20 bg-black/80 shadow-xl sm:w-40"
                :style="spriteTileStyle"
            />
            <div
                v-else-if="previewSrc"
                class="aspect-video w-36 overflow-hidden rounded-lg border border-white/20 bg-black/80 shadow-xl sm:w-40"
            >
                <img
                    :src="previewSrc"
                    alt=""
                    class="h-full w-full object-cover transition-opacity duration-150"
                    :class="previewLoaded ? 'opacity-100' : 'opacity-0'"
                    @load="previewLoaded = true"
                    @error="previewSrc = null"
                />
            </div>
            <span
                class="bg-surface-raised/90 rounded-lg border border-white/20 px-2.5 py-1 font-mono text-xs font-bold text-white tabular-nums shadow-xl backdrop-blur-md"
            >
                {{ formatTime(pointerTime) }}
            </span>
        </div>

        <!-- Track -->
        <div
            class="relative h-1.5 w-full overflow-hidden rounded-full bg-white/20 transition-[height] duration-150 group-hover:h-2.5 group-focus-visible:h-2.5 sm:h-2 sm:group-hover:h-3"
            :class="{ 'h-2.5 sm:h-3': isDragging }"
        >
            <div
                class="absolute inset-y-0 left-0 rounded-full bg-white/30 transition-[width] duration-300"
                :style="{ width: `${bufferedPercent}%` }"
            />
            <div
                class="from-accent-500 to-accent-400 absolute inset-y-0 left-0 rounded-full bg-gradient-to-r"
                :style="{ width: `${displayedPercent}%` }"
            />
        </div>

        <!-- Thumb -->
        <div
            class="border-accent-400 shadow-accent-500/50 group-focus-visible:ring-accent-300 pointer-events-none absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 scale-0 rounded-full border-2 bg-white shadow-lg transition-transform duration-150 group-hover:scale-100 group-focus-visible:scale-100 group-focus-visible:ring-2 sm:h-4 sm:w-4 [@media(hover:none)]:scale-100"
            :class="{ 'scale-125!': isDragging }"
            :style="{ left: `${displayedPercent}%` }"
        />
    </div>
</template>
