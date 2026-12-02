<script setup lang="ts">
import { Keyboard, X } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { CINEMA_SHORTCUTS } from '@/composables/player/useCinemaKeyboardShortcuts';

withDefaults(
    defineProps<{
        isOpen: boolean;
        /** Up-next countdown switch; hidden when the player does not pass it. */
        autoplayNext?: boolean;
    }>(),
    { autoplayNext: undefined },
);

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'update:autoplayNext', value: boolean): void;
}>();

const { t, isRTL } = useI18n();
</script>

<template>
    <div
        v-if="isOpen"
        class="animate-in fade-in absolute inset-0 z-40 flex items-center justify-center bg-black/60 p-4 backdrop-blur-md duration-200"
        @click.self="emit('close')"
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="cinema-shortcuts-title"
            :dir="isRTL ? 'rtl' : 'ltr'"
            class="bg-surface-raised/95 max-h-full w-full max-w-lg space-y-5 overflow-y-auto rounded-3xl border border-white/10 p-6 shadow-2xl"
        >
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div
                        class="border-accent-500/30 bg-accent-500/20 text-accent-400 flex h-8 w-8 items-center justify-center rounded-xl border"
                    >
                        <Keyboard class="h-4 w-4" />
                    </div>
                    <h3
                        id="cinema-shortcuts-title"
                        class="text-base font-bold text-white"
                    >
                        {{ t('player.shortcuts_title') }}
                    </h3>
                </div>
                <button
                    type="button"
                    :aria-label="t('player.close')"
                    class="text-muted-foreground rounded-xl p-2 transition-colors hover:bg-white/10 hover:text-white"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <dl class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                <div
                    v-for="shortcut in CINEMA_SHORTCUTS"
                    :key="shortcut.labelKey"
                    class="flex items-center justify-between gap-3"
                >
                    <dt class="text-ink-soft text-sm">
                        {{ t(shortcut.labelKey) }}
                    </dt>
                    <dd class="flex shrink-0 gap-1" dir="ltr">
                        <kbd
                            v-for="key in shortcut.keys"
                            :key="key"
                            class="min-w-7 rounded-md border border-white/15 bg-white/10 px-1.5 py-0.5 text-center font-mono text-xs font-bold text-white"
                        >
                            {{ key }}
                        </kbd>
                    </dd>
                </div>
            </dl>

            <label
                v-if="autoplayNext !== undefined"
                class="flex min-h-11 cursor-pointer items-center justify-between gap-3 border-t border-white/10 pt-4"
            >
                <span class="text-ink text-sm font-semibold">
                    {{ t('player.up_next_setting') }}
                </span>
                <input
                    type="checkbox"
                    role="switch"
                    class="size-5 accent-[var(--accent-500)]"
                    :checked="autoplayNext"
                    @change="
                        emit(
                            'update:autoplayNext',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
            </label>
        </div>
    </div>
</template>
