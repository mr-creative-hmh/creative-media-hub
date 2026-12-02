import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { Ref } from 'vue';

const STORAGE_KEY = 'cinema_autoplay_next';
const COUNTDOWN_SECONDS = 10;
const LEAD_SECONDS = 30;

/** Per-device/per-profile switch for the up-next countdown (on by default). */
const readEnabled = (): boolean => {
    try {
        return localStorage.getItem(STORAGE_KEY) !== 'off';
    } catch {
        return true;
    }
};

/**
 * "Next episode in 10 s" card: appears in the last 30 s of an item (or at a known credits start),
 * counts down, then plays the next item. Cancel hides it until the next item starts.
 */
export function useUpNextCountdown(options: {
    currentTime: Ref<number>;
    duration: Ref<number>;
    hasNext: Ref<boolean>;
    itemKey: Ref<string | number | undefined>;
    creditsStart?: Ref<number | null>;
    onPlayNext: () => void;
}) {
    const isEnabled = ref(readEnabled());
    const isDismissed = ref(false);
    const hasEnded = ref(false);
    const secondsLeft = ref(COUNTDOWN_SECONDS);
    let timer: ReturnType<typeof setInterval> | undefined;

    const triggerAt = computed(() => {
        const credits = options.creditsStart?.value;
        if (credits && credits > 0) {
            return credits;
        }

        return Math.max(0, options.duration.value - LEAD_SECONDS);
    });

    const isVisible = computed(
        () =>
            isEnabled.value &&
            !isDismissed.value &&
            options.hasNext.value &&
            (hasEnded.value ||
                (options.duration.value > LEAD_SECONDS &&
                    options.currentTime.value >= triggerAt.value)),
    );

    const stopTimer = (): void => {
        if (timer) {
            clearInterval(timer);
            timer = undefined;
        }
    };

    const playNow = (): void => {
        stopTimer();
        isDismissed.value = true;
        options.onPlayNext();
    };

    const cancel = (): void => {
        stopTimer();
        isDismissed.value = true;
    };

    const setEnabled = (enabled: boolean): void => {
        isEnabled.value = enabled;
        try {
            localStorage.setItem(STORAGE_KEY, enabled ? 'on' : 'off');
        } catch {}
    };

    /** The video reached its end: show the card even if the item is shorter than the lead time. */
    const markEnded = (): void => {
        hasEnded.value = true;
    };

    watch(isVisible, (visible) => {
        stopTimer();
        if (!visible) {
            return;
        }
        secondsLeft.value = COUNTDOWN_SECONDS;
        timer = setInterval(() => {
            secondsLeft.value -= 1;
            if (secondsLeft.value <= 0) {
                playNow();
            }
        }, 1000);
    });

    watch(options.itemKey, () => {
        stopTimer();
        isDismissed.value = false;
        hasEnded.value = false;
        secondsLeft.value = COUNTDOWN_SECONDS;
    });

    onBeforeUnmount(stopTimer);

    return {
        isEnabled,
        isVisible,
        secondsLeft,
        countdownSeconds: COUNTDOWN_SECONDS,
        playNow,
        cancel,
        setEnabled,
        markEnded,
    };
}
