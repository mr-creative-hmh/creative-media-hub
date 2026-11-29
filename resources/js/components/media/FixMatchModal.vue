<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import { list as collectionsList } from '@/routes/api/collections';
import { collection as movieCollection } from '@/routes/api/metadata/movie';
import {
    lookupId,
    reparse,
    convertType,
    renameFile,
    verifyFile,
    relocateFile,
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
import {
    X,
    Search,
    Sparkles,
    Check,
    Image as ImageIcon,
    Star,
    Calendar,
    Film,
    Tv,
    RefreshCw,
    AlertCircle,
    Save,
    SlidersHorizontal,
    Layers,
    Hash,
    Repeat,
    ArrowRightLeft,
    Wand2,
    Copy,
    FileVideo,
    Folder,
    HardDrive,
    FileEdit,
    Trash2,
    FolderSync,
    Link2,
    Unlink,
    Plus,
} from '@lucide/vue';

/** The movie or series being corrected (shape shared by the pages that open this modal). */
interface FixMatchItem {
    id: number;
    type?: string;
    title?: string | null;
    title_ar?: string | null;
    release_year?: number | string | null;
    tmdb_id?: number | string | null;
    imdb_id?: string | null;
    rating?: number | string | null;
    overview?: string | null;
    overview_ar?: string | null;
    poster_path?: string | null;
    backdrop_path?: string | null;
    file_path?: string | null;
    folder_path?: string | null;
    collection_name?: string | null;
    collection_id?: number | string | null;
    collection_id_source?: string | null;
    seasons?: unknown[];
    seasons_count?: number;
}

interface MetadataSearchResult {
    id?: number | string;
    tmdb_id?: number | string;
    title: string;
    name?: string;
    title_ar?: string | null;
    provider?: string;
    first_air_year?: number | string | null;
    release_year?: number | string | null;
    year?: number | string | null;
    overview?: string | null;
    overview_ar?: string | null;
    poster_path?: string | null;
    backdrop_path?: string | null;
    rating?: number | null;
    runtime_minutes?: number | null;
}

interface CollectionListEntry {
    name: string;
    id: number | string | null;
    source: string;
    count: number;
}

type CollectionSource = 'tmdb' | 'imdb' | 'anilist' | 'tvdb' | 'custom';

interface UpdatedMedia {
    file_path?: string | null;
    folder_path?: string | null;
    collection_name?: string | null;
    collection_id?: number | string | null;
    collection_id_source?: string | null;
}

interface MediaActionResponse {
    success?: boolean;
    message?: string;
    media?: UpdatedMedia;
    series?: UpdatedMedia;
}

interface CollectionUpdateResponse {
    success: boolean;
    message?: string;
    movie?: UpdatedMedia;
}

interface VerifyFileResponse {
    success: boolean;
    exists: boolean;
    current_path?: string;
    size_formatted?: string;
    candidate_path?: string | null;
    total_episodes?: number;
    existing_episodes?: number;
}

interface RelocateFileResponse {
    success: boolean;
    message?: string;
    item?: {
        file_path: string | null;
        folder_path: string | null;
        size?: number;
    };
    series?: { folder_path: string | null };
}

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

const activeTab = ref<'search' | 'direct_id' | 'collection' | 'manual'>(
    'search',
);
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
const isVerifying = ref(false);
const isRelocating = ref(false);
const verificationResult = ref<{
    checked: boolean;
    exists: boolean;
    current_path?: string;
    size_formatted?: string;
    candidate_path?: string | null;
    total_episodes?: number;
    existing_episodes?: number;
} | null>(null);
const customRelocatePath = ref('');
// Collection Management State
const collectionList = ref<CollectionListEntry[]>([]);
const isLoadingCollections = ref(false);
const collectionMode = ref<'existing' | 'new'>('existing');
const selectedExistingCollection = ref('');
const newCollectionName = ref('');
const collectionExternalId = ref('');
const collectionSource = ref<CollectionSource>('tmdb');
const reorganizeDiskFolder = ref(true);
const isSavingCollection = ref(false);
const collectionSearchFilter = ref('');

const filteredCollections = computed(() => {
    if (!collectionSearchFilter.value.trim()) {
        return collectionList.value;
    }
    const q = collectionSearchFilter.value.toLowerCase();
    return collectionList.value.filter((c) => c.name.toLowerCase().includes(q));
});

const fetchCollectionList = async () => {
    isLoadingCollections.value = true;
    try {
        collectionList.value =
            await api.get<CollectionListEntry[]>(collectionsList());
    } catch (e) {
        console.error('Failed to load collections list', e);
    } finally {
        isLoadingCollections.value = false;
    }
};

const switchToCollectionTab = () => {
    activeTab.value = 'collection';
    initCollectionFields();
    fetchCollectionList();
};

const initCollectionFields = () => {
    if (!props.item) {
        return;
    }
    const currentName = props.item.collection_name || '';
    const currentId = props.item.collection_id || '';
    const currentSrc =
        props.item.collection_id_source || (currentId ? 'tmdb' : 'custom');

    selectedExistingCollection.value = currentName;
    newCollectionName.value = currentName;
    collectionExternalId.value = String(currentId || '');
    collectionSource.value = currentSrc as CollectionSource;
    collectionMode.value = currentName ? 'existing' : 'new';
};

const selectExistingCollection = (c: CollectionListEntry) => {
    selectedExistingCollection.value = c.name;
    newCollectionName.value = c.name;
    collectionExternalId.value = c.id ? String(c.id) : '';
    collectionSource.value = (c.source as CollectionSource) || 'tmdb';
};

/** Server message for a failed request, or the given fallback. */
const errorMessage = (error: unknown, fallback: string): string =>
    isHttpError(error) ? (error.data?.message ?? fallback) : fallback;

const saveCollectionChanges = async () => {
    if (!props.item?.id) {
        return;
    }
    const item = props.item;
    isSavingCollection.value = true;
    searchError.value = '';
    successMessage.value = '';

    const targetName =
        collectionMode.value === 'existing'
            ? selectedExistingCollection.value.trim()
            : newCollectionName.value.trim();

    try {
        const data = await api.post<CollectionUpdateResponse>(
            movieCollection(item.id),
            {
                collection_name: targetName,
                collection_id: collectionExternalId.value.trim() || null,
                collection_id_source: collectionSource.value,
                reorganize_folder: reorganizeDiskFolder.value,
            },
        );

        if (data.success && data.movie) {
            successMessage.value =
                data.message || t('media_detail.fix_match.collection_updated');
            item.collection_name = data.movie.collection_name;
            item.collection_id = data.movie.collection_id;
            item.collection_id_source = data.movie.collection_id_source;
            item.file_path = data.movie.file_path;
            item.folder_path = data.movie.folder_path;
            emit('updated', data.movie);
            fetchCollectionList();
        } else {
            searchError.value =
                data.message ||
                t('media_detail.fix_match.collection_update_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(
                  e,
                  t('media_detail.fix_match.collection_update_failed'),
              )
            : (e as Error)?.message ||
              t('media_detail.fix_match.collection_save_error');
    } finally {
        isSavingCollection.value = false;
    }
};

const unlinkCollection = async () => {
    if (!props.item?.id) {
        return;
    }
    const item = props.item;
    isSavingCollection.value = true;
    searchError.value = '';
    successMessage.value = '';

    try {
        const data = await api.post<CollectionUpdateResponse>(
            movieCollection(item.id),
            {
                collection_name: null,
                collection_id: null,
                collection_id_source: null,
                reorganize_folder: reorganizeDiskFolder.value,
            },
        );

        if (data.success && data.movie) {
            successMessage.value =
                data.message || t('media_detail.fix_match.collection_detached');
            item.collection_name = null;
            item.collection_id = null;
            item.collection_id_source = null;
            item.file_path = data.movie.file_path;
            item.folder_path = data.movie.folder_path;
            selectedExistingCollection.value = '';
            newCollectionName.value = '';
            collectionExternalId.value = '';
            emit('updated', data.movie);
            fetchCollectionList();
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.detach_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.detach_failed'))
            : (e as Error)?.message || t('media_detail.fix_match.detach_error');
    } finally {
        isSavingCollection.value = false;
    }
};
const showRelocateInput = ref(false);

const verifyDiskFile = async () => {
    if (!props.item?.id) {
        return;
    }
    isVerifying.value = true;
    searchError.value = '';
    try {
        const mediaType = isSeriesType.value ? 'series' : 'movie';
        const data = await api.post<VerifyFileResponse>(
            verifyFile({ type: mediaType, id: props.item.id }),
        );
        if (data.success) {
            verificationResult.value = {
                checked: true,
                exists: data.exists,
                current_path: data.current_path,
                size_formatted: data.size_formatted,
                candidate_path: data.candidate_path,
                total_episodes: data.total_episodes,
                existing_episodes: data.existing_episodes,
            };
            if (data.candidate_path) {
                customRelocatePath.value = data.candidate_path;
            }
        }
    } catch (e) {
        console.error('Failed to verify disk file', e);
    } finally {
        isVerifying.value = false;
    }
};

const relocateDiskFile = async (targetPath?: string) => {
    const path = targetPath || customRelocatePath.value.trim();
    if (!path || !props.item?.id) {
        return;
    }

    isRelocating.value = true;
    searchError.value = '';
    successMessage.value = '';

    try {
        const mediaType = isSeriesType.value ? 'series' : 'movie';
        const data = await api.post<RelocateFileResponse>(
            relocateFile({ type: mediaType, id: props.item.id }),
            { new_path: path },
        );
        if (data.success) {
            successMessage.value = data.message ?? '';
            if (props.item) {
                if (mediaType === 'movie' && data.item) {
                    props.item.file_path = data.item.file_path;
                    props.item.folder_path = data.item.folder_path;
                } else if (data.series) {
                    props.item.folder_path = data.series.folder_path;
                }
            }
            verificationResult.value = {
                checked: true,
                exists: true,
                size_formatted: data.item?.size
                    ? (data.item.size / (1024 * 1024 * 1024)).toFixed(2) + ' GB'
                    : undefined,
            };
            showRelocateInput.value = false;
            emit('updated', data.item || data.series);
        } else {
            searchError.value =
                data.message || t('media_detail.fix_match.relocate_failed');
        }
    } catch (e) {
        searchError.value = isHttpError(e)
            ? errorMessage(e, t('media_detail.fix_match.relocate_failed'))
            : (e as Error)?.message ||
              t('media_detail.fix_match.relocate_network_error');
    } finally {
        isRelocating.value = false;
    }
};

// Manual form state
const form = ref({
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

const cleanTitleForSearch = (raw: string): { title: string; year: string } => {
    if (!raw) return { title: '', year: '' };

    let clean = raw.trim();
    let year = '';

    // Extract 4-digit year if present (e.g., Inception (2010) or Inception.2010)
    const yearMatch = clean.match(/\b(19\d\d|20\d\d)\b/);
    if (yearMatch) {
        year = yearMatch[1];
        clean = clean.replace(yearMatch[0], ' ');
    }

    // Strip common release quality tags
    clean = clean.replace(
        /\b(BluRay|BDRip|BRRip|WEBRip|WEB-DL|HDRip|DVDRip|1080p|720p|2160p|4K|x264|x265|HEVC|AAC|DTS|REMUX)\b/gi,
        ' ',
    );

    // Strip sequence prefixes like "1.", "02.", "3 - "
    clean = clean.replace(/^(\d{1,3})[-_.\s]+/, '');

    // Replace dots/underscores with spaces
    clean = clean
        .replace(/[._-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return { title: clean, year };
};

watch(
    () => props.show,
    (showing) => {
        if (showing) {
            if (props.initialTab) {
                activeTab.value = props.initialTab;
                if (props.initialTab === 'collection') {
                    initCollectionFields();
                    fetchCollectionList();
                }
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
            <div
                class="border-border/70 flex shrink-0 items-center justify-between border-b pb-3"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="border-primary/25 bg-primary/12 text-primary shrink-0 rounded-2xl border p-2.5"
                    >
                        <Sparkles class="size-5 animate-pulse" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h3
                                class="text-foreground truncate text-lg font-bold tracking-tight"
                            >
                                {{ t('media_detail.fix_match.title') }}
                            </h3>
                            <span
                                class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-full border px-2 py-0.5 text-xs font-semibold"
                            >
                                {{
                                    isSeriesType
                                        ? t('media_detail.fix_match.series')
                                        : t('media_detail.fix_match.movie')
                                }}
                            </span>
                        </div>
                        <p
                            class="text-muted-foreground mt-0.5 truncate text-xs"
                        >
                            {{
                                item?.title ||
                                item?.file_path ||
                                item?.folder_path ||
                                ''
                            }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="closeModal"
                    class="text-muted-foreground hover:bg-muted hover:text-foreground shrink-0 rounded-xl p-2 transition-colors"
                >
                    <X class="size-5" />
                </button>
            </div>

            <!-- Full Physical Storage Location Bar -->
            <div
                class="border-border/80 bg-card/70 flex shrink-0 flex-col justify-between gap-2.5 rounded-2xl border p-3 text-xs shadow-inner sm:flex-row sm:items-center"
            >
                <div
                    class="flex min-w-0 flex-1 items-start gap-2 overflow-hidden sm:items-center"
                >
                    <FileVideo
                        v-if="!isSeriesType"
                        class="text-primary mt-0.5 size-4 shrink-0 sm:mt-0"
                    />
                    <Folder
                        v-else
                        class="text-primary mt-0.5 size-4 shrink-0 sm:mt-0"
                    />
                    <div class="min-w-0 flex-1">
                        <span
                            class="text-muted-foreground mb-0.5 block text-[10px] font-bold tracking-wider uppercase"
                        >
                            {{ t('media_detail.fix_match.disk_location') }}
                        </span>
                        <span
                            class="text-foreground/90 block font-mono text-[11px] leading-tight break-all select-all"
                        >
                            {{
                                item?.file_path ||
                                item?.folder_path ||
                                'Unknown Path'
                            }}
                        </span>
                    </div>
                </div>
                <button
                    @click="copyFilePath(item?.file_path || item?.folder_path)"
                    type="button"
                    class="border-border/80 bg-card text-foreground hover:border-primary/40 flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-semibold transition active:scale-95"
                    :title="t('media_detail.fix_match.copy_path_hint')"
                >
                    <Check
                        v-if="copiedPath"
                        class="text-success-400 size-3.5"
                    />
                    <Copy v-else class="text-primary size-3.5" />
                    <span>{{
                        copiedPath
                            ? t('media_detail.fix_match.copied')
                            : t('media_detail.fix_match.copy_path')
                    }}</span>
                </button>
            </div>

            <!-- Tab Navigation & Action Bar -->
            <div
                class="border-border/60 flex shrink-0 flex-wrap items-center justify-between gap-2 border-b pb-2"
            >
                <div
                    class="border-border/80 bg-card/70 flex items-center gap-1.5 rounded-2xl border p-1"
                >
                    <button
                        type="button"
                        @click="activeTab = 'search'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'search'
                                ? 'bg-primary text-primary-foreground font-bold shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        <Search class="size-3.5" />
                        <span>{{
                            t('media_detail.fix_match.tab_search')
                        }}</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'direct_id'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'direct_id'
                                ? 'bg-primary text-primary-foreground font-bold shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        <Hash class="size-3.5" />
                        <span>{{
                            t('media_detail.fix_match.tab_direct_id')
                        }}</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'manual'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'manual'
                                ? 'bg-primary text-primary-foreground font-bold shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        <SlidersHorizontal class="size-3.5" />
                        <span>{{
                            t('media_detail.fix_match.tab_manual')
                        }}</span>
                    </button>
                    <button
                        v-if="!isSeriesType"
                        type="button"
                        @click="switchToCollectionTab"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            activeTab === 'collection'
                                ? 'bg-primary text-primary-foreground font-bold shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        <Layers class="size-3.5" />
                        <span>{{
                            t('media_detail.fix_match.tab_collection')
                        }}</span>
                    </button>
                </div>

                <!-- Quick Action Tools -->
                <div class="flex items-center gap-1.5">
                    <!-- Rename Physical File -->
                    <button
                        @click="renamePhysicalFile"
                        :disabled="isRenaming"
                        class="border-success-500/20 bg-success-500/10 text-success-300 hover:bg-success-500/20 flex cursor-pointer items-center gap-1 rounded-xl border px-2.5 py-1.5 text-xs font-bold transition"
                        :title="t('media_detail.fix_match.rename_hint')"
                    >
                        <RefreshCw
                            v-if="isRenaming"
                            class="h-3.5 w-3.5 animate-spin"
                        />
                        <FileEdit v-else class="h-3.5 w-3.5" />
                        <span>{{
                            t('media_detail.fix_match.rename_file')
                        }}</span>
                    </button>

                    <!-- Quick Re-Parse -->
                    <button
                        @click="reparseFilename"
                        :disabled="isSearching"
                        class="flex cursor-pointer items-center gap-1 rounded-xl border border-white/10 bg-slate-800/80 px-2.5 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-slate-700"
                        :title="t('media_detail.fix_match.reparse_hint')"
                    >
                        <Repeat class="text-accent-400 h-3.5 w-3.5" />
                        <span>{{ t('media_detail.fix_match.reparse') }}</span>
                    </button>

                    <!-- Quick Convert Type -->
                    <button
                        @click="convertMediaType"
                        :disabled="isSearching"
                        class="flex cursor-pointer items-center gap-1 rounded-xl border border-white/10 bg-slate-800/80 px-2.5 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-slate-700"
                        :title="t('media_detail.fix_match.convert_hint')"
                    >
                        <ArrowRightLeft class="h-3.5 w-3.5 text-purple-400" />
                        <span>{{
                            isSeriesType
                                ? t('media_detail.fix_match.to_movie')
                                : t('media_detail.fix_match.to_series')
                        }}</span>
                    </button>

                    <!-- Delete Index from Library -->
                    <button
                        @click="triggerDeleteIndex"
                        type="button"
                        class="border-danger-500/20 bg-danger-500/10 text-danger-400 hover:bg-danger-500/20 hover:text-danger-300 flex cursor-pointer items-center gap-1 rounded-xl border px-2.5 py-1.5 text-xs font-medium transition"
                        :title="t('media_detail.fix_match.delete_hint')"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        <span>{{
                            t('media_detail.fix_match.delete_index')
                        }}</span>
                    </button>
                </div>
            </div>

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
                        class="text-accent-500 focus:ring-accent-500 rounded border-white/20 bg-slate-900"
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
            <div
                v-if="activeTab === 'search'"
                class="flex-1 space-y-4 overflow-y-auto pe-1"
            >
                <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                    <div class="md:col-span-3">
                        <label
                            class="text-muted-foreground mb-1.5 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.query_label')
                            }}</label
                        >
                        <input
                            v-model="searchQuery"
                            @keyup.enter="performSearch"
                            type="text"
                            placeholder="e.g. The Dark Knight, Fast and Furious, Inception..."
                            class="cf-field w-full rounded-xl px-3.5 py-2.5 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            class="text-muted-foreground mb-1.5 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.year_optional')
                            }}</label
                        >
                        <input
                            v-model="searchYear"
                            @keyup.enter="performSearch"
                            type="text"
                            placeholder="2024"
                            class="cf-field w-full rounded-xl px-3.5 py-2.5 text-center text-sm tabular-nums"
                        />
                    </div>
                </div>

                <button
                    type="button"
                    @click="performSearch"
                    :disabled="isSearching"
                    class="bg-primary text-primary-foreground shadow-primary/20 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl py-2.5 text-sm font-bold shadow-lg transition hover:brightness-105 disabled:opacity-50"
                >
                    <RefreshCw
                        v-if="isSearching"
                        class="size-3.5 animate-spin"
                    />
                    <Search v-else class="size-3.5" />
                    <span>{{
                        t('media_detail.fix_match.search_providers')
                    }}</span>
                </button>

                <!-- Search Results List -->
                <div v-if="searchResults.length > 0" class="mt-4 space-y-2.5">
                    <h4
                        class="text-muted-foreground text-xs font-semibold tracking-wider uppercase tabular-nums"
                    >
                        {{ t('media_detail.fix_match.candidates') }}
                        ({{ searchResults.length }})
                    </h4>
                    <div
                        class="grid max-h-60 grid-cols-1 gap-2.5 overflow-y-auto pe-1"
                    >
                        <div
                            v-for="res in searchResults"
                            :key="res.id"
                            class="cf-glass border-border/80 hover:border-primary/50 group flex items-center justify-between gap-3 rounded-2xl border p-3 transition"
                        >
                            <div
                                class="flex items-center gap-3 overflow-hidden"
                            >
                                <img
                                    v-if="res.poster_path"
                                    :src="res.poster_path"
                                    class="border-border/80 h-16 w-12 shrink-0 rounded-lg border object-cover shadow-md"
                                    alt="Poster"
                                />
                                <div
                                    v-else
                                    class="border-border/80 bg-muted text-muted-foreground flex h-16 w-12 shrink-0 items-center justify-center rounded-lg border"
                                >
                                    <Film class="size-5" />
                                </div>
                                <div class="truncate">
                                    <div class="flex items-center gap-2">
                                        <h5
                                            class="text-foreground group-hover:text-primary truncate text-sm font-bold transition-colors"
                                        >
                                            {{ res.title || res.name }}
                                        </h5>
                                        <span
                                            v-if="
                                                res.release_year ||
                                                res.first_air_year
                                            "
                                            class="text-muted-foreground text-xs tabular-nums"
                                        >
                                            ({{
                                                res.release_year ||
                                                res.first_air_year
                                            }})
                                        </span>
                                    </div>
                                    <p
                                        v-if="res.title_ar"
                                        class="text-primary mt-0.5 truncate text-xs font-medium"
                                    >
                                        {{ res.title_ar }}
                                    </p>
                                    <p
                                        class="text-muted-foreground mt-0.5 max-w-md truncate text-xs"
                                    >
                                        {{
                                            res.overview ||
                                            'No overview available.'
                                        }}
                                    </p>
                                    <div
                                        class="text-muted-foreground mt-1 flex items-center gap-3 text-[11px] tabular-nums"
                                    >
                                        <span
                                            class="text-warning-400 flex items-center gap-1 font-bold"
                                        >
                                            <Star
                                                class="fill-warning-400 size-3"
                                            />
                                            {{
                                                res.rating
                                                    ? Number(
                                                          res.rating,
                                                      ).toFixed(1)
                                                    : 'N/A'
                                            }}
                                        </span>
                                        <span class="text-primary font-bold">{{
                                            res.provider || 'TMDb'
                                        }}</span>
                                    </div>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="applyMatch(res)"
                                :disabled="isSaving"
                                class="bg-primary text-primary-foreground shadow-primary/20 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-md transition hover:brightness-105"
                            >
                                <Check class="size-3.5" />
                                <span>{{
                                    t('media_detail.fix_match.apply')
                                }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Direct ID Lookup -->
            <div v-if="activeTab === 'direct_id'" class="space-y-4">
                <div
                    class="border-accent-500/20 bg-accent-500/5 rounded-2xl border p-4 text-xs leading-relaxed text-slate-300"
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
                        >{{
                            t('media_detail.fix_match.direct_id_label')
                        }}</label
                    >
                    <div class="flex items-center gap-2">
                        <input
                            v-model="directIdInput"
                            @keyup.enter="lookupAndApplyDirectId"
                            type="text"
                            placeholder="e.g. 27205 or tt1375666"
                            class="cf-field flex-1 rounded-xl px-3.5 py-2.5 font-mono text-sm tabular-nums"
                        />
                        <button
                            type="button"
                            @click="lookupAndApplyDirectId"
                            :disabled="isSearching"
                            class="bg-primary text-primary-foreground flex cursor-pointer items-center gap-1.5 rounded-xl px-5 py-2.5 text-sm font-bold transition hover:brightness-105 disabled:opacity-50"
                        >
                            <RefreshCw
                                v-if="isSearching"
                                class="size-4 animate-spin"
                            />
                            <Wand2 v-else class="size-4" />
                            <span>{{
                                t('media_detail.fix_match.fetch_apply')
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Manual Edit Form -->
            <div
                v-if="activeTab === 'manual'"
                class="flex-1 space-y-4 overflow-y-auto pe-1"
            >
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div>
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{ t('media_detail.fix_match.title_en') }}</label
                        >
                        <input
                            v-model="form.title"
                            type="text"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        />
                    </div>
                    <div>
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{ t('media_detail.fix_match.title_ar') }}</label
                        >
                        <input
                            v-model="form.title_ar"
                            type="text"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                            dir="rtl"
                        />
                    </div>
                    <div>
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.release_year')
                            }}</label
                        >
                        <input
                            v-model="form.release_year"
                            type="number"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        />
                    </div>
                    <div>
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{ t('media_detail.fix_match.rating') }}</label
                        >
                        <input
                            v-model="form.rating"
                            type="text"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        />
                    </div>
                    <div class="md:col-span-2">
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.collection_name')
                            }}</label
                        >
                        <input
                            v-model="form.collection_name"
                            type="text"
                            placeholder="e.g. The Dark Knight Collection"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        />
                        <div
                            class="text-muted-foreground mt-1.5 flex items-center justify-between text-[11px]"
                        >
                            <span>{{
                                t('media_detail.fix_match.collection_tab_hint')
                            }}</span>
                            <button
                                type="button"
                                @click="switchToCollectionTab"
                                class="text-accent-400 hover:text-accent-300 flex cursor-pointer items-center gap-1 font-semibold"
                            >
                                <Layers class="h-3 w-3" />
                                <span
                                    >{{
                                        t(
                                            'media_detail.fix_match.open_collection_tab',
                                        )
                                    }}
                                    &rarr;</span
                                >
                            </button>
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{ t('media_detail.fix_match.poster_url') }}</label
                        >
                        <input
                            v-model="form.poster_path"
                            type="text"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 font-mono text-sm text-xs text-white focus:outline-none"
                        />
                    </div>
                    <div class="md:col-span-2">
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.backdrop_url')
                            }}</label
                        >
                        <input
                            v-model="form.backdrop_path"
                            type="text"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 font-mono text-sm text-xs text-white focus:outline-none"
                        />
                    </div>
                    <div class="md:col-span-2">
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.overview_en')
                            }}</label
                        >
                        <textarea
                            v-model="form.overview"
                            rows="2"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        ></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                            >{{
                                t('media_detail.fix_match.overview_ar')
                            }}</label
                        >
                        <textarea
                            v-model="form.overview_ar"
                            rows="2"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                            dir="rtl"
                        ></textarea>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button
                        type="button"
                        @click="saveManualEdit"
                        :disabled="isSaving"
                        class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold shadow-lg transition hover:brightness-105 disabled:opacity-50"
                    >
                        <Save class="size-4" />
                        <span>{{ t('common.save') }}</span>
                    </button>
                </div>
            </div>

            <!-- Tab 4: Collection Management -->
            <div
                v-if="activeTab === 'collection'"
                class="flex-1 space-y-4 overflow-y-auto pe-1"
            >
                <!-- Status Banner -->
                <div
                    v-if="item?.collection_name"
                    class="border-accent-500/30 flex flex-col justify-between gap-4 rounded-2xl border bg-gradient-to-r from-cyan-950/40 via-slate-900 to-purple-950/30 p-4 shadow-lg shadow-cyan-950/20 sm:flex-row sm:items-center"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="border-accent-500/30 bg-accent-500/20 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border"
                        >
                            <Layers class="text-accent-400 h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span
                                    class="text-accent-400 text-[10px] font-extrabold tracking-wider uppercase"
                                    >{{
                                        t(
                                            'media_detail.fix_match.linked_collection',
                                        )
                                    }}</span
                                >
                                <span
                                    class="border-success-500/30 bg-success-500/20 text-success-300 rounded border px-1.5 py-0.5 font-mono text-[10px] font-bold"
                                >
                                    {{
                                        item.collection_id_source
                                            ? item.collection_id_source.toUpperCase()
                                            : 'TMDB'
                                    }}
                                </span>
                            </div>
                            <h4
                                class="truncate text-base font-black text-white"
                            >
                                {{ item.collection_name }}
                            </h4>
                            <p
                                v-if="item.collection_id"
                                class="text-muted-foreground font-mono text-xs"
                            >
                                ID:
                                <span class="text-accent-300">{{
                                    item.collection_id
                                }}</span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="unlinkCollection"
                        :disabled="isSavingCollection"
                        class="border-danger-500/30 bg-danger-500/10 text-danger-300 hover:bg-danger-500/20 hover:text-danger-200 flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold transition"
                    >
                        <Unlink class="h-3.5 w-3.5" />
                        <span>{{
                            t('media_detail.fix_match.detach_movie')
                        }}</span>
                    </button>
                </div>
                <div
                    v-else
                    class="flex items-center gap-3 rounded-2xl border border-white/10 bg-slate-900/80 p-4"
                >
                    <AlertCircle class="text-warning-400 h-5 w-5 shrink-0" />
                    <div>
                        <h4 class="text-sm font-bold text-white">
                            {{ t('media_detail.fix_match.standalone') }}
                        </h4>
                        <p class="text-muted-foreground text-xs">
                            {{ t('media_detail.fix_match.standalone_hint') }}
                        </p>
                    </div>
                </div>

                <!-- Mode Selection -->
                <div
                    class="flex items-center gap-2 rounded-xl border border-white/5 bg-slate-900/80 p-1"
                >
                    <button
                        type="button"
                        @click="collectionMode = 'existing'"
                        class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                        :class="
                            collectionMode === 'existing'
                                ? 'bg-accent-500 text-slate-950 shadow-md'
                                : 'text-muted-foreground hover:text-white'
                        "
                    >
                        <FolderSync class="h-3.5 w-3.5" />
                        <span>{{
                            t('media_detail.fix_match.choose_existing')
                        }}</span>
                    </button>
                    <button
                        type="button"
                        @click="collectionMode = 'new'"
                        class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                        :class="
                            collectionMode === 'new'
                                ? 'bg-accent-500 text-slate-950 shadow-md'
                                : 'text-muted-foreground hover:text-white'
                        "
                    >
                        <Plus class="h-3.5 w-3.5" />
                        <span>{{
                            t('media_detail.fix_match.define_new')
                        }}</span>
                    </button>
                </div>

                <!-- Existing Collections Picker -->
                <div v-if="collectionMode === 'existing'" class="space-y-3">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1">
                            <Search
                                class="text-muted-foreground absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                            />
                            <input
                                v-model="collectionSearchFilter"
                                type="text"
                                :placeholder="
                                    t(
                                        'media_detail.fix_match.search_collections',
                                    )
                                "
                                class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 py-2 ps-9 pe-3 text-xs text-white focus:outline-none"
                            />
                        </div>
                        <span
                            class="text-muted-foreground shrink-0 rounded-xl border border-white/5 bg-slate-900/60 px-2.5 py-1.5 font-mono text-xs"
                        >
                            {{ filteredCollections.length }}
                            {{ t('media_detail.fix_match.collections_lower') }}
                        </span>
                    </div>

                    <div
                        v-if="isLoadingCollections"
                        class="text-muted-foreground flex items-center justify-center gap-2 py-8 text-center text-xs"
                    >
                        <RefreshCw
                            class="text-accent-400 h-4 w-4 animate-spin"
                        />
                        <span>{{
                            t('media_detail.fix_match.loading_collections')
                        }}</span>
                    </div>
                    <div
                        v-else-if="filteredCollections.length === 0"
                        class="rounded-xl border border-white/5 bg-slate-900/40 py-8 text-center text-xs text-slate-500"
                    >
                        {{ t('collections.no_matches') }}
                    </div>
                    <div
                        v-else
                        class="max-h-56 space-y-1.5 overflow-y-auto pe-1"
                    >
                        <div
                            v-for="col in filteredCollections"
                            :key="col.name"
                            @click="selectExistingCollection(col)"
                            class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-2.5 text-start transition"
                            :class="
                                selectedExistingCollection === col.name
                                    ? 'border-accent-500 bg-accent-500/15 text-white shadow-sm'
                                    : 'border-white/5 bg-slate-900/50 text-slate-300 hover:bg-slate-900'
                            "
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <Layers
                                    class="h-4 w-4 shrink-0"
                                    :class="
                                        selectedExistingCollection === col.name
                                            ? 'text-accent-400'
                                            : 'text-slate-500'
                                    "
                                />
                                <div class="min-w-0">
                                    <span
                                        class="block truncate text-xs font-bold"
                                        >{{ col.name }}</span
                                    >
                                    <div
                                        class="text-muted-foreground flex items-center gap-2 font-mono text-[10px]"
                                    >
                                        <span v-if="col.id"
                                            >ID: {{ col.id }} ({{
                                                (
                                                    col.source || 'tmdb'
                                                ).toUpperCase()
                                            }})</span
                                        >
                                        <span
                                            >&bull; {{ col.count }}
                                            {{
                                                t(
                                                    'media_detail.fix_match.owned_movies',
                                                )
                                            }}</span
                                        >
                                    </div>
                                </div>
                            </div>
                            <div
                                v-if="selectedExistingCollection === col.name"
                                class="bg-accent-500 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-slate-950"
                            >
                                <Check class="h-3.5 w-3.5 stroke-[3]" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- New Collection Form -->
                <div
                    v-if="collectionMode === 'new'"
                    class="space-y-3 rounded-xl border border-white/5 bg-slate-900/50 p-4"
                >
                    <div>
                        <label
                            class="text-muted-foreground mb-1 block text-xs font-medium"
                        >
                            {{
                                t('media_detail.fix_match.collection_name_new')
                            }}
                            <span class="text-danger-400">*</span>
                        </label>
                        <input
                            v-model="newCollectionName"
                            type="text"
                            placeholder="e.g. Bad Boys Collection"
                            class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-sm text-white focus:outline-none"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div>
                            <label
                                class="text-muted-foreground mb-1 block text-xs font-medium"
                            >
                                {{ t('media_detail.fix_match.external_id') }}
                            </label>
                            <input
                                v-model="collectionExternalId"
                                type="text"
                                placeholder="e.g. 14890"
                                class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 font-mono text-xs text-white focus:outline-none"
                            />
                        </div>
                        <div>
                            <label
                                class="text-muted-foreground mb-1 block text-xs font-medium"
                            >
                                {{ t('media_detail.fix_match.id_source') }}
                            </label>
                            <select
                                v-model="collectionSource"
                                class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-slate-900/90 px-3 py-2 text-xs text-white focus:outline-none"
                            >
                                <option value="tmdb">TMDB</option>
                                <option value="imdb">IMDb</option>
                                <option value="tvdb">TheTVDB</option>
                                <option value="custom">Custom / Local</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Reorganize Physical Folder Checkbox -->
                <div
                    class="flex items-start gap-3 rounded-xl border border-white/10 bg-slate-900/70 p-3.5"
                >
                    <input
                        id="reorgCheck"
                        v-model="reorganizeDiskFolder"
                        type="checkbox"
                        class="text-accent-500 focus:ring-accent-500 mt-0.5 h-4 w-4 cursor-pointer rounded border-white/20 bg-slate-950"
                    />
                    <label
                        for="reorgCheck"
                        class="cursor-pointer text-xs text-slate-300 select-none"
                    >
                        <span class="block font-bold text-white">{{
                            t('media_detail.fix_match.reorganize_folder')
                        }}</span>
                        <span
                            class="text-muted-foreground mt-0.5 block text-[11px]"
                        >
                            {{ t('media_detail.fix_match.reorganize_hint') }}
                        </span>
                    </label>
                </div>

                <!-- Save Action Button -->
                <div class="flex justify-end pt-2">
                    <button
                        type="button"
                        @click="saveCollectionChanges"
                        :disabled="
                            isSavingCollection ||
                            (collectionMode === 'existing' &&
                                !selectedExistingCollection.trim()) ||
                            (collectionMode === 'new' &&
                                !newCollectionName.trim())
                        "
                        class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold shadow-lg transition hover:brightness-105 disabled:opacity-50"
                    >
                        <RefreshCw
                            v-if="isSavingCollection"
                            class="size-4 animate-spin"
                        />
                        <Save v-else class="size-4" />
                        <span>{{
                            t('media_detail.fix_match.save_collection')
                        }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
