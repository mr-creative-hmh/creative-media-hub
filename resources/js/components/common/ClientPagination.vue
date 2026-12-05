<script setup lang="ts">
import { computed } from 'vue';
import PaginationBar from '@/components/common/PaginationBar.vue';
import { useI18n } from '@/i18n/useI18n';

const props = withDefaults(
    defineProps<{
        currentPage: number;
        totalItems: number;
        perPage: number;
        perPageOptions?: number[];
        itemLabel?: string;
        scrollToTop?: boolean;
    }>(),
    {
        scrollToTop: false,
    },
);

const emit = defineEmits<{
    (e: 'update:currentPage', page: number): void;
    (e: 'update:perPage', perPage: number): void;
}>();

const { t } = useI18n();

const safePerPage = computed(() => Math.max(1, props.perPage));

const lastPage = computed(() =>
    Math.max(1, Math.ceil(props.totalItems / safePerPage.value)),
);

const safeCurrentPage = computed(() =>
    Math.min(Math.max(1, props.currentPage), lastPage.value),
);

const shouldShow = computed(() => {
    if (props.totalItems === 0) return false;
    if (lastPage.value > 1) return true;
    if (props.perPageOptions && props.perPageOptions.length > 0) {
        return props.totalItems > Math.min(...props.perPageOptions);
    }
    return false;
});

const fromItem = computed(() => {
    if (props.totalItems === 0) return 0;
    return (safeCurrentPage.value - 1) * safePerPage.value + 1;
});

const toItem = computed(() =>
    Math.min(safeCurrentPage.value * safePerPage.value, props.totalItems),
);

const counterText = computed(() => {
    const suffix = props.itemLabel ? ` ${props.itemLabel}` : '';
    return (
        t('common.showing_range', {
            from: fromItem.value,
            to: toItem.value,
            total: props.totalItems,
        }) + suffix
    );
});

const visiblePages = computed<Array<number | '...'>>(() => {
    const total = lastPage.value;
    if (total <= 7) {
        return Array.from({ length: total }, (_, idx) => idx + 1);
    }

    const current = safeCurrentPage.value;
    const rawPages = new Set<number>([1, total]);
    for (let p = current - 1; p <= current + 1; p++) {
        if (p >= 1 && p <= total) {
            rawPages.add(p);
        }
    }

    const sorted = Array.from(rawPages).sort((a, b) => a - b);
    const result: Array<number | '...'> = [];

    for (let i = 0; i < sorted.length; i++) {
        const page = sorted[i];
        const prev = sorted[i - 1];
        if (prev !== undefined) {
            if (page - prev === 2) {
                result.push(prev + 1);
            } else if (page - prev > 2) {
                result.push('...');
            }
        }
        result.push(page);
    }

    return result;
});

const goToPage = (page: number) => {
    if (page < 1 || page > lastPage.value || page === safeCurrentPage.value) {
        return;
    }
    emit('update:currentPage', page);
    if (props.scrollToTop && typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const onPerPageChange = (event: Event) => {
    const target = event.target as HTMLSelectElement | null;
    if (!target) return;
    const nextPerPage = Number(target.value);
    if (!Number.isFinite(nextPerPage) || nextPerPage <= 0) return;
    emit('update:perPage', nextPerPage);
    if (props.scrollToTop && typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const pageItems = computed(() =>
    visiblePages.value.map((item) =>
        item === '...'
            ? { label: '...' }
            : {
                  label: String(item),
                  page: item,
                  active: item === safeCurrentPage.value,
              },
    ),
);
</script>

<template>
    <PaginationBar
        v-if="shouldShow"
        :summary="counterText"
        :previous="{ page: safeCurrentPage > 1 ? safeCurrentPage - 1 : null }"
        :next="{
            page: safeCurrentPage < lastPage ? safeCurrentPage + 1 : null,
        }"
        :pages="pageItems"
        @select="goToPage"
    >
        <template v-if="perPageOptions && perPageOptions.length > 0" #extra>
            <select
                :value="perPage"
                :aria-label="t('common.items_per_page')"
                class="cf-field border-border/80 bg-background/80 text-foreground h-10 rounded-xl border px-2.5 text-xs font-semibold tabular-nums"
                @change="onPerPageChange"
            >
                <option
                    v-for="option in perPageOptions"
                    :key="option"
                    :value="option"
                >
                    {{ t('common.per_page_option', { count: option }) }}
                </option>
            </select>
        </template>
    </PaginationBar>
</template>
