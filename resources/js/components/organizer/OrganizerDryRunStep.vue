<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { Button } from '@/components/ui/button';
import DataTableCard from '@/components/common/DataTableCard.vue';
import OrganizerPlanItemMeta from '@/components/organizer/OrganizerPlanItemMeta.vue';
import OrganizerPlanStatusBadge from '@/components/organizer/OrganizerPlanStatusBadge.vue';
import OrganizerPlanRowActions from '@/components/organizer/OrganizerPlanRowActions.vue';
import {
    Search,
    CheckSquare,
    Square,
    Edit3,
    ArrowRight,
    ArrowLeft,
    Play,
    AlertCircle,
    FolderSync,
} from '@lucide/vue';
import type {
    PlanItem,
    SeriesFolderMigration,
} from '@/components/organizer/OrganizerItemCorrectionModal.vue';

const props = defineProps<{
    planItems: PlanItem[];
}>();

const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'execute'): void;
    (e: 'edit-item', item: PlanItem): void;
    (e: 'reset-item', item: PlanItem): void;
    (e: 'batch-edit', items: PlanItem[]): void;
    (e: 'quick-genre-change', item: PlanItem, genre: string): void;
}>();

const { t, isRTL } = useI18n();

const searchQuery = ref('');
const statusFilter = ref<
    'all' | 'ready' | 'collision_exists' | 'needs_review' | 'identical'
>('all');
const genreFilter = ref<string>('all');
const selectedPaths = ref<Set<string>>(new Set());
const currentPage = ref(1);
const rowsPerPage = ref(15);

const quickGenreOptions = [
    'Arabic',
    'Indian',
    'Animation',
    'Action',
    'Adventure',
    'Comedy',
    'Crime',
    'Documentary',
    'Drama',
    'Family',
    'Fantasy',
    'History',
    'Horror',
    'Music',
    'Mystery',
    'Romance',
    'Science Fiction',
    'Thriller',
    'War',
    'Western',
    'Uncategorized',
];

watch([statusFilter, genreFilter, searchQuery, rowsPerPage], () => {
    currentPage.value = 1;
});

// Unique Series folder year-range evolutions present in this plan
const seriesMigrations = computed<SeriesFolderMigration[]>(() => {
    const map = new Map<string, SeriesFolderMigration>();
    for (const item of props.planItems) {
        if (item.series_folder_migration) {
            const key = `${item.series_folder_migration.old_folder}->${item.series_folder_migration.new_folder}`;
            if (!map.has(key)) {
                map.set(key, item.series_folder_migration);
            }
        }
    }
    return Array.from(map.values());
});

// Genre distribution counts across all items
const genreDistribution = computed(() => {
    const counts = new Map<string, number>();
    for (const item of props.planItems) {
        if (item.type !== 'movie' && !item.genre) continue;
        const g = item.genre || 'Uncategorized';
        counts.set(g, (counts.get(g) ?? 0) + 1);
    }
    return Array.from(counts.entries())
        .map(([genre, count]) => ({ genre, count }))
        .sort((a, b) => b.count - a.count);
});

const sourceBadgeInfo = (item: PlanItem) => {
    const src = item.classification_source || '';
    const conf = item.classification_confidence || 'medium';
    const baseClass =
        conf === 'high'
            ? 'border-success-500/30 bg-success-500/15 text-success-300'
            : conf === 'low'
              ? 'border-warning-500/40 bg-warning-500/15 text-warning-300'
              : 'border-primary/30 bg-primary/10 text-primary';

    const labelMap: Record<string, string> = {
        pinned_manual: t('organizer.src_pinned'),
        offline_catalog: t('organizer.src_offline'),
        tmdb: 'TMDb',
        omdb: 'OMDb',
        db: t('organizer.src_db'),
        explicit: t('organizer.src_manual'),
        folder_hint: t('organizer.src_folder'),
        franchise: t('organizer.src_franchise'),
        curated_map: t('organizer.src_offline'),
        regional_arabic: t('organizer.src_regional'),
        regional_indian: t('organizer.src_regional'),
        curated_animation: t('organizer.src_offline'),
        keyword: t('organizer.src_keyword'),
        fallback: t('organizer.src_fallback'),
    };

    return {
        label: labelMap[src] || src || 'Auto',
        class: baseClass,
    };
};

// Filtered and Searched Plan Items
const filteredItems = computed(() => {
    let items = props.planItems;

    if (statusFilter.value !== 'all') {
        items = items.filter((item) => {
            if (statusFilter.value === 'ready') return item.status === 'ready';
            if (statusFilter.value === 'collision_exists') {
                return (
                    item.status === 'collision_exists' ||
                    item.status === 'conflict'
                );
            }
            if (statusFilter.value === 'needs_review') {
                return (
                    !!item.needs_review ||
                    item.genre === 'Uncategorized' ||
                    item.classification_confidence === 'low'
                );
            }
            if (statusFilter.value === 'identical') {
                return item.status === 'identical' || item.status === 'skipped';
            }
            return true;
        });
    }

    if (genreFilter.value !== 'all') {
        items = items.filter(
            (item) => (item.genre || 'Uncategorized') === genreFilter.value,
        );
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        items = items.filter((item) => {
            return (
                (item.clean_title &&
                    item.clean_title.toLowerCase().includes(q)) ||
                (item.genre && item.genre.toLowerCase().includes(q)) ||
                (item.source_path &&
                    item.source_path.toLowerCase().includes(q)) ||
                (item.destination_path &&
                    item.destination_path.toLowerCase().includes(q))
            );
        });
    }

    return items;
});

// Counts matching real backend statuses
const totalCount = computed(() => props.planItems.length);
const readyCount = computed(
    () => props.planItems.filter((i) => i.status === 'ready').length,
);
const collisionCount = computed(
    () =>
        props.planItems.filter(
            (i) => i.status === 'collision_exists' || i.status === 'conflict',
        ).length,
);
const needsReviewCount = computed(
    () =>
        props.planItems.filter(
            (i) =>
                !!i.needs_review ||
                i.genre === 'Uncategorized' ||
                i.classification_confidence === 'low',
        ).length,
);
const identicalCount = computed(
    () =>
        props.planItems.filter(
            (i) => i.status === 'identical' || i.status === 'skipped',
        ).length,
);

// Pagination
const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * rowsPerPage.value;
    return filteredItems.value.slice(start, start + rowsPerPage.value);
});

// Selection helpers keyed by source_path so selections hold across pagination & filters
const isAllSelected = computed(() => {
    return (
        filteredItems.value.length > 0 &&
        filteredItems.value.every((i) => selectedPaths.value.has(i.source_path))
    );
});

const toggleSelectAll = () => {
    const next = new Set(selectedPaths.value);
    if (isAllSelected.value) {
        filteredItems.value.forEach((i) => next.delete(i.source_path));
    } else {
        filteredItems.value.forEach((i) => next.add(i.source_path));
    }
    selectedPaths.value = next;
};

const toggleSelectRow = (sourcePath: string) => {
    const next = new Set(selectedPaths.value);
    if (next.has(sourcePath)) {
        next.delete(sourcePath);
    } else {
        next.add(sourcePath);
    }
    selectedPaths.value = next;
};

const handleBatchEdit = () => {
    const selected = filteredItems.value.filter((i) =>
        selectedPaths.value.has(i.source_path),
    );
    if (selected.length > 0) {
        emit('batch-edit', selected);
    }
};
</script>

<template>
    <div class="space-y-6">
        <!-- Summary Stats Card -->
        <div
            class="cf-glass border-border/80 flex flex-col justify-between gap-4 rounded-3xl border p-6 backdrop-blur-xl md:flex-row md:items-center"
        >
            <div class="grid flex-1 grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="cf-glass border-border/70 rounded-2xl border p-4">
                    <div
                        class="text-muted-foreground text-xs font-semibold tracking-wider uppercase"
                    >
                        {{ t('organizer.total_items') }}
                    </div>
                    <div
                        class="text-foreground mt-1 text-xl font-black tabular-nums"
                    >
                        {{ totalCount }}
                    </div>
                </div>
                <div
                    class="border-success-500/25 bg-success-500/10 rounded-2xl border p-4"
                >
                    <div
                        class="text-success-400 text-xs font-semibold tracking-wider uppercase"
                    >
                        {{ t('common.ready') }}
                    </div>
                    <div
                        class="text-success-300 mt-1 text-xl font-black tabular-nums"
                    >
                        {{ readyCount }}
                    </div>
                </div>
                <div
                    class="border-warning-500/25 bg-warning-500/10 rounded-2xl border p-4"
                >
                    <div
                        class="text-warning-400 text-xs font-semibold tracking-wider uppercase"
                    >
                        {{ t('organizer.conflicts') }}
                    </div>
                    <div
                        class="text-warning-300 mt-1 text-xl font-black tabular-nums"
                    >
                        {{ collisionCount }}
                    </div>
                </div>
                <div class="cf-glass border-border/70 rounded-2xl border p-4">
                    <div
                        class="text-muted-foreground text-xs font-semibold tracking-wider uppercase"
                    >
                        {{ t('organizer.skipped') }}
                    </div>
                    <div
                        class="text-muted-foreground mt-1 text-xl font-black tabular-nums"
                    >
                        {{ identicalCount }}
                    </div>
                </div>
            </div>

            <!-- Action buttons -->
            <div class="flex shrink-0 items-center gap-3">
                <Button variant="outline" size="lg" @click="emit('back')">
                    <ArrowLeft v-if="!isRTL" />
                    <ArrowRight v-else />
                    {{ t('organizer.back_to_settings') }}
                </Button>
                <Button
                    variant="gradient"
                    size="lg"
                    :disabled="readyCount === 0 && collisionCount === 0"
                    @click="emit('execute')"
                >
                    <Play class="fill-current" />
                    {{ t('organizer.execute_plan_on_disk') }}
                </Button>
            </div>
        </div>

        <!-- Series Year-Range Folder Evolution Banner -->
        <div
            v-if="seriesMigrations.length > 0"
            class="border-primary/35 bg-primary/10 space-y-2 rounded-3xl border p-4"
        >
            <div class="flex items-center gap-2 text-xs font-extrabold">
                <FolderSync class="text-primary size-4" />
                <span class="text-foreground">
                    {{
                        t('organizer.series_evolution_banner_title', {
                            count: seriesMigrations.length,
                        })
                    }}
                </span>
            </div>
            <div class="flex flex-wrap gap-2">
                <div
                    v-for="mig in seriesMigrations"
                    :key="mig.old_folder"
                    class="cf-glass border-border/80 flex items-center gap-2 rounded-xl border px-3 py-1.5 font-mono text-xs"
                >
                    <span class="text-muted-foreground">{{
                        mig.old_label
                    }}</span>
                    <ArrowRight class="text-primary size-3.5" />
                    <span class="text-primary font-bold">{{
                        mig.new_label
                    }}</span>
                    <span class="text-muted-foreground text-2xs font-sans">
                        ({{ mig.affected_episodes_count }} ep /
                        {{ mig.affected_subtitles_count }} sub)
                    </span>
                </div>
            </div>
        </div>

        <!-- Genre Distribution Summary Bar -->
        <div
            v-if="genreDistribution.length > 0"
            class="cf-glass border-border/70 flex flex-wrap items-center gap-1.5 rounded-2xl border p-3"
        >
            <span
                class="text-muted-foreground me-1 text-xs font-bold tracking-wider uppercase"
            >
                {{ t('organizer.genre_distribution') }}:
            </span>
            <button
                type="button"
                @click="genreFilter = 'all'"
                class="cursor-pointer rounded-full border px-2.5 py-1 text-xs font-bold tabular-nums transition"
                :class="
                    genreFilter === 'all'
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border/70 text-muted-foreground hover:text-foreground'
                "
            >
                {{ t('organizer.all') }}
            </button>
            <button
                v-for="gItem in genreDistribution"
                :key="gItem.genre"
                type="button"
                @click="
                    genreFilter =
                        genreFilter === gItem.genre ? 'all' : gItem.genre
                "
                class="cursor-pointer rounded-full border px-2.5 py-1 text-xs font-bold tabular-nums transition"
                :class="
                    genreFilter === gItem.genre
                        ? 'border-primary bg-primary text-primary-foreground'
                        : gItem.genre === 'Uncategorized'
                          ? 'border-warning-500/40 bg-warning-500/15 text-warning-300'
                          : 'border-border/70 bg-muted/30 text-muted-foreground hover:text-foreground'
                "
            >
                {{ gItem.genre }} ({{ gItem.count }})
            </button>
        </div>

        <!-- Filter & Search Toolbar -->
        <div
            class="flex flex-col justify-between gap-3 md:flex-row md:items-center"
        >
            <!-- Filter Pills -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                <button
                    type="button"
                    @click="statusFilter = 'all'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'all'
                            ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                    "
                >
                    {{ t('organizer.all') }} ({{ totalCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'ready'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'ready'
                            ? 'border-success-500 bg-success-500 text-surface shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:text-foreground hover:border-success-500/40'
                    "
                >
                    {{ t('common.ready') }} ({{ readyCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'collision_exists'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'collision_exists'
                            ? 'border-warning-500 bg-warning-500 text-surface shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:text-foreground hover:border-warning-500/40'
                    "
                >
                    {{ t('organizer.conflicts') }} ({{ collisionCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'needs_review'"
                    class="flex min-h-9 cursor-pointer items-center gap-1 rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'needs_review'
                            ? 'text-surface border-orange-500 bg-orange-500 shadow-xs'
                            : needsReviewCount > 0
                              ? 'border-orange-500/40 bg-orange-500/15 text-orange-300 hover:bg-orange-500/25'
                              : 'cf-glass border-border/80 text-muted-foreground hover:text-foreground'
                    "
                >
                    <AlertCircle class="size-3.5" />
                    {{ t('organizer.needs_review') }} ({{ needsReviewCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'identical'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'identical'
                            ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                    "
                >
                    {{ t('organizer.skipped') }} ({{ identicalCount }})
                </button>
            </div>

            <!-- Search Bar & Batch Edit Trigger -->
            <div class="flex items-center gap-2">
                <Button
                    v-if="selectedPaths.size > 0"
                    class="tabular-nums"
                    @click="handleBatchEdit"
                >
                    <Edit3 class="size-3.5" />
                    {{
                        t('organizer.batch_edit_count', {
                            count: selectedPaths.size,
                        })
                    }}
                </Button>

                <div class="relative w-full sm:w-64">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                    />
                    <input
                        v-model="searchQuery"
                        type="text"
                        :placeholder="t('organizer.search_title_or_path')"
                        class="cf-field placeholder:text-muted-foreground w-full ps-9 pe-4 text-xs"
                    />
                </div>
            </div>
        </div>

        <!-- Dry Run Interactive Table -->
        <div
            class="cf-table-wrapper cf-glass border-border/80 overflow-hidden rounded-3xl border shadow-2xl backdrop-blur-xl"
        >
            <div class="hidden overflow-x-auto sm:block">
                <table
                    class="cf-table w-full border-collapse text-start text-xs"
                >
                    <thead
                        class="border-border/70 bg-muted/30 text-muted-foreground border-b font-bold tracking-wider uppercase"
                    >
                        <tr>
                            <th class="w-10 p-3 text-center">
                                <button
                                    :aria-label="t('common.select_all')"
                                    :aria-pressed="isAllSelected"
                                    type="button"
                                    @click="toggleSelectAll"
                                    class="text-muted-foreground hover:text-foreground cursor-pointer"
                                >
                                    <CheckSquare
                                        v-if="isAllSelected"
                                        class="text-primary h-4 w-4"
                                    />
                                    <Square v-else class="h-4 w-4" />
                                </button>
                            </th>
                            <th class="p-3 text-start">
                                {{ t('organizer.original_file') }}
                            </th>
                            <th class="p-3 text-start">
                                {{ t('organizer.detected_info') }}
                            </th>
                            <th class="p-3 text-start">
                                {{ t('organizer.proposed_destination') }}
                            </th>
                            <th class="w-28 p-3 text-center">
                                {{ t('common.status') }}
                            </th>
                            <th class="w-24 p-3 text-center">
                                {{ t('organizer.actions') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-border/50 divide-y">
                        <tr
                            v-for="item in paginatedItems"
                            :key="item.source_path"
                            class="group transition-colors hover:bg-white/[0.02]"
                            :class="{
                                'bg-primary/[0.06]': selectedPaths.has(
                                    item.source_path,
                                ),
                            }"
                        >
                            <!-- Select checkbox -->
                            <td class="p-3 text-center">
                                <button
                                    :aria-label="t('common.select_item')"
                                    :aria-pressed="
                                        selectedPaths.has(item.source_path)
                                    "
                                    type="button"
                                    @click="toggleSelectRow(item.source_path)"
                                    class="text-muted-foreground hover:text-foreground cursor-pointer"
                                >
                                    <CheckSquare
                                        v-if="
                                            selectedPaths.has(item.source_path)
                                        "
                                        class="text-primary h-4 w-4"
                                    />
                                    <Square v-else class="h-4 w-4" />
                                </button>
                            </td>

                            <!-- Source Path -->
                            <td
                                class="text-muted-foreground max-w-xs truncate p-3 font-mono text-xs"
                                :title="item.source_path"
                            >
                                {{ item.source_path }}
                            </td>

                            <!-- Detected Meta + Classification Source + Inline Multi-Genre Picker -->
                            <td class="space-y-1.5 p-3">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <OrganizerPlanItemMeta :item="item" />
                                    <span
                                        v-if="item.classification_source"
                                        class="text-2xs rounded border px-1.5 py-0.5 font-bold"
                                        :class="sourceBadgeInfo(item).class"
                                        :title="
                                            item.classification_reason || ''
                                        "
                                    >
                                        {{ sourceBadgeInfo(item).label }}
                                    </span>
                                    <span
                                        v-if="item.series_folder_migration"
                                        class="border-primary/35 bg-primary/15 text-primary text-2xs rounded border px-1.5 py-0.5 font-mono font-bold"
                                    >
                                        {{
                                            item.series_folder_migration
                                                .old_label
                                        }}
                                        &rarr;
                                        {{
                                            item.series_folder_migration
                                                .new_label
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="item.type === 'movie'"
                                    class="flex flex-wrap items-center gap-1"
                                >
                                    <select
                                        :aria-label="
                                            t('organizer.quick_genre_select')
                                        "
                                        :value="item.genre || 'Uncategorized'"
                                        @change="
                                            emit(
                                                'quick-genre-change',
                                                item,
                                                (
                                                    $event.target as HTMLSelectElement
                                                ).value,
                                            )
                                        "
                                        class="cf-field h-7 rounded-lg px-2 py-0.5 text-xs font-bold"
                                    >
                                        <option
                                            v-for="gOpt in quickGenreOptions"
                                            :key="gOpt"
                                            :value="gOpt"
                                        >
                                            {{ gOpt }}
                                        </option>
                                    </select>
                                    <button
                                        v-for="cand in (
                                            item.genre_candidates ?? []
                                        )
                                            .filter(
                                                (c) => c.genre !== item.genre,
                                            )
                                            .slice(0, 3)"
                                        :key="cand.genre"
                                        type="button"
                                        @click="
                                            emit(
                                                'quick-genre-change',
                                                item,
                                                cand.genre,
                                            )
                                        "
                                        class="border-border/70 bg-muted/30 text-muted-foreground hover:border-primary/40 hover:text-primary text-2xs cursor-pointer rounded border px-1.5 py-0.5 font-semibold transition"
                                        :title="
                                            t('organizer.switch_to_alt_genre')
                                        "
                                    >
                                        {{ cand.genre }}
                                    </button>
                                </div>
                            </td>

                            <!-- Destination Path Preview -->
                            <td
                                class="text-foreground max-w-sm truncate p-3 font-mono text-xs"
                                :title="item.destination_path"
                            >
                                <span
                                    v-if="item.is_manually_edited"
                                    class="border-warning-500/30 bg-warning-500/20 text-warning-300 text-2xs me-1 rounded border px-1.5 py-0.5 font-bold"
                                >
                                    {{ t('organizer.edited') }}
                                </span>
                                {{ item.destination_path }}
                            </td>

                            <!-- Status Badge -->
                            <td class="p-3 text-center">
                                <OrganizerPlanStatusBadge
                                    :status="item.status"
                                />
                            </td>

                            <!-- Actions -->
                            <td class="p-3 text-center">
                                <OrganizerPlanRowActions
                                    :is-manually-edited="
                                        !!item.is_manually_edited
                                    "
                                    @edit="emit('edit-item', item)"
                                    @reset="emit('reset-item', item)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Stacked cards (phones) -->
            <div class="sm:hidden">
                <div
                    class="border-border/70 bg-muted/30 flex items-center gap-2 border-b px-2 py-1"
                >
                    <button
                        :aria-label="t('common.select_all')"
                        :aria-pressed="isAllSelected"
                        type="button"
                        @click="toggleSelectAll"
                        class="text-muted-foreground hover:text-foreground flex size-11 cursor-pointer items-center justify-center"
                    >
                        <CheckSquare
                            v-if="isAllSelected"
                            class="text-primary h-4 w-4"
                        />
                        <Square v-else class="h-4 w-4" />
                    </button>
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                    >
                        {{ t('common.select_all') }}
                    </span>
                </div>
                <ul class="space-y-3 p-3">
                    <li v-for="item in paginatedItems" :key="item.source_path">
                        <DataTableCard
                            :class="
                                selectedPaths.has(item.source_path)
                                    ? 'border-primary/50 bg-primary/[0.06] gap-3 p-4'
                                    : 'gap-3 p-4'
                            "
                        >
                            <template #header>
                                <div class="flex items-start gap-1">
                                    <button
                                        :aria-label="t('common.select_item')"
                                        :aria-pressed="
                                            selectedPaths.has(item.source_path)
                                        "
                                        type="button"
                                        @click="
                                            toggleSelectRow(item.source_path)
                                        "
                                        class="text-muted-foreground hover:text-foreground -ms-3 -mt-3 flex size-11 shrink-0 cursor-pointer items-center justify-center"
                                    >
                                        <CheckSquare
                                            v-if="
                                                selectedPaths.has(
                                                    item.source_path,
                                                )
                                            "
                                            class="text-primary h-4 w-4"
                                        />
                                        <Square v-else class="h-4 w-4" />
                                    </button>
                                    <OrganizerPlanItemMeta
                                        :item="item"
                                        class="min-w-0"
                                    />
                                </div>
                            </template>
                            <template #badge>
                                <OrganizerPlanStatusBadge
                                    :status="item.status"
                                />
                            </template>
                            <dl class="space-y-2 text-xs">
                                <div class="min-w-0">
                                    <dt
                                        class="text-muted-foreground text-2xs font-bold tracking-wider uppercase"
                                    >
                                        {{ t('organizer.original_file') }}
                                    </dt>
                                    <dd
                                        class="text-muted-foreground font-mono break-all"
                                    >
                                        {{ item.source_path }}
                                    </dd>
                                </div>
                                <div class="min-w-0">
                                    <dt
                                        class="text-muted-foreground text-2xs font-bold tracking-wider uppercase"
                                    >
                                        {{
                                            t('organizer.proposed_destination')
                                        }}
                                    </dt>
                                    <dd
                                        class="text-foreground font-mono break-all"
                                    >
                                        <span
                                            v-if="item.is_manually_edited"
                                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 text-2xs me-1 rounded border px-1.5 py-0.5 font-bold"
                                        >
                                            {{ t('organizer.edited') }}
                                        </span>
                                        {{ item.destination_path }}
                                    </dd>
                                </div>
                            </dl>
                            <template #footer>
                                <OrganizerPlanRowActions
                                    size="icon"
                                    class="ms-auto"
                                    :is-manually-edited="
                                        !!item.is_manually_edited
                                    "
                                    @edit="emit('edit-item', item)"
                                    @reset="emit('reset-item', item)"
                                />
                            </template>
                        </DataTableCard>
                    </li>
                </ul>
            </div>

            <!-- Pagination Bar -->
            <div class="border-border/70 border-t p-4">
                <ClientPagination
                    :current-page="currentPage"
                    :total-items="filteredItems.length"
                    :per-page="rowsPerPage"
                    :per-page-options="[15, 30, 50]"
                    @update:current-page="currentPage = $event"
                    @update:per-page="rowsPerPage = $event"
                />
            </div>
        </div>
    </div>
</template>
