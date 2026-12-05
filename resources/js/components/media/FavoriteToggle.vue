<script setup lang="ts">
import { Heart } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';

/** The heart on a poster: a 28px circle inside a 44px hit area. Works inside links and clickable cards. */
const props = defineProps<{ active: boolean }>();

const emit = defineEmits<{ (e: 'toggle'): void }>();

const { t } = useI18n();

const label = computed(() =>
    props.active
        ? t('media.remove_from_favorites')
        : t('media.add_to_favorites'),
);
</script>

<template>
    <button
        type="button"
        class="group/fav focus-ring z-40 -m-2 flex size-11 cursor-pointer items-center justify-center rounded-full"
        :title="label"
        :aria-label="label"
        :aria-pressed="active"
        @click.prevent.stop="emit('toggle')"
    >
        <span
            class="flex size-7 items-center justify-center rounded-full border border-white/10 bg-black/75 shadow-md backdrop-blur-xs transition group-hover/fav:scale-115 group-hover/fav:bg-black/90 group-active/fav:scale-90"
        >
            <Heart
                class="size-3.5 transition-colors"
                :class="
                    active
                        ? 'fill-danger-500 text-danger-500'
                        : 'group-hover/fav:text-danger-400 text-white'
                "
            />
        </span>
    </button>
</template>
