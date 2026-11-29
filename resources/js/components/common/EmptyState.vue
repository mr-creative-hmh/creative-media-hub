<script setup lang="ts">
import type { Component } from 'vue';

/**
 * "Nothing here" panel for list pages: an icon, a title, an optional explanation and,
 * through the default slot, the next step (clear filters, run a scan, ...).
 */
withDefaults(
    defineProps<{
        icon: Component;
        title: string;
        description?: string | null;
        /** `compact` for empty states inside a section rather than a whole page. */
        size?: 'page' | 'compact';
    }>(),
    {
        description: null,
        size: 'page',
    },
);
</script>

<template>
    <div
        role="status"
        class="cf-glass border-border/80 mx-auto w-full max-w-lg space-y-4 rounded-3xl border text-center"
        :class="size === 'page' ? 'px-6 py-14' : 'px-5 py-8'"
    >
        <div
            class="border-primary/25 bg-primary/10 text-primary mx-auto flex items-center justify-center rounded-2xl border"
            :class="size === 'page' ? 'size-16' : 'size-12'"
        >
            <component
                :is="icon"
                :class="size === 'page' ? 'size-8' : 'size-6'"
                aria-hidden="true"
            />
        </div>
        <h3
            class="text-foreground font-extrabold"
            :class="size === 'page' ? 'text-lg' : 'text-base'"
        >
            {{ title }}
        </h3>
        <p
            v-if="description"
            class="text-muted-foreground mx-auto max-w-md text-xs leading-relaxed"
        >
            {{ description }}
        </p>
        <div
            v-if="$slots.default"
            class="flex flex-wrap items-center justify-center gap-2 pt-1"
        >
            <slot />
        </div>
    </div>
</template>
