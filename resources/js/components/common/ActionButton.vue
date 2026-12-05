<script setup lang="ts">
import {
    AlertCircle,
    Check,
    Download,
    Save,
    Send,
    Sparkles,
    Trash2,
    Upload,
} from '@lucide/vue';
import type { Component, HTMLAttributes } from 'vue';
import { computed, onBeforeUnmount, ref, useSlots, watch } from 'vue';
import { Button, type ButtonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { ActionPreset, ActionState } from '@/composables/useActionState';
import { useLocale } from '@/composables/useLocale';
import { actionOutcome } from '@/lib/actionOutcome';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        state?: ActionState;
        loading?: boolean;
        autoSuccess?: boolean;
        action?: ActionPreset;
        icon?: Component;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
        type?: 'button' | 'submit' | 'reset';
        disabled?: boolean;
        /**
         * The button's name. Shown as text, except on icon sizes and below the `collapse`
         * breakpoint, where it becomes the aria-label and tooltip instead.
         */
        label?: string;
        /** Show only the icon below this breakpoint (secondary toolbar actions on phones). */
        collapse?: 'sm' | 'md' | 'lg';
        loadingText?: string;
        successText?: string;
        errorText?: string;
        progress?: number | null;
        successDurationMs?: number;
        errorDurationMs?: number;
        class?: HTMLAttributes['class'];
        onClick?: (event: MouseEvent) => unknown;
    }>(),
    {
        state: undefined,
        loading: false,
        autoSuccess: false,
        action: 'default',
        icon: undefined,
        variant: 'default',
        size: 'default',
        type: 'button',
        disabled: false,
        label: undefined,
        collapse: undefined,
        loadingText: undefined,
        successText: undefined,
        errorText: undefined,
        progress: null,
        successDurationMs: 1800,
        errorDurationMs: 2400,
        class: undefined,
        onClick: undefined,
    },
);

const slots = useSlots();
const { t } = useLocale();

const internalState = ref<ActionState>('idle');
let tempTimer: ReturnType<typeof setTimeout> | null = null;

function clearTempTimer(): void {
    if (tempTimer !== null) {
        clearTimeout(tempTimer);
        tempTimer = null;
    }
}

function triggerTempState(next: 'success' | 'error', durationMs: number): void {
    clearTempTimer();
    internalState.value = next;
    if (durationMs > 0) {
        tempTimer = setTimeout(() => {
            internalState.value = 'idle';
            tempTimer = null;
        }, durationMs);
    }
}

watch(
    () => props.loading,
    (next, prev) => {
        if (
            props.autoSuccess &&
            prev === true &&
            next === false &&
            !props.state
        ) {
            triggerTempState('success', props.successDurationMs);
        }
    },
);

onBeforeUnmount(() => {
    clearTempTimer();
});

const effectiveState = computed<ActionState>(() => {
    if (props.state !== undefined) {
        return props.state;
    }
    if (internalState.value !== 'idle') {
        return internalState.value;
    }
    if (props.loading) {
        return 'loading';
    }
    return 'idle';
});

const isIconSize = computed(
    () =>
        props.size === 'icon' ||
        props.size === 'icon-sm' ||
        props.size === 'icon-lg',
);

const isIconOnly = computed(() => isIconSize.value && !slots.default);

/** Icon-only (always, or on small screens): the label still names the button. */
const accessibleLabel = computed(() =>
    props.label && (isIconOnly.value || props.collapse)
        ? props.label
        : undefined,
);

const collapseClass = computed(
    () =>
        ({
            sm: 'hidden sm:inline',
            md: 'hidden md:inline',
            lg: 'hidden lg:inline',
        })[props.collapse ?? 'sm'],
);

const presetConfig = computed(() => {
    switch (props.action) {
        case 'save':
            return {
                icon: Save,
                loading: t('common.actionStates.saving'),
                success: t('common.actionStates.saved'),
                error: t('common.actionStates.saveFailed'),
            };
        case 'download':
            return {
                icon: Download,
                loading: t('common.actionStates.downloading'),
                success: t('common.actionStates.downloaded'),
                error: t('common.actionStates.downloadFailed'),
            };
        case 'generate':
            return {
                icon: Sparkles,
                loading: t('common.actionStates.generating'),
                success: t('common.actionStates.generated'),
                error: t('common.actionStates.failed'),
            };
        case 'upload':
            return {
                icon: Upload,
                loading: t('common.actionStates.uploading'),
                success: t('common.actionStates.uploaded'),
                error: t('common.actionStates.uploadFailed'),
            };
        case 'send':
            return {
                icon: Send,
                loading: t('common.actionStates.sending'),
                success: t('common.actionStates.sent'),
                error: t('common.actionStates.sendFailed'),
            };
        case 'delete':
            return {
                icon: Trash2,
                loading: t('common.actionStates.deleting'),
                success: t('common.actionStates.deleted'),
                error: t('common.actionStates.deleteFailed'),
            };
        case 'default':
        default:
            return {
                icon: undefined,
                loading: t('common.actionStates.processing'),
                success: t('common.actionStates.done'),
                error: t('common.actionStates.failed'),
            };
    }
});

const idleIcon = computed(() => props.icon ?? presetConfig.value.icon);

const resolvedLoadingText = computed(() => {
    // A plain action keeps its own name while busy; "Processing" only when it has none.
    const base =
        props.loadingText ??
        (props.action === 'default' && props.label
            ? props.label
            : presetConfig.value.loading);
    if (
        props.progress !== null &&
        props.progress !== undefined &&
        Number.isFinite(props.progress)
    ) {
        const clamped = Math.max(0, Math.min(100, Math.round(props.progress)));
        return `${base} ${clamped}%`;
    }
    return base;
});

const resolvedSuccessText = computed(
    () => props.successText ?? presetConfig.value.success,
);

const resolvedErrorText = computed(
    () => props.errorText ?? presetConfig.value.error,
);

const liveAnnouncement = computed(() => {
    if (effectiveState.value === 'loading') {
        return resolvedLoadingText.value;
    }
    if (effectiveState.value === 'success') {
        return resolvedSuccessText.value;
    }
    if (effectiveState.value === 'error') {
        return resolvedErrorText.value;
    }
    return '';
});

function isPromiseLike(value: unknown): value is PromiseLike<unknown> {
    return (
        value !== null &&
        (typeof value === 'object' || typeof value === 'function') &&
        'then' in value &&
        typeof (value as PromiseLike<unknown>).then === 'function'
    );
}

async function handleClick(event: MouseEvent): Promise<void> {
    if (props.disabled || effectiveState.value === 'loading') {
        return;
    }
    if (!props.onClick) {
        return;
    }

    const result = props.onClick(event);
    if (!isPromiseLike(result)) {
        return;
    }

    if (props.state === undefined) {
        clearTempTimer();
        internalState.value = 'loading';
    }

    try {
        const outcome = actionOutcome(await result);
        if (props.state === undefined) {
            triggerTempState(
                outcome,
                outcome === 'error'
                    ? props.errorDurationMs
                    : props.successDurationMs,
            );
        }
    } catch {
        if (props.state === undefined) {
            triggerTempState('error', props.errorDurationMs);
        }
    }
}
</script>

<template>
    <Button
        :type="type"
        :variant="variant"
        :size="size"
        :disabled="disabled || effectiveState === 'loading'"
        :aria-busy="effectiveState === 'loading' ? 'true' : undefined"
        :aria-label="accessibleLabel"
        :title="accessibleLabel"
        :data-action-state="effectiveState"
        :class="
            cn(
                'group relative overflow-hidden',
                effectiveState === 'error' &&
                    'animate-shake ring-destructive/30 ring-2',
                effectiveState === 'success' &&
                    variant !== 'destructive' &&
                    'ring-success-500/25 ring-2',
                props.class,
            )
        "
        @click="handleClick"
    >
        <span class="grid place-items-center">
            <!-- Idle Layer -->
            <span
                :aria-hidden="effectiveState !== 'idle' ? 'true' : undefined"
                :class="
                    cn(
                        'col-start-1 row-start-1 inline-flex items-center justify-center gap-2 transition duration-150',
                        effectiveState === 'idle'
                            ? 'scale-100 opacity-100'
                            : 'pointer-events-none scale-95 opacity-0 select-none',
                    )
                "
            >
                <component
                    :is="idleIcon"
                    v-if="idleIcon && !slots.icon"
                    :class="
                        cn(
                            'size-4 shrink-0 transition-transform duration-150 motion-reduce:transform-none',
                            action === 'download' &&
                                'group-hover:translate-y-0.5',
                        )
                    "
                    aria-hidden="true"
                />
                <slot name="icon" />
                <slot>
                    <span
                        v-if="label && !isIconOnly"
                        :class="collapse ? collapseClass : undefined"
                        >{{ label }}</span
                    >
                </slot>
            </span>

            <!-- Loading Layer -->
            <span
                :aria-hidden="effectiveState !== 'loading' ? 'true' : undefined"
                :class="
                    cn(
                        'col-start-1 row-start-1 inline-flex items-center justify-center gap-2 transition duration-150',
                        effectiveState === 'loading'
                            ? 'scale-100 opacity-100'
                            : 'pointer-events-none scale-95 opacity-0 select-none',
                    )
                "
            >
                <Spinner class="size-4 shrink-0" />
                <span
                    v-if="!isIconOnly"
                    class="tabular-nums"
                    :class="collapse ? collapseClass : undefined"
                >
                    {{ resolvedLoadingText }}
                </span>
            </span>

            <!-- Success Layer -->
            <span
                :aria-hidden="effectiveState !== 'success' ? 'true' : undefined"
                :class="
                    cn(
                        'col-start-1 row-start-1 inline-flex items-center justify-center gap-2 transition duration-150',
                        effectiveState === 'success'
                            ? 'scale-100 opacity-100'
                            : 'pointer-events-none scale-95 opacity-0 select-none',
                    )
                "
            >
                <Check class="size-4 shrink-0" aria-hidden="true" />
                <span
                    v-if="!isIconOnly"
                    :class="collapse ? collapseClass : undefined"
                    >{{ resolvedSuccessText }}</span
                >
            </span>

            <!-- Error Layer -->
            <span
                :aria-hidden="effectiveState !== 'error' ? 'true' : undefined"
                :class="
                    cn(
                        'col-start-1 row-start-1 inline-flex items-center justify-center gap-2 transition duration-150',
                        effectiveState === 'error'
                            ? 'scale-100 opacity-100'
                            : 'pointer-events-none scale-95 opacity-0 select-none',
                    )
                "
            >
                <AlertCircle class="size-4 shrink-0" aria-hidden="true" />
                <span
                    v-if="!isIconOnly"
                    :class="collapse ? collapseClass : undefined"
                    >{{ resolvedErrorText }}</span
                >
            </span>
        </span>

        <span class="sr-only" aria-live="polite">
            {{ liveAnnouncement }}
        </span>
    </Button>
</template>
