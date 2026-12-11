<script setup lang="ts">
import { Trash2, RotateCcw, Sparkles } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

const props = withDefaults(
    defineProps<{
        show: boolean;
        title: string;
        message: string;
        confirmText?: string;
        cancelText?: string;
        type?: 'danger' | 'warning' | 'info';
        size?: 'sm' | 'md' | 'lg';
        loading?: boolean;
    }>(),
    {
        confirmText: '',
        cancelText: '',
        type: 'info',
        size: 'sm',
        loading: false,
    },
);

const emit = defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
    (e: 'close'): void;
}>();

const { t } = useI18n();

const handleClose = () => {
    emit('cancel');
    emit('close');
};

const handleConfirm = () => {
    emit('confirm');
};
</script>

<template>
    <Dialog :open="show" @update:open="(v) => !v && handleClose()">
        <DialogContent
            :size="size"
            class="cf-glass-elevated border-border/80 bg-card/95 rounded-3xl border p-6 shadow-2xl"
            :class="{
                'border-destructive/40 shadow-destructive/10':
                    type === 'danger',
                'border-warning-500/40 shadow-warning-500/10':
                    type === 'warning',
                'border-primary/40 shadow-primary/10': type === 'info',
            }"
            :show-close-button="true"
        >
            <!-- Ambient Glow -->
            <div
                class="pointer-events-none absolute inset-0 overflow-hidden rounded-3xl"
                aria-hidden="true"
            >
                <div
                    class="ambient-glow absolute -end-20 -top-20 h-64 w-64 rounded-full blur-3xl"
                    :class="{
                        'bg-destructive/15': type === 'danger',
                        'bg-warning-500/15': type === 'warning',
                        'bg-primary/15': type === 'info',
                    }"
                ></div>
            </div>

            <!-- Header -->
            <div class="relative z-10 flex items-start gap-3.5">
                <div
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border"
                    :class="{
                        'border-destructive/30 bg-destructive/15 text-destructive':
                            type === 'danger',
                        'border-warning-500/30 bg-warning-500/15 text-warning-400':
                            type === 'warning',
                        'border-primary/30 bg-primary/15 text-primary':
                            type === 'info',
                    }"
                >
                    <Trash2 v-if="type === 'danger'" class="h-5 w-5" />
                    <RotateCcw v-else-if="type === 'warning'" class="h-5 w-5" />
                    <Sparkles v-else class="h-5 w-5" />
                </div>

                <div class="min-w-0 flex-1">
                    <DialogTitle
                        as="h3"
                        class="text-foreground text-base leading-tight font-extrabold"
                    >
                        {{ title }}
                    </DialogTitle>
                    <DialogDescription
                        class="text-muted-foreground mt-1.5 text-xs leading-relaxed whitespace-pre-line"
                    >
                        {{ message }}
                    </DialogDescription>
                </div>
            </div>

            <!-- Extra Slot Content -->
            <div v-if="$slots.extra || $slots.default" class="relative z-10">
                <slot name="extra" />
                <slot />
            </div>

            <!-- Footer Actions -->
            <div
                class="border-border/60 relative z-10 flex items-center justify-end gap-2.5 border-t pt-3"
            >
                <Button variant="outline" @click="handleClose">
                    {{ cancelText || t('common.cancel') }}
                </Button>

                <Button
                    :variant="type === 'danger' ? 'destructive' : 'default'"
                    :disabled="loading"
                    :aria-busy="loading ? 'true' : undefined"
                    :class="
                        type === 'warning' &&
                        'bg-warning-500 text-surface hover:bg-warning-400 shadow-warning-500/20'
                    "
                    @click="handleConfirm"
                >
                    <Spinner v-if="loading" class="size-4" />
                    {{ confirmText || t('common.confirm') }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
