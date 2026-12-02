<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    lookupId,
    reparse,
    convertType,
    renameFile,
} from '@/routes/api/metadata';
import {
    searchMetadata as searchMediaMetadata,
    fixMatch as fixMediaMatch,
    updateMetadata as updateMediaMetadata,
} from '@/routes/api/media';
import {
    searchMetadata as searchSeriesMetadata,
    fixMatch as fixSeriesMatch,
    updateMetadata as updateSeriesMetadata,
} from '@/routes/api/series';
import { Check, AlertCircle } from '@lucide/vue';
import FixMatchCollectionTab from './fix-match/FixMatchCollectionTab.vue';
import FixMatchDirectIdTab from './fix-match/FixMatchDirectIdTab.vue';
import FixMatchHeader from './fix-match/FixMatchHeader.vue';
import FixMatchLocationBar from './fix-match/FixMatchLocationBar.vue';
import FixMatchManualTab from './fix-match/FixMatchManualTab.vue';
import FixMatchSearchTab from './fix-match/FixMatchSearchTab.vue';
import FixMatchToolbar from './fix-match/FixMatchToolbar.vue';
import type {
    CollectionListEntry,
    FixMatchItem,
    FixMatchTab,
    ManualMetadataForm,
    MediaActionResponse,
    MetadataSearchResult,
} from './fix-match/types';
import { cleanTitleForSearch, errorMessage } from './fix-match/utils';

const props = withDefaults(
    defineProps<{
        show: boolean;
        item: FixMatchItem | null;
        type?: 'movie' | 'series';
        initialTab?: 'search' | 'direct_id' | 'collection' | 'manual';
    }>(),
    {
        initialTab: 'search',
    },
);

const emit = defineEmits(['close', 'updated', 'deleted']);

const { t } = useI18n();

const activeTab = ref<FixMatchTab>('search');
const searchQuery = ref('');
const searchYear = ref<string>('');
const directIdInput = ref('');
const isSearching = ref(false);
const isSaving = ref(false);
const isRenaming = ref(false);
const searchResults = ref<MetadataSearchResult[]>([]);
const searchError = ref('');
const successMessage = ref('');
const copiedPath = ref(false);
const autoRenameFile = ref(false);
// Collection tab state that outlives the tab component (it is remounted on every open)
const collectionList = ref<CollectionListEntry[]>([]);
const reorganizeDiskFolder = ref(true);
const collectionSearchFilter = ref('');
const collectionTabKey = ref(0);

/** Opens the collection tab; bumping the key remounts it so it re-reads the item and reloads the list. */
const switchToCollectionTab = () => {
    activeTab.value = 'collection';
    collectionTabKey.value++;
};

/** Applies collection changes reported by the collection tab to the item being corrected. */
const patchItem = (target: FixMatchItem, patch: Partial<FixMatchItem>) => {
    Object.assign(target, patch);
};

// Manual form state
const form = ref<ManualMetadataForm>({
    title: '',
    title_ar: '',
    release_year: '',
    rating: '7.5',
    collection_name: '',
    overview: '',
    overview_ar: '',
    poster_path: '',
    backdrop_path: '',
});

const handleKeyDown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && props.show) {
        closeModal();
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeyDown);
});

const closeModal = () => {
    searchError.value = '';
    successMessage.value = '';
    copiedPath.value = false;
    emit('close');
};

watch(
    () => props.show,
    (showing) => {
        if (showing) {
            if (props.initialTab) {
                activeTab.value = props.initialTab;
            }
        }
    },
);

watch(
    () => props.item,
    (newItem) => {
        if (newItem) {
            const rawTitle = newItem.title || '';
            const parsed = cleanTitleForSearch(rawTitle);

            searchQuery.value = parsed.title || rawTitle;
            searchYear.value = newItem.release_year
                ? String(newItem.release_year)
                : parsed.year;
            directIdInput.value = newItem.tmdb_id
                ? String(newItem.tmdb_id)
                : newItem.imdb_id
                  ? String(newItem.imdb_id)
                  : '';

            form.value = {
                title: newItem.title || '',
                title_ar: newItem.title_ar || '',
                release_year: newItem.release_year
                    ? String(newItem.release_year)
                    : '',
                rating: newItem.rating ? String(newItem.rating) : '7.5',
                collection_name: newItem.collection_name || '',
                overview: newItem.overview || '',
                overview_ar: newItem.overview_ar || '',
                poster_path: newItem.poster_path || '',
                backdrop_path: newItem.backdrop_path || '',
            };
            searchResults.value = [];
            searchError.value = '';
            successMessage.value = '';
            copiedPath.value = false;
            autoRenameFile.value = false;
        }
    },
    { immediate: true },
);

const isSeriesType = computed(() => {
    return (
        props.type === 'series' ||
        props.item?.type === 'series' ||
        !!props.item?.seasons ||
        !!props.item?.seasons_count
    );
});

const copyFilePath = async (path?: string | null) => {
    const textToCopy =
        path || props.item?.file_path || props.item?.folder_path || '';
    if (!textToCopy) return;
    try {
        await navigator.clipboard.writeText(textToCopy);
        copiedPath.value = true;
        setTimeout(() => {
            copiedPath.value = false;
        }, 2500);
    } catch (e) {
        console.error('Failed to copy', e);
    }
};

const performSearch = async () => {
    if (!searchQuery.value.trim()) {
        return;
    }

    isSearching.value = true;
    searchError.value = '';
    searchResults.value = [];

    const mediaType = isSeriesType.value ? 'series' : 'movie';
    const cleanQ = searchQuery.value.replace(/[._]+/g, ' ').trim();
    const endpoint =
        mediaType === 'series' ? searchSeriesMetadata() : searchMediaMetadata();

    try {
        const data = await api.get<{ results?: MetadataSearchResult[] }>(
            endpoint,
            { query: { query: cleanQ, year: searchYear.value || '' } },
        );
        searchResults.value = data.results || [];
        if (searchResults.value.length === 0) {
            searchError.value = t('media_detail.fix_match.no_results');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? t('media_detail.fix_match.search_failed')
            : t('media_detail.fix_match.search_network_error');
    } finally {
        isSearching.value = false;
    }
};

const lookupAndApplyDirectId = async () => {
    if (!directIdInput.value.trim() || !props.item) {
        return;
    }

    isSearching.value = true;
    searchError.value = '';
    successMessage.value = '';

    try {
        const data = await api.post<MediaActionResponse>(lookupId(), {
            id: props.item.id,
            type: isSeriesType.value ? 'series' : 'movie',
            external_id: directIdInput.value.trim(),
        });

        if (data.success) {
            const updated = data.media || data.series;
            if (autoRenameFile.value) {
                await renamePhysicalFile();
            }
            successMessage.value = t('media_detail.fix_match.metadata_applied');
            emit('updated', updated);
            setTimeout(() => closeModal(), 1200);
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.invalid_id');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.invalid_id'))
            : t('media_detail.fix_match.direct_id_error');
    } finally {
        isSearching.value = false;
    }
};

const reparseFilename = async () => {
    if (!props.item?.id) {
        return;
    }
    isSearching.value = true;
    searchError.value = '';
    successMessage.value = '';

    const mediaType = isSeriesType.value ? 'series' : 'movie';
    try {
        const data = await api.post<MediaActionResponse>(
            reparse({ type: mediaType, id: props.item.id }),
        );

        if (data.success) {
            successMessage.value = t('media_detail.fix_match.reparse_success');
            emit('updated', data.media || data.series);
            setTimeout(() => closeModal(), 1200);
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.reparse_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.reparse_failed'))
            : t('media_detail.fix_match.reparse_error');
    } finally {
        isSearching.value = false;
    }
};

const convertMediaType = async () => {
    if (!props.item?.id) {
        return;
    }
    isSearching.value = true;
    searchError.value = '';
    successMessage.value = '';

    const mediaType = isSeriesType.value ? 'series' : 'movie';
    try {
        const data = await api.post<MediaActionResponse>(
            convertType({ type: mediaType, id: props.item.id }),
        );

        if (data.success) {
            successMessage.value = t('media_detail.fix_match.convert_success');
            emit('updated', data.media || data.series);
            setTimeout(() => closeModal(), 1200);
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.convert_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.convert_failed'))
            : t('media_detail.fix_match.convert_error');
    } finally {
        isSearching.value = false;
    }
};

const triggerDeleteIndex = () => {
    if (!props.item?.id) {
        return;
    }
    emit('deleted', props.item);
    closeModal();
};

const renamePhysicalFile = async () => {
    if (!props.item?.id) {
        return;
    }
    isRenaming.value = true;
    searchError.value = '';
    successMessage.value = '';

    const mediaType = isSeriesType.value ? 'series' : 'movie';
    try {
        const data = await api.post<MediaActionResponse>(
            renameFile({ type: mediaType, id: props.item.id }),
        );

        if (data.success) {
            successMessage.value =
                data.message || t('media_detail.fix_match.rename_success');
            const updated = data.media || data.series;
            if (updated && props.item) {
                props.item.file_path = updated.file_path;
                props.item.folder_path = updated.folder_path;
            }
            emit('updated', updated);
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.rename_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.rename_failed'))
            : t('media_detail.fix_match.rename_error');
    } finally {
        isRenaming.value = false;
    }
};

const applyMatch = async (result: MetadataSearchResult) => {
    if (!props.item?.id) {
        return;
    }
    isSaving.value = true;
    searchError.value = '';

    const endpoint = isSeriesType.value
        ? fixSeriesMatch(props.item.id)
        : fixMediaMatch(props.item.id);

    try {
        const payload = {
            title: result.title,
            title_ar: result.title_ar || null,
            provider: result.provider || 'TMDb',
            id: String(result.id || result.tmdb_id || ''),
            year: result.release_year || result.year || null,
            overview: result.overview || null,
            overview_ar: result.overview_ar || null,
            poster_path: result.poster_path || null,
            backdrop_path: result.backdrop_path || null,
            rating: result.rating || null,
            runtime_minutes: result.runtime_minutes || null,
        };

        const data = await api.post<MediaActionResponse>(endpoint, payload);
        const updated = data.media || data.series;
        if (autoRenameFile.value) {
            await renamePhysicalFile();
        }
        emit('updated', updated);
        closeModal();
    } catch (e) {
        searchError.value = isHttpError(e)
            ? t('media_detail.fix_match.apply_failed')
            : t('media_detail.fix_match.apply_error');
    } finally {
        isSaving.value = false;
    }
};

const saveManualEdit = async () => {
    if (!props.item?.id) {
        return;
    }
    isSaving.value = true;
    searchError.value = '';

    const endpoint = isSeriesType.value
        ? updateSeriesMetadata(props.item.id)
        : updateMediaMetadata(props.item.id);

    try {
        const payload = {
            title: form.value.title,
            title_ar: form.value.title_ar || null,
            release_year: form.value.release_year
                ? Number(form.value.release_year)
                : null,
            rating: form.value.rating ? Number(form.value.rating) : null,
            collection_name: form.value.collection_name || null,
            overview: form.value.overview || null,
            overview_ar: form.value.overview_ar || null,
            poster_path: form.value.poster_path || null,
            backdrop_path: form.value.backdrop_path || null,
        };

        const data = await api.post<MediaActionResponse>(endpoint, payload);
        const updated = data.media || data.series;
        if (autoRenameFile.value) {
            await renamePhysicalFile();
        }
        emit('updated', updated);
        closeModal();
    } catch (e) {
        searchError.value = isHttpError(e)
            ? t('media_detail.fix_match.manual_save_failed')
            : t('media_detail.fix_match.manual_save_error');
    } finally {
        isSaving.value = false;
    }
};
</script>

<template>
    <div
        v-if="show"
        class="animate-fade-in fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
        @click.self="closeModal"
    >
        <div
            class="cf-glass-elevated border-border/80 relative flex max-h-[92vh] w-full max-w-2xl flex-col space-y-4 rounded-3xl border p-6 shadow-2xl lg:p-8"
        >
            <!-- Modal Header -->
            <FixMatchHeader
                :item="item"
                :is-series-type="isSeriesType"
                @close="closeModal"
            />

            <!-- Full Physical Storage Location Bar -->
            <FixMatchLocationBar
                :item="item"
                :is-series-type="isSeriesType"
                :copied-path="copiedPath"
                @copy="copyFilePath"
            />

            <!-- Tab Navigation & Action Bar -->
            <FixMatchToolbar
                v-model:active-tab="activeTab"
                :is-series-type="isSeriesType"
                :is-renaming="isRenaming"
                :is-searching="isSearching"
                @open-collection="switchToCollectionTab"
                @rename="renamePhysicalFile"
                @reparse="reparseFilename"
                @convert="convertMediaType"
                @delete="triggerDeleteIndex"
            />

            <!-- Error and Success Banners -->
            <div
                v-if="searchError"
                class="border-danger-500/30 bg-danger-500/10 text-danger-300 flex shrink-0 items-center gap-2 rounded-xl border p-3 text-xs"
            >
                <AlertCircle class="h-4 w-4 shrink-0" />
                <span>{{ searchError }}</span>
            </div>
            <div
                v-if="successMessage"
                class="border-success-500/30 bg-success-500/10 text-success-300 flex shrink-0 items-center gap-2 rounded-xl border p-3 text-xs"
            >
                <Check class="h-4 w-4 shrink-0" />
                <span>{{ successMessage }}</span>
            </div>

            <!-- Optional: Auto-Rename Checkbox Option -->
            <div
                class="text-muted-foreground flex items-center gap-2 px-1 text-xs"
            >
                <label
                    class="flex cursor-pointer items-center gap-2 select-none"
                >
                    <input
                        v-model="autoRenameFile"
                        type="checkbox"
                        class="text-accent-500 focus:ring-accent-500 rounded border-white/20 bg-surface-raised"
                    />
                    <span>
                        {{
                            isSeriesType
                                ? t('media_detail.fix_match.auto_rename_series')
                                : t('media_detail.fix_match.auto_rename_movie')
                        }}
                    </span>
                </label>
            </div>

            <!-- Tab 1: Live Online Search -->
            <FixMatchSearchTab
                v-if="activeTab === 'search'"
                v-model:search-query="searchQuery"
                v-model:search-year="searchYear"
                :search-results="searchResults"
                :is-searching="isSearching"
                :is-saving="isSaving"
                @search="performSearch"
                @apply="applyMatch"
            />

            <!-- Tab 2: Direct ID Lookup -->
            <FixMatchDirectIdTab
                v-if="activeTab === 'direct_id'"
                v-model:direct-id-input="directIdInput"
                :is-searching="isSearching"
                @lookup="lookupAndApplyDirectId"
            />

            <!-- Tab 3: Manual Edit Form -->
            <FixMatchManualTab
                v-if="activeTab === 'manual'"
                v-model:form="form"
                :is-saving="isSaving"
                @open-collection="switchToCollectionTab"
                @save="saveManualEdit"
            />

            <!-- Tab 4: Collection Management -->
            <FixMatchCollectionTab
                v-if="activeTab === 'collection'"
                :key="collectionTabKey"
                v-model:collection-list="collectionList"
                v-model:collection-search-filter="collectionSearchFilter"
                v-model:reorganize-disk-folder="reorganizeDiskFolder"
                v-model:search-error="searchError"
                v-model:success-message="successMessage"
                :item="item"
                @patch-item="patchItem"
                @updated="emit('updated', $event)"
            />
        </div>
    </div>
</template>
