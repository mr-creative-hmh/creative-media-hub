<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { Button } from '@/components/ui/button';
import { Edit3, RotateCcw } from '@lucide/vue';

withDefaults(
    defineProps<{
        isManuallyEdited?: boolean;
        size?: 'icon' | 'icon-sm';
    }>(),
    {
        isManuallyEdited: false,
        size: 'icon-sm',
    },
);

const emit = defineEmits<{
    (e: 'edit'): void;
    (e: 'reset'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="flex items-center justify-center gap-1">
        <Button
            variant="ghost"
            :size="size"
            class="bg-muted/50 text-muted-foreground hover:bg-primary/20 hover:text-primary"
            :title="t('organizer.edit_this_item')"
            :aria-label="t('organizer.edit_this_item')"
            @click="emit('edit')"
        >
            <Edit3 class="size-3.5" />
        </Button>
        <Button
            v-if="isManuallyEdited"
            variant="ghost"
            :size="size"
            class="bg-muted/50 text-muted-foreground hover:bg-warning-500/20 hover:text-warning-300"
            :title="t('organizer.reset_to_original')"
            :aria-label="t('organizer.reset_to_original')"
            @click="emit('reset')"
        >
            <RotateCcw class="size-3.5" />
        </Button>
    </div>
</template>
