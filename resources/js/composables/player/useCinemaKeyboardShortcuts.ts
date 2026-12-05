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
    onNext?: () => void;
    onPrevious?: () => void;
    onSubtitleDelay?: (deltaSeconds: number) => void;
    onSubtitleSize?: (direction: 1 | -1) => void;
    onToggleHelp?: () => void;
    onSkipIntro?: () => void;
    isModalOpen?: () => boolean;
    closeTopModal?: () => boolean;
    /**
     * Runs before the built-in bindings (after the modifier and text-field guards); return true
     * when the key was handled so the default binding is skipped.
     */
    onBeforeKey?: (e: KeyboardEvent) => boolean;
}

/**
 * One row of the shortcut help overlay: the keys to show and the i18n key describing them.
 */
export interface CinemaShortcut {
    keys: string[];
    labelKey: string;
}

/**
 * Every shortcut the player understands, in the order the help overlay lists them.
 */
export const CINEMA_SHORTCUTS: CinemaShortcut[] = [
    { keys: ['Space', 'K'], labelKey: 'player.shortcut_play_pause' },
    { keys: ['←', '→'], labelKey: 'player.shortcut_seek_5' },
    { keys: ['J', 'L'], labelKey: 'player.shortcut_seek_10' },
    { keys: ['↑', '↓'], labelKey: 'player.shortcut_volume' },
    { keys: ['M'], labelKey: 'player.shortcut_mute' },
    { keys: ['F'], labelKey: 'player.shortcut_fullscreen' },
    { keys: ['N', 'P'], labelKey: 'player.shortcut_next_previous' },
    { keys: ['S'], labelKey: 'player.shortcut_subtitles' },
    { keys: ['G', 'H'], labelKey: 'player.shortcut_subtitle_delay' },
    { keys: ['-', '+'], labelKey: 'player.shortcut_subtitle_size' },
    { keys: ['C'], labelKey: 'player.shortcut_audio' },
    { keys: ['D'], labelKey: 'player.shortcut_diagnostics' },
    { keys: ['I'], labelKey: 'player.shortcut_skip_intro' },
    { keys: ['?'], labelKey: 'player.shortcut_help' },
    { keys: ['Esc'], labelKey: 'player.shortcut_escape' },
];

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

        if (actions.onBeforeKey?.(e)) {
            return;
        }

        // Character keys first: '?', '+' and '-' depend on the keyboard layout, not the physical key.
        switch (e.key) {
            case '?':
                if (actions.onToggleHelp) {
                    e.preventDefault();
                    actions.onToggleHelp();
                }
                return;
            case '+':
            case '=':
                if (actions.onSubtitleSize) {
                    e.preventDefault();
                    actions.onSubtitleSize(1);
                }
                return;
            case '-':
            case '_':
                if (actions.onSubtitleSize) {
                    e.preventDefault();
                    actions.onSubtitleSize(-1);
                }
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
            case 'KeyN':
                if (actions.onNext) {
                    e.preventDefault();
                    actions.onNext();
                }
                break;
            case 'KeyP':
                if (actions.onPrevious) {
                    e.preventDefault();
                    actions.onPrevious();
                }
                break;
            case 'KeyG':
                if (actions.onSubtitleDelay) {
                    e.preventDefault();
                    actions.onSubtitleDelay(-0.1);
                }
                break;
            case 'KeyH':
                if (actions.onSubtitleDelay) {
                    e.preventDefault();
                    actions.onSubtitleDelay(0.1);
                }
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
            case 'KeyI':
                if (actions.onSkipIntro) {
                    e.preventDefault();
                    actions.onSkipIntro();
                }
                break;
            case 'Escape':
                e.preventDefault();
                // Esc steps back one level: open panel, then fullscreen, then the player.
                if (
                    actions.isModalOpen &&
                    actions.isModalOpen() &&
                    actions.closeTopModal
                ) {
                    actions.closeTopModal();
                } else if (document.fullscreenElement) {
                    void document.exitFullscreen().catch(() => {});
                } else if (!recentlyLeftFullscreen()) {
                    actions.onClose();
                }
                break;
        }
    };

    // Browsers consume the Esc press that ends fullscreen, but some still deliver it to the
    // page right after; that press must not also close the player.
    let fullscreenExitedAt = 0;
    const handleFullscreenChange = () => {
        if (!document.fullscreenElement) {
            fullscreenExitedAt = Date.now();
        }
    };
    const recentlyLeftFullscreen = () => Date.now() - fullscreenExitedAt < 400;

    onMounted(() => {
        window.addEventListener('keydown', handleKeyDown);
        document.addEventListener('fullscreenchange', handleFullscreenChange);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', handleKeyDown);
        document.removeEventListener(
            'fullscreenchange',
            handleFullscreenChange,
        );
    });
}
