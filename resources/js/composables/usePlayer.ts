import { ref } from 'vue';

/**
 * Global player state. The persistent AppLayout renders the players; any page or
 * component can open one without receiving a `play` slot prop from the layout.
 */
const activePlayerItem = ref<any>(null);
const activeBandersnatchEpisode = ref<any>(null);

export function usePlayer() {
    const play = (item: any, playlist?: any[]): void => {
        if (playlist && Array.isArray(playlist)) {
            item.playlist = playlist;
        }
        activePlayerItem.value = item;
    };

    const closePlayer = (): void => {
        activePlayerItem.value = null;
    };

    const playBandersnatch = (episode: any): void => {
        activeBandersnatchEpisode.value = episode;
    };

    const closeBandersnatch = (): void => {
        activeBandersnatchEpisode.value = null;
    };

    return {
        activePlayerItem,
        activeBandersnatchEpisode,
        play,
        closePlayer,
        playBandersnatch,
        closeBandersnatch,
    };
}
