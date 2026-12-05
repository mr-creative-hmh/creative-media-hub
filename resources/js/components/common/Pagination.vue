<script setup lang="ts">
import { computed } from 'vue';
import PaginationBar from '@/components/common/PaginationBar.vue';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
    from?: number | null;
    to?: number | null;
    total?: number;
    currentPage?: number;
    lastPage?: number;
}>();

const { t } = useI18n();

/** Laravel's first and last links are previous / next; the ones between are the pages. */
const pages = computed(() =>
    props.links
        .slice(1, -1)
        .map((link) => ({
            label: link.label,
            active: link.active,
            href: link.url,
        })),
);

const summary = computed(() =>
    props.total && props.from && props.to
        ? t('pagination.showing_titles', {
              from: props.from,
              to: props.to,
              total: props.total,
          })
        : undefined,
);
</script>

<template>
    <PaginationBar
        v-if="links && links.length > 3"
        :summary="summary"
        :previous="{ href: links[0]?.url }"
        :next="{ href: links[links.length - 1]?.url }"
        :pages="pages"
    />
</template>
