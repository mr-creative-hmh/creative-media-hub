<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    url: string;
    title: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const { t } = useI18n();

/** YouTube id from watch?v=, youtu.be/ or embed/ links; null for anything else. */
const youtubeId = computed(() => {
    const match = props.url.match(
        /(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]{6,})/,
    );

    return match ? match[1] : null;
});

const embedUrl = computed(() =>
    youtubeId.value
        ? `https://www.youtube-nocookie.com/embed/${youtubeId.value}?autoplay=1&rel=0`
        : null,
);

/** Esc closes only the trailer, not the detail modal underneath (capture phase). */
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
        e.stopImmediatePropagation();
        emit('close');
    }
};

onMounted(() => window.addEventListener('keydown', onKey, true));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey, true));
</script>

<template>
    <Teleport to="body">
        <div
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/85 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            :aria-label="t('common.trailer')"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-4xl">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h2 class="text-ink truncate text-sm font-bold">
                        {{ title }}
                    </h2>
                    <button
                        type="button"
                        :aria-label="t('common.close')"
                        class="text-ink-soft hover:text-ink inline-flex size-11 items-center justify-center rounded-xl transition hover:bg-white/10"
                        @click="emit('close')"
                    >
                        <X class="size-5" />
                    </button>
                </div>
                <div
                    class="aspect-video w-full overflow-hidden rounded-2xl bg-black shadow-2xl"
                >
                    <iframe
                        v-if="embedUrl"
                        :src="embedUrl"
                        :title="title"
                        class="size-full"
                        allow="
                            autoplay;
                            encrypted-media;
                            picture-in-picture;
                            fullscreen;
                        "
                        allowfullscreen
                    />
                    <a
                        v-else
                        :href="url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-accent-300 flex size-full items-center justify-center text-sm underline"
                    >
                        {{ url }}
                    </a>
                </div>
            </div>
        </div>
    </Teleport>
</template>
