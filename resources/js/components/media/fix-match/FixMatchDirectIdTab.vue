<script setup lang="ts">
import { Wand2 } from '@lucide/vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    isSearching: boolean;
}>();

const directIdInput = defineModel<string>('directIdInput', { required: true });

const emit = defineEmits<{
    (e: 'lookup'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="space-y-4">
        <div
            class="border-accent-500/20 bg-accent-500/5 text-ink-soft rounded-2xl border p-4 text-xs leading-relaxed"
        >
            <p class="text-accent-400 mb-1 font-semibold">
                {{ t('media_detail.fix_match.direct_id_title') }}
            </p>
            <p>
                {{ t('media_detail.fix_match.direct_id_hint') }}
            </p>
        </div>

        <div>
            <label
                class="text-muted-foreground mb-1.5 block text-xs font-medium"
                >{{ t('media_detail.fix_match.direct_id_label') }}</label
            >
            <div class="flex items-center gap-2">
                <input
                    v-model="directIdInput"
                    @keyup.enter="emit('lookup')"
                    type="text"
                    placeholder="e.g. 27205 or tt1375666"
                    class="cf-field flex-1 px-3.5 font-mono text-sm tabular-nums"
                />
                <ActionButton
                    :icon="Wand2"
                    :label="t('media_detail.fix_match.fetch_apply')"
                    :loading="isSearching"
                    @click="emit('lookup')"
                />
            </div>
        </div>
    </div>
</template>
