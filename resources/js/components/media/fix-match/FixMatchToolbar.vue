<script setup lang="ts">
import {
    ArrowRightLeft,
    FileEdit,
    Hash,
    Layers,
    ListOrdered,
    Repeat,
    Search,
    SlidersHorizontal,
    Trash2,
} from '@lucide/vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { useI18n } from '@/i18n/useI18n';
import type { FixMatchTab } from './types';

defineProps<{
    isSeriesType: boolean;
    isRenaming: boolean;
    isSearching: boolean;
}>();

const activeTab = defineModel<FixMatchTab>('activeTab', { required: true });

const emit = defineEmits<{
    (e: 'open-collection'): void;
    (e: 'rename'): void;
    (e: 'reparse'): void;
    (e: 'convert'): void;
    (e: 'delete'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div
        class="border-border/60 flex shrink-0 flex-wrap items-center justify-between gap-2 border-b pb-2"
    >
        <div
            class="border-border/80 bg-card/70 grid w-full grid-cols-2 gap-1.5 rounded-2xl border p-1 sm:flex sm:w-auto sm:items-center"
        >
            <button
                type="button"
                @click="activeTab = 'search'"
                class="tap-area-y flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition sm:justify-start"
                :class="
                    activeTab === 'search'
                        ? 'bg-primary text-primary-foreground font-bold shadow-md'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <Search class="size-3.5" />
                <span>{{ t('media_detail.fix_match.tab_search') }}</span>
            </button>
            <button
                type="button"
                @click="activeTab = 'direct_id'"
                class="tap-area-y flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition sm:justify-start"
                :class="
                    activeTab === 'direct_id'
                        ? 'bg-primary text-primary-foreground font-bold shadow-md'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <Hash class="size-3.5" />
                <span>{{ t('media_detail.fix_match.tab_direct_id') }}</span>
            </button>
            <button
                type="button"
                @click="activeTab = 'manual'"
                class="tap-area-y flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition sm:justify-start"
                :class="
                    activeTab === 'manual'
                        ? 'bg-primary text-primary-foreground font-bold shadow-md'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <SlidersHorizontal class="size-3.5" />
                <span>{{ t('media_detail.fix_match.tab_manual') }}</span>
            </button>
            <button
                v-if="isSeriesType"
                type="button"
                @click="activeTab = 'episodes'"
                class="tap-area-y flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition sm:justify-start"
                :class="
                    activeTab === 'episodes'
                        ? 'bg-primary text-primary-foreground font-bold shadow-md'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <ListOrdered class="size-3.5" />
                <span>{{ t('media_detail.fix_match.tab_episodes') }}</span>
            </button>
            <button
                v-if="!isSeriesType"
                type="button"
                @click="emit('open-collection')"
                class="tap-area-y flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition sm:justify-start"
                :class="
                    activeTab === 'collection'
                        ? 'bg-primary text-primary-foreground font-bold shadow-md'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <Layers class="size-3.5" />
                <span>{{ t('media_detail.fix_match.tab_collection') }}</span>
            </button>
        </div>

        <!-- Quick Action Tools -->
        <div
            class="grid w-full grid-cols-4 gap-1.5 sm:flex sm:w-auto sm:items-center"
        >
            <!-- Rename Physical File -->
            <ActionButton
                variant="outline"
                size="sm"
                collapse="sm"
                :icon="FileEdit"
                :label="t('media_detail.fix_match.rename_file')"
                :loading-text="t('media_detail.fix_match.rename_file')"
                :loading="isRenaming"
                :title="t('media_detail.fix_match.rename_hint')"
                @click="emit('rename')"
            />

            <!-- Quick Re-Parse -->
            <ActionButton
                variant="outline"
                size="sm"
                collapse="sm"
                :icon="Repeat"
                :label="t('media_detail.fix_match.reparse')"
                :disabled="isSearching"
                :title="t('media_detail.fix_match.reparse_hint')"
                @click="emit('reparse')"
            />

            <!-- Quick Convert Type -->
            <ActionButton
                variant="outline"
                size="sm"
                collapse="sm"
                :icon="ArrowRightLeft"
                :label="
                    isSeriesType
                        ? t('media_detail.fix_match.to_movie')
                        : t('media_detail.fix_match.to_series')
                "
                :disabled="isSearching"
                :title="t('media_detail.fix_match.convert_hint')"
                @click="emit('convert')"
            />

            <!-- Delete Index from Library -->
            <ActionButton
                variant="destructive"
                size="sm"
                collapse="sm"
                :icon="Trash2"
                :label="t('media_detail.fix_match.delete_index')"
                :title="t('media_detail.fix_match.delete_hint')"
                @click="emit('delete')"
            />
        </div>
    </div>
</template>
