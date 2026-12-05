<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * The player's icon button: 44px (56px on a TV-sized screen without hover), one radius, a
 * visible focus ring, and a required label used as both its accessible name and tooltip.
 * Pass `pressed` only for toggles; leaving it out renders no aria-pressed at all.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        pressed?: boolean;
        variant?: 'ghost' | 'glass' | 'primary';
        type?: 'button' | 'submit';
        class?: HTMLAttributes['class'];
    }>(),
    {
        pressed: undefined,
        variant: 'ghost',
        type: 'button',
        class: undefined,
    },
);

const variantClasses: Record<NonNullable<typeof props.variant>, string> = {
    ghost: 'text-white/80 hover:bg-white/10 hover:text-white disabled:hover:bg-transparent',
    glass: 'bg-white/10 text-white backdrop-blur-md hover:bg-white/20',
    primary:
        'bg-accent-500 text-surface shadow-accent-500/25 hover:bg-accent-400 font-bold shadow-lg',
};
</script>

<template>
    <button
        :type="type"
        :aria-label="label"
        :title="label"
        :aria-pressed="pressed === undefined ? undefined : pressed"
        :class="
            cn(
                'relative inline-flex h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl transition active:scale-95 motion-reduce:transition-none motion-reduce:active:scale-100',
                'focus-visible:ring-accent-400 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-black focus-visible:outline-none',
                'disabled:cursor-not-allowed disabled:opacity-30',
                '[@media(min-width:1920px)_and_(hover:none)]:h-14 [@media(min-width:1920px)_and_(hover:none)]:min-w-14',
                variantClasses[variant],
                props.class,
            )
        "
    >
        <slot />
    </button>
</template>
