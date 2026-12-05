<script setup lang="ts">
import { Star } from '@lucide/vue';

/** The star rating chip shown on posters. */
defineProps<{ rating: number | string }>();
</script>

<template>
    <span
        class="text-warning-300 text-2xs inline-flex items-center gap-1 rounded-md border border-white/10 bg-black/75 px-1.5 py-0.5 font-bold tabular-nums"
    >
        <Star class="size-3 fill-current" aria-hidden="true" />
        <span>{{ rating }}</span>
    </span>
</template>
