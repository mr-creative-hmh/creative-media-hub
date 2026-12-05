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
} from '@lucide/vue';
import type { PlanItem } from '@/components/organizer/OrganizerItemCorrectionModal.vue';

const props = defineProps<{
    planItems: PlanItem[];
}>();

const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'execute'): void;
    (e: 'edit-item', item: PlanItem): void;
    (e: 'reset-item', item: PlanItem): void;
    (e: 'batch-edit', items: PlanItem[]): void;
}>();

const { t, isRTL } = useI18n();

const searchQuery = ref('');
const statusFilter = ref<'all' | 'ready' | 'conflict' | 'warning' | 'skipped'>(
    'all',
);
const selectedPaths = ref<Set<string>>(new Set());
const currentPage = ref(1);
const rowsPerPage = ref(15);

watch([statusFilter, searchQuery, rowsPerPage], () => {
    currentPage.value = 1;
});

// Filtered and Searched Plan Items
const filteredItems = computed(() => {
    let items = props.planItems;

    if (statusFilter.value !== 'all') {
        items = items.filter((item) => {
            if (statusFilter.value === 'ready') return item.status === 'ready';
            if (statusFilter.value === 'conflict')
                return item.status === 'conflict';
            if (statusFilter.value === 'warning')
                return item.status === 'warning';
            if (statusFilter.value === 'skipped')
                return item.status === 'skipped';
            return true;
        });
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        items = items.filter((item) => {
            return (
                (item.clean_title &&
                    item.clean_title.toLowerCase().includes(q)) ||
                (item.source_path &&
                    item.source_path.toLowerCase().includes(q)) ||
                (item.destination_path &&
                    item.destination_path.toLowerCase().includes(q))
            );
        });
    }

    return items;
});

// Counts
const totalCount = computed(() => props.planItems.length);
const readyCount = computed(
    () => props.planItems.filter((i) => i.status === 'ready').length,
);
const conflictCount = computed(
    () => props.planItems.filter((i) => i.status === 'conflict').length,
);
const warningCount = computed(
    () => props.planItems.filter((i) => i.status === 'warning').length,
);
const skippedCount = computed(
    () => props.planItems.filter((i) => i.status === 'skipped').length,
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
                        {{ conflictCount }}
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
                        {{ skippedCount }}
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
                    :disabled="readyCount === 0"
                    @click="emit('execute')"
                >
                    <Play class="fill-current" />
                    {{ t('organizer.execute_plan_on_disk') }}
                </Button>
            </div>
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
                    @click="statusFilter = 'conflict'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'conflict'
                            ? 'border-warning-500 bg-warning-500 text-surface shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:text-foreground hover:border-warning-500/40'
                    "
                >
                    {{ t('organizer.conflicts') }} ({{ conflictCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'warning'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'warning'
                            ? 'text-surface border-orange-500 bg-orange-500 shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:text-foreground hover:border-orange-500/40'
                    "
                >
                    {{ t('organizer.warnings') }} ({{ warningCount }})
                </button>
                <button
                    type="button"
                    @click="statusFilter = 'skipped'"
                    class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-bold whitespace-nowrap tabular-nums transition active:scale-95"
                    :class="
                        statusFilter === 'skipped'
                            ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                            : 'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                    "
                >
                    {{ t('organizer.skipped') }} ({{ skippedCount }})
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

                            <!-- Detected Meta -->
                            <td class="p-3 whitespace-nowrap">
                                <OrganizerPlanItemMeta :item="item" />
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
