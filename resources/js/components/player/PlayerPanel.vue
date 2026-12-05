<script setup lang="ts">
import { FocusScope } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * A panel inside the player (settings, subtitles, playlist). It stays inside the player element,
 * so it still shows in fullscreen, and it is a real dialog: named, modal, focus moved in, kept
 * inside, and given back on close. Esc is handled by the player's own shortcut handler, which
 * closes the top panel before it leaves fullscreen.
 */
withDefaults(
    defineProps<{
        open: boolean;
        label: string;
        overlayClass?: HTMLAttributes['class'];
        panelClass?: HTMLAttributes['class'];
    }>(),
    {
        overlayClass:
            'animate-in fade-in absolute inset-0 z-40 flex items-center justify-center bg-black/60 p-4 backdrop-blur-md duration-200',
        panelClass: undefined,
    },
);

const emit = defineEmits<{ (e: 'close'): void }>();
</script>

<template>
    <div v-if="open" :class="overlayClass" @click.self="emit('close')">
        <FocusScope as-child trapped loop>
            <div
                role="dialog"
                aria-modal="true"
                :aria-label="label"
                tabindex="-1"
                :class="
                    cn(
                        'bg-surface-raised/95 max-h-[calc(100dvh-2rem)] overflow-y-auto border border-white/10 shadow-2xl outline-none',
                        panelClass,
                    )
                "
            >
                <slot />
            </div>
        </FocusScope>
    </div>
</template>
