<script setup lang="ts">
import { Clapperboard } from '@lucide/vue';
import { computed } from 'vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { useI18n } from '@/i18n/useI18n';

/** Always open while mounted: the parent shows it with v-if, so closing unmounts the iframe and stops playback. */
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
</script>

<template>
    <BaseModal
        :open="true"
        :title="title"
        :subtitle="t('common.trailer')"
        :icon="Clapperboard"
        size="2xl"
        :sheet-on-mobile="false"
        @close="emit('close')"
    >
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
    </BaseModal>
</template>
