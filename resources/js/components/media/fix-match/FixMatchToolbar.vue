<script setup lang="ts">
import {
    ArrowRightLeft,
    FileEdit,
    Hash,
    Layers,
    RefreshCw,
    Repeat,
    Search,
    SlidersHorizontal,
    Trash2,
} from '@lucide/vue';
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
            <button
                @click="emit('rename')"
                :disabled="isRenaming"
                class="border-success-500/20 bg-success-500/10 text-success-300 hover:bg-success-500/20 flex cursor-pointer items-center gap-1 rounded-xl border px-2.5 py-1.5 text-xs font-bold transition"
                :title="t('media_detail.fix_match.rename_hint')"
            >
                <RefreshCw v-if="isRenaming" class="h-3.5 w-3.5 animate-spin" />
                <FileEdit v-else class="h-3.5 w-3.5" />
                <span>{{ t('media_detail.fix_match.rename_file') }}</span>
            </button>

            <!-- Quick Re-Parse -->
            <button
                @click="emit('reparse')"
                :disabled="isSearching"
                class="flex cursor-pointer items-center gap-1 rounded-xl border border-white/10 bg-surface-overlay/80 px-2.5 py-1.5 text-xs font-medium text-ink-soft transition hover:bg-ink-faint"
                :title="t('media_detail.fix_match.reparse_hint')"
            >
                <Repeat class="text-accent-400 h-3.5 w-3.5" />
                <span>{{ t('media_detail.fix_match.reparse') }}</span>
            </button>

            <!-- Quick Convert Type -->
            <button
                @click="emit('convert')"
                :disabled="isSearching"
                class="flex cursor-pointer items-center gap-1 rounded-xl border border-white/10 bg-surface-overlay/80 px-2.5 py-1.5 text-xs font-medium text-ink-soft transition hover:bg-ink-faint"
                :title="t('media_detail.fix_match.convert_hint')"
            >
                <ArrowRightLeft class="h-3.5 w-3.5 text-accent-400" />
                <span>{{
                    isSeriesType
                        ? t('media_detail.fix_match.to_movie')
                        : t('media_detail.fix_match.to_series')
                }}</span>
            </button>

            <!-- Delete Index from Library -->
            <button
                @click="emit('delete')"
                type="button"
                class="border-danger-500/20 bg-danger-500/10 text-danger-400 hover:bg-danger-500/20 hover:text-danger-300 flex cursor-pointer items-center gap-1 rounded-xl border px-2.5 py-1.5 text-xs font-medium transition"
                :title="t('media_detail.fix_match.delete_hint')"
            >
                <Trash2 class="h-3.5 w-3.5" />
                <span>{{ t('media_detail.fix_match.delete_index') }}</span>
            </button>
        </div>
    </div>
</template>
