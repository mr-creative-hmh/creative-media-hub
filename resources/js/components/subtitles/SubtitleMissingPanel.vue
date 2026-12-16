<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import TableRowSkeleton from '@/components/common/skeletons/TableRowSkeleton.vue';
import { Button } from '@/components/ui/button';
import { useSubtitleBatchAcquire } from '@/composables/useSubtitleBatchAcquire';
import { useToast } from '@/composables/useToast';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    download as downloadSubtitleRoute,
    generateArabic as generateArabicRoute,
} from '@/routes/api/subtitles';
import type { MissingSubtitleItem } from '@/types/subtitles';
import {
    Check,
    CheckCheck,
    Download,
    Loader2,
    Search,
    Sparkles,
    X,
} from '@lucide/vue';

const props = defineProps<{
    items?: MissingSubtitleItem[];
}>();

const emit = defineEmits<{
    (e: 'open-picker', item: MissingSubtitleItem, lang: 'ar' | 'en'): void;
    (e: 'updated'): void;
}>();

const { t } = useI18n();
const toast = useToast();
const {
    batchStatus,
    isBatchRunning,
    fetchBatchStatus,
    startBatchAcquire,
    cancelBatchAcquire,
} = useSubtitleBatchAcquire(() => {
    toast.success(t('subtitles_view.batch_acquire_finished'));
    emit('updated');
});

const searchQuery = ref('');
const typeFilter = ref<'all' | 'movie' | 'episode'>('all');
const statusFilter = ref<'all' | 'missing_ar' | 'missing_en'>('all');
const selectedKeys = ref<string[]>([]);
const downloadingKey = ref<string | null>(null);
const translatingKey = ref<string | null>(null);

const currentPage = ref(1);
const perPage = ref(20);

const itemKey = (item: MissingSubtitleItem) => `${item.type}:${item.id}`;

const filteredItems = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.items || []).filter((item) => {
        if (typeFilter.value !== 'all' && item.type !== typeFilter.value) {
            return false;
        }
        if (statusFilter.value === 'missing_ar' && !item.missing_ar) {
            return false;
        }
        if (statusFilter.value === 'missing_en' && !item.missing_en) {
            return false;
        }
        if (q !== '') {
            return (
                item.title.toLowerCase().includes(q) ||
                (item.series_title || '').toLowerCase().includes(q)
            );
        }
        return true;
    });
});

const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredItems.value.slice(start, start + perPage.value);
});

const toggleSelect = (item: MissingSubtitleItem) => {
    const k = itemKey(item);
    if (selectedKeys.value.includes(k)) {
        selectedKeys.value = selectedKeys.value.filter((x) => x !== k);
    } else {
        selectedKeys.value.push(k);
    }
};

const toggleSelectPage = () => {
    const pageKeys = paginatedItems.value.map(itemKey);
    const allSelected = pageKeys.every((k) => selectedKeys.value.includes(k));
    if (allSelected) {
        selectedKeys.value = selectedKeys.value.filter(
            (k) => !pageKeys.includes(k),
        );
    } else {
        selectedKeys.value = Array.from(
            new Set([...selectedKeys.value, ...pageKeys]),
        );
    }
};

const triggerBatchAcquire = async (mode: 'auto' | 'download' | 'translate') => {
    const targetList =
        selectedKeys.value.length > 0
            ? (props.items || []).filter((it) =>
                  selectedKeys.value.includes(itemKey(it)),
              )
            : filteredItems.value.slice(0, 100);

    if (targetList.length === 0) {
        return;
    }

    await startBatchAcquire({
        mode,
        target_lang: 'ar',
        items: targetList.map((it) => ({
            type: it.type,
            id: it.id,
        })),
    });
};

const downloadSingle = async (item: MissingSubtitleItem, lang: 'ar' | 'en') => {
    const k = `${itemKey(item)}:${lang}`;
    downloadingKey.value = k;
    try {
        await api.post(downloadSubtitleRoute(), {
            type: item.type,
            id: item.id,
            language: lang,
        });
        if (lang === 'ar') {
            item.missing_ar = false;
        } else {
            item.missing_en = false;
        }
        toast.success(t('subtitles.subtitle_ready'));
        emit('updated');
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || t('subtitles.failed_to_download_subtitle')
                : t('subtitles.download_error'),
        );
    } finally {
        downloadingKey.value = null;
    }
};

const translateArabicSingle = async (item: MissingSubtitleItem) => {
    const k = itemKey(item);
    translatingKey.value = k;
    try {
        await api.post(generateArabicRoute(), {
            media_id: item.id,
            media_type: item.type,
        });
        item.missing_ar = false;
        toast.success(
            t('subtitles.arabic_subtitle_successfully_translated_from_english'),
        );
        emit('updated');
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message ||
                      t('subtitles.failed_to_generate_arabic_translation')
                : t('subtitles.translation_service_error'),
        );
    } finally {
        translatingKey.value = null;
    }
};

onMounted(() => {
    void fetchBatchStatus();
});
</script>

<template>
    <div class="space-y-4">
        <!-- Deferred Loading Skeleton -->
        <div v-if="items === undefined" class="space-y-2.5">
            <TableRowSkeleton v-for="n in 6" :key="n" />
        </div>

        <template v-else>
            <!-- Toolbar & Batch Actions -->
            <div
                class="cf-glass border-border/70 space-y-3 rounded-2xl border p-4"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative min-w-52 flex-1">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                        />
                        <input
                            v-model="searchQuery"
                            type="text"
                            :placeholder="t('subtitles.filter_media_items')"
                            class="border-border/70 bg-background/80 w-full rounded-xl border py-2 ps-9 pe-3 text-xs"
                            @input="currentPage = 1"
                        />
                    </div>

                    <select
                        v-model="typeFilter"
                        class="border-border/70 bg-background/80 rounded-xl border px-3 py-2 text-xs font-semibold"
                        @change="currentPage = 1"
                    >
                        <option value="all">
                            {{ t('subtitles.all_media_types') }}
                        </option>
                        <option value="movie">
                            {{ t('subtitles.movies_only') }}
                        </option>
                        <option value="episode">
                            {{ t('subtitles.series_episodes') }}
                        </option>
                    </select>

                    <select
                        v-model="statusFilter"
                        class="border-border/70 bg-background/80 rounded-xl border px-3 py-2 text-xs font-semibold"
                        @change="currentPage = 1"
                    >
                        <option value="all">
                            {{ t('subtitles.all_status') }}
                        </option>
                        <option value="missing_ar">
                            {{ t('subtitles.missing_arabic') }}
                        </option>
                        <option value="missing_en">
                            {{ t('subtitles.missing_english') }}
                        </option>
                    </select>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-xs">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="toggleSelectPage"
                        >
                            {{ t('subtitles_view.select_page') }}
                        </Button>
                        <span class="text-muted-foreground">
                            {{
                                selectedKeys.length > 0
                                    ? t('subtitles_view.selected_count', {
                                          count: selectedKeys.length,
                                      })
                                    : `${t('subtitles.total_items')} ${filteredItems.length}`
                            }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            size="sm"
                            :disabled="
                                isBatchRunning || filteredItems.length === 0
                            "
                            @click="triggerBatchAcquire('auto')"
                        >
                            <Download class="me-1.5 h-3.5 w-3.5" />
                            {{ t('subtitles_view.batch_auto_ar') }}
                        </Button>
                        <Button
                            size="sm"
                            variant="secondary"
                            :disabled="
                                isBatchRunning || filteredItems.length === 0
                            "
                            @click="triggerBatchAcquire('translate')"
                        >
                            <Sparkles class="me-1.5 h-3.5 w-3.5" />
                            {{ t('subtitles_view.batch_translate_ar') }}
                        </Button>
                    </div>
                </div>

                <!-- Live Batch Progress -->
                <div
                    v-if="batchStatus.status === 'running'"
                    class="border-primary/30 bg-primary/10 space-y-2 rounded-xl border p-3"
                >
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold">
                            {{ batchStatus.current_action }} ({{
                                batchStatus.processed_count
                            }}/{{ batchStatus.total_items }})
                        </span>
                        <Button
                            size="sm"
                            variant="destructive"
                            @click="cancelBatchAcquire"
                        >
                            <X class="me-1 h-3 w-3" />
                            {{ t('common.cancel') }}
                        </Button>
                    </div>
                    <div
                        class="bg-background/60 h-2 overflow-hidden rounded-full"
                    >
                        <div
                            class="bg-primary h-full transition-all"
                            :style="{
                                width: `${batchStatus.progress_percent}%`,
                            }"
                        />
                    </div>
                </div>
            </div>

            <EmptyState
                v-if="filteredItems.length === 0"
                :icon="CheckCheck"
                :title="t('subtitles.all_media_subtitles_synchronized')"
                :description="
                    t('subtitles.no_items_match_your_filter_criteria')
                "
                size="compact"
            />

            <div v-else class="space-y-2">
                <div
                    v-for="item in paginatedItems"
                    :key="itemKey(item)"
                    class="cf-glass border-border/70 flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-3.5 text-xs"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <input
                            type="checkbox"
                            :checked="selectedKeys.includes(itemKey(item))"
                            @change="toggleSelect(item)"
                        />
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span
                                    class="bg-primary/15 text-primary rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                >
                                    {{
                                        item.type === 'movie'
                                            ? t('subtitles.movie')
                                            : t('subtitles.episode')
                                    }}
                                </span>
                                <span dir="auto" class="truncate font-bold">
                                    {{
                                        item.series_title
                                            ? `${item.series_title} · `
                                            : ''
                                    }}{{ item.title }}
                                </span>
                            </div>
                            <div class="text-muted-foreground mt-0.5 truncate">
                                {{ item.season_info || item.year || '' }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <template v-if="item.missing_ar">
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="
                                    downloadingKey === `${itemKey(item)}:ar`
                                "
                                @click="downloadSingle(item, 'ar')"
                            >
                                <Loader2
                                    v-if="
                                        downloadingKey === `${itemKey(item)}:ar`
                                    "
                                    class="me-1 h-3 w-3 animate-spin"
                                />
                                <Download v-else class="me-1 h-3 w-3" />
                                {{ t('subtitles.get_arabic') }}
                            </Button>
                            <Button
                                size="sm"
                                variant="secondary"
                                :disabled="translatingKey === itemKey(item)"
                                @click="translateArabicSingle(item)"
                            >
                                <Loader2
                                    v-if="translatingKey === itemKey(item)"
                                    class="me-1 h-3 w-3 animate-spin"
                                />
                                <Sparkles v-else class="me-1 h-3 w-3" />
                                {{ t('subtitles.translate_from_en') }}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-label="
                                    t('subtitles.search_and_download_subtitles')
                                "
                                :title="
                                    t('subtitles.search_and_download_subtitles')
                                "
                                @click="emit('open-picker', item, 'ar')"
                            >
                                <Search class="h-3.5 w-3.5" />
                            </Button>
                        </template>
                        <span
                            v-else
                            class="text-success-400 inline-flex items-center gap-1 font-bold"
                        >
                            <Check class="h-3.5 w-3.5" />
                            AR
                        </span>

                        <Button
                            v-if="item.missing_en"
                            size="sm"
                            variant="outline"
                            :disabled="downloadingKey === `${itemKey(item)}:en`"
                            @click="downloadSingle(item, 'en')"
                        >
                            {{ t('subtitles.get_english') }}
                        </Button>
                    </div>
                </div>
            </div>

            <ClientPagination
                v-if="filteredItems.length > 0"
                v-model:current-page="currentPage"
                v-model:per-page="perPage"
                :total-items="filteredItems.length"
                :per-page-options="[15, 20, 50]"
            />
        </template>
    </div>
</template>
