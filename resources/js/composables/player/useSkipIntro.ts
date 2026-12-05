import { computed } from 'vue';
import type { Ref } from 'vue';

export interface MediaSegment {
    type: 'intro' | 'credits';
    start: number;
    end: number;
}

/**
 * Intro / credits ranges of the playing item (detected per season on the server):
 * "Skip intro" while inside the intro, and the credits start for the up-next card.
 */
export function useSkipIntro(options: {
    currentTime: Ref<number>;
    segments: Ref<MediaSegment[] | undefined>;
    onSeek: (seconds: number) => void;
}) {
    const segmentOf = (type: MediaSegment['type']) =>
        computed(
            () => options.segments.value?.find((s) => s.type === type) ?? null,
        );

    const intro = segmentOf('intro');
    const credits = segmentOf('credits');

    /** Hidden in the last second so the button does not flash as the intro ends. */
    const isInIntro = computed(() => {
        const segment = intro.value;
        const time = options.currentTime.value;

        return (
            segment !== null && time >= segment.start && time < segment.end - 1
        );
    });

    const skipIntro = (): void => {
        if (isInIntro.value && intro.value) {
            options.onSeek(intro.value.end);
        }
    };

    const creditsStart = computed(() => credits.value?.start ?? null);

    return { isInIntro, skipIntro, creditsStart };
}
