<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Hourglass } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import GlobalToaster from '@/components/common/GlobalToaster.vue';
import CinemaPlayer from '@/components/player/CinemaPlayer.vue';
import { WATCH_ORIGIN_KEY, watchUrl } from '@/composables/usePlayer';

const props = defineProps<{
    item: any;
    playlist: any[];
    initialProgress: number;
    /** In-app page to return to (validated server-side), or the title's details page. */
    backUrl: string;
    /** Daily watch-time limit of this profile; null when it has none. */
    watchTimeLimit?: { limit_minutes: number; reached: boolean } | null;
}>();

const { t } = useI18n();

/** Today's watch time is used up: the player is removed and a message shown instead. */
const isTimeUp = ref<boolean>(props.watchTimeLimit?.reached ?? false);

/**
 * Close: when the player was opened from a page in this tab, go back in history so Inertia
 * restores that page as it was (scroll position, filters) without re-fetching it. Opened
 * directly (bookmark, refresh, another device)? Navigate to the return page instead.
 */
const close = () => {
    let origin: string | null = null;
    try {
        origin = window.sessionStorage.getItem(WATCH_ORIGIN_KEY);
        window.sessionStorage.removeItem(WATCH_ORIGIN_KEY);
    } catch {}

    if (origin && origin === props.backUrl && window.history.length > 1) {
        window.history.back();
        return;
    }

    router.visit(props.backUrl);
};

/** Tab title of the item that is playing (follows next/previous episodes). */
const pageTitle = ref<string>(props.item.title);

/**
 * Next/previous playlist item: update the address (so refresh/bookmark open the right title)
 * without adding history entries, so Back still returns to where playback started.
 */
const onChangeItem = (item: any) => {
    pageTitle.value = item?.title || pageTitle.value;
    window.history.replaceState(
        window.history.state,
        '',
        watchUrl(item, props.backUrl),
    );
};
</script>

<template>
    <div class="fixed inset-0 bg-black">
        <Head :title="pageTitle" />
        <div
            v-if="isTimeUp"
            role="alert"
            class="text-ink flex size-full flex-col items-center justify-center gap-4 p-6 text-center"
        >
            <Hourglass class="text-accent-400 size-12" aria-hidden="true" />
            <h1 class="text-2xl font-black">{{ t('player.time_up_title') }}</h1>
            <p class="text-ink-soft max-w-sm text-sm">
                {{
                    t('player.time_up_body', {
                        minutes: watchTimeLimit?.limit_minutes ?? 0,
                    })
                }}
            </p>
            <button
                type="button"
                class="bg-accent-500 text-surface hover:bg-accent-400 min-h-11 rounded-xl px-6 text-sm font-bold"
                @click="close"
            >
                {{ t('player.time_up_back') }}
            </button>
        </div>
        <CinemaPlayer
            v-else
            :item="item"
            :playlist="playlist"
            :initial-progress="initialProgress"
            @close="close"
            @change-item="onChangeItem"
            @time-limit-reached="isTimeUp = true"
        />
        <!-- The watch page has no app layout, so it mounts the toaster itself. -->
        <GlobalToaster />
    </div>
</template>
