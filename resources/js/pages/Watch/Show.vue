<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import GlobalToaster from '@/components/common/GlobalToaster.vue';
import CinemaPlayer from '@/components/player/CinemaPlayer.vue';
import { WATCH_ORIGIN_KEY, watchUrl } from '@/composables/usePlayer';

const props = defineProps<{
    item: any;
    playlist: any[];
    initialProgress: number;
    /** In-app page to return to (validated server-side), or the title's details page. */
    backUrl: string;
}>();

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
        <CinemaPlayer
            :item="item"
            :playlist="playlist"
            :initial-progress="initialProgress"
            @close="close"
            @change-item="onChangeItem"
        />
        <!-- The watch page has no app layout, so it mounts the toaster itself. -->
        <GlobalToaster />
    </div>
</template>
