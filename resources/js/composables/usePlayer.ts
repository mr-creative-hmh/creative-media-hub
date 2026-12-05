import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { episode as watchEpisode, movie as watchMovie } from '@/routes/watch';

/** Where the current watch page was opened from (lets "close" use history.back()). */
export const WATCH_ORIGIN_KEY = 'cmh_watch_origin';

const activeBandersnatchEpisode = ref<any>(null);

const isEpisodeItem = (item: any): boolean =>
    item?.type === 'episode' ||
    item?.watchable_type === 'episode' ||
    Boolean(item?.series_id || item?.season_id) ||
    item?.episode_number !== undefined;

/**
 * URL of the full-screen watch page for a movie or episode item.
 * `from` is the in-app page the player should return to when closed.
 */
export function watchUrl(item: any, from?: string): string {
    const id = item?.watchable_id || item?.id;
    const query = from ? { from } : undefined;

    return isEpisodeItem(item)
        ? watchEpisode.url(id, { query })
        : watchMovie.url(id, { query });
}

export function usePlayer() {
    /**
     * Open the watch page for an item. The server resolves the resume position and the playlist
     * (next episodes / the rest of the collection), so the `playlist` argument is not needed.
     */
    const play = (item: any, _playlist?: any[]): void => {
        if (!item) {
            return;
        }
        const from = `${window.location.pathname}${window.location.search}`;
        try {
            window.sessionStorage.setItem(WATCH_ORIGIN_KEY, from);
        } catch {}
        router.visit(watchUrl(item, from));
    };

    const playBandersnatch = (episode: any): void => {
        activeBandersnatchEpisode.value = episode;
    };

    const closeBandersnatch = (): void => {
        activeBandersnatchEpisode.value = null;
    };

    return {
        activeBandersnatchEpisode,
        play,
        playBandersnatch,
        closeBandersnatch,
    };
}
