<script setup lang="ts">
import { SkipForward } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    isControlsVisible: boolean;
}>();

const emit = defineEmits<{
    skip: [];
}>();

const { t } = useI18n();
</script>

<template>
    <button
        type="button"
        class="bg-surface/85 text-ink hover:bg-surface-raised focus-visible:ring-accent-300 absolute end-4 z-40 inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/20 px-5 text-sm font-bold shadow-2xl backdrop-blur-md transition-all duration-200 focus-visible:ring-2 focus-visible:outline-none sm:end-8"
        :style="{ bottom: isControlsVisible ? '7rem' : '2.5rem' }"
        @click.stop="emit('skip')"
    >
        <SkipForward class="size-4" aria-hidden="true" />
        <span dir="auto">{{ t('player.skip_intro') }}</span>
    </button>
</template>
