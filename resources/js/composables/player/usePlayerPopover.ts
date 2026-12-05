import { onBeforeUnmount, ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';

/**
 * Open state for a small popover or menu inside the player (speed menu, settings).
 *
 * While it is open, Esc closes it and gives focus back to the trigger, and a press outside
 * `rootRef` closes it without reaching what is underneath. Esc is caught on window in the capture phase and stopped there, so the
 * player's own Esc handling (close panel, leave fullscreen, close player) does not also run.
 */
export function usePlayerPopover(
    rootRef: MaybeRefOrGetter<HTMLElement | null>,
    triggerRef: MaybeRefOrGetter<HTMLElement | null>,
) {
    const isOpen = ref(false);

    const close = (returnFocus = false) => {
        if (!isOpen.value) {
            return;
        }

        isOpen.value = false;

        if (returnFocus) {
            toValue(triggerRef)?.focus();
        }
    };

    const open = () => {
        isOpen.value = true;
    };

    const toggle = () => {
        if (isOpen.value) {
            close();
        } else {
            open();
        }
    };

    const handleKeyDown = (e: KeyboardEvent) => {
        if (e.key !== 'Escape') {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();
        close(true);
    };

    const handlePointerDown = (e: PointerEvent) => {
        const target = e.target as Node | null;

        if (target && toValue(rootRef)?.contains(target)) {
            return;
        }

        close();

        // The press only dismisses the popover: swallow the click it produces, so a press
        // on the video does not also pause playback.
        const swallowClick = (click: MouseEvent) => {
            click.stopPropagation();
            click.preventDefault();
        };
        document.addEventListener('click', swallowClick, {
            capture: true,
            once: true,
        });
        window.setTimeout(
            () => document.removeEventListener('click', swallowClick, true),
            400,
        );
    };

    const removeListeners = () => {
        window.removeEventListener('keydown', handleKeyDown, true);
        document.removeEventListener('pointerdown', handlePointerDown, true);
    };

    watch(isOpen, (value) => {
        if (value) {
            window.addEventListener('keydown', handleKeyDown, true);
            document.addEventListener('pointerdown', handlePointerDown, true);
        } else {
            removeListeners();
        }
    });

    onBeforeUnmount(removeListeners);

    return { isOpen, open, close, toggle };
}
