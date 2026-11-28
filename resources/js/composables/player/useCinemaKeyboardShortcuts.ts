import { onMounted, onBeforeUnmount } from 'vue';

export interface UseCinemaKeyboardShortcutsActions {
    onTogglePlay: () => void;
    onSeekRelative: (seconds: number) => void;
    onVolumeUp: () => void;
    onVolumeDown: () => void;
    onToggleMute: () => void;
    onToggleFullscreen: () => void;
    onToggleSubtitles: () => void;
    onToggleEqualizer: () => void;
    onToggleDiagnostics: () => void;
    onClose: () => void;
    isModalOpen?: () => boolean;
    closeTopModal?: () => boolean;
}

/**
 * Whether the key event target is a text-entry control that owns its keystrokes.
 */
export function isEditableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return (
        target.tagName === 'INPUT' ||
        target.tagName === 'TEXTAREA' ||
        target.tagName === 'SELECT' ||
        target.isContentEditable
    );
}

/**
 * Whether the key event target natively reacts to Space/Enter (buttons, sliders),
 * so a global play/pause shortcut would cause a double action.
 */
export function isActivatableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return (
        isEditableTarget(target) ||
        target.closest('button, [role="button"], [role="slider"], a[href]') !==
            null
    );
}

export function useCinemaKeyboardShortcuts(
    actions: UseCinemaKeyboardShortcutsActions,
) {
    const handleKeyDown = (e: KeyboardEvent) => {
        // Leave browser / OS shortcuts (Ctrl+C, Cmd+F, Alt+D, ...) alone.
        if (e.ctrlKey || e.metaKey || e.altKey) {
            return;
        }

        // Do not intercept if focused on inputs
        const target = e.target as HTMLElement | null;
        if (isEditableTarget(target)) {
            return;
        }

        switch (e.code) {
            case 'Space':
            case 'KeyK':
                // A focused button/slider handles its own activation.
                if (isActivatableTarget(target)) {
                    return;
                }

                e.preventDefault();
                actions.onTogglePlay();
                break;
            case 'ArrowLeft':
                e.preventDefault();
                actions.onSeekRelative(-5);
                break;
            case 'ArrowRight':
                e.preventDefault();
                actions.onSeekRelative(5);
                break;
            case 'KeyJ':
                e.preventDefault();
                actions.onSeekRelative(-10);
                break;
            case 'KeyL':
                e.preventDefault();
                actions.onSeekRelative(10);
                break;
            case 'ArrowUp':
                e.preventDefault();
                actions.onVolumeUp();
                break;
            case 'ArrowDown':
                e.preventDefault();
                actions.onVolumeDown();
                break;
            case 'KeyM':
                e.preventDefault();
                actions.onToggleMute();
                break;
            case 'KeyF':
                e.preventDefault();
                actions.onToggleFullscreen();
                break;
            case 'KeyS':
                e.preventDefault();
                actions.onToggleSubtitles();
                break;
            case 'KeyC':
                e.preventDefault();
                actions.onToggleEqualizer();
                break;
            case 'KeyD':
                e.preventDefault();
                actions.onToggleDiagnostics();
                break;
            case 'Escape':
                e.preventDefault();
                if (
                    actions.isModalOpen &&
                    actions.isModalOpen() &&
                    actions.closeTopModal
                ) {
                    actions.closeTopModal();
                } else {
                    actions.onClose();
                }
                break;
        }
    };

    onMounted(() => {
        window.addEventListener('keydown', handleKeyDown);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', handleKeyDown);
    });
}
