<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    AlertCircle,
    Check,
    FolderSync,
    Layers,
    Plus,
    RefreshCw,
    Save,
    Search,
    Unlink,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import { list as collectionsList } from '@/routes/api/collections';
import { collection as movieCollection } from '@/routes/api/metadata/movie';
import type {
    CollectionListEntry,
    CollectionSource,
    CollectionUpdateResponse,
    FixMatchItem,
    UpdatedMedia,
} from './types';
import { errorMessage } from './utils';

const props = defineProps<{
    item: FixMatchItem | null;
}>();

/**
 * State the modal keeps across tab switches: the fetched list, the list filter, the
 * reorganize checkbox and the modal-wide error/success banners.
 */
const collectionList = defineModel<CollectionListEntry[]>('collectionList', {
    required: true,
});
const collectionSearchFilter = defineModel<string>('collectionSearchFilter', {
    required: true,
});
const reorganizeDiskFolder = defineModel<boolean>('reorganizeDiskFolder', {
    required: true,
});
const searchError = defineModel<string>('searchError', { required: true });
const successMessage = defineModel<string>('successMessage', {
    required: true,
});

const emit = defineEmits<{
    (e: 'patch-item', target: FixMatchItem, patch: Partial<FixMatchItem>): void;
    (e: 'updated', movie: UpdatedMedia): void;
}>();

const { t } = useI18n();

const isLoadingCollections = ref(false);
const collectionMode = ref<'existing' | 'new'>('existing');
const selectedExistingCollection = ref('');
const newCollectionName = ref('');
const collectionExternalId = ref('');
const collectionSource = ref<CollectionSource>('tmdb');
const isSavingCollection = ref(false);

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
            emit('patch-item', item, {
                collection_name: data.movie.collection_name,
                collection_id: data.movie.collection_id,
                collection_id_source: data.movie.collection_id_source,
                file_path: data.movie.file_path,
                folder_path: data.movie.folder_path,
            });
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
            emit('patch-item', item, {
                collection_name: null,
                collection_id: null,
                collection_id_source: null,
                file_path: data.movie.file_path,
                folder_path: data.movie.folder_path,
            });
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

/*
 * The modal remounts this tab (through its key) every time the tab is opened, so this runs
 * exactly where the modal used to re-initialise the fields and reload the list.
 */
initCollectionFields();
fetchCollectionList();
</script>

<template>
    <div class="flex-1 space-y-4 overflow-y-auto pe-1">
        <!-- Status Banner -->
        <div
            v-if="item?.collection_name"
            class="border-accent-500/30 flex flex-col justify-between gap-4 rounded-2xl border bg-gradient-to-r from-cyan-950/40 via-surface-raised to-accent-950/30 p-4 shadow-lg shadow-cyan-950/20 sm:flex-row sm:items-center"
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
                                t('media_detail.fix_match.linked_collection')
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
                    <h4 class="truncate text-base font-black text-white">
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
                <span>{{ t('media_detail.fix_match.detach_movie') }}</span>
            </button>
        </div>
        <div
            v-else
            class="flex items-center gap-3 rounded-2xl border border-white/10 bg-surface-raised/80 p-4"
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
            class="flex items-center gap-2 rounded-xl border border-white/5 bg-surface-raised/80 p-1"
        >
            <button
                type="button"
                @click="collectionMode = 'existing'"
                class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                :class="
                    collectionMode === 'existing'
                        ? 'bg-accent-500 text-surface shadow-md'
                        : 'text-muted-foreground hover:text-white'
                "
            >
                <FolderSync class="h-3.5 w-3.5" />
                <span>{{ t('media_detail.fix_match.choose_existing') }}</span>
            </button>
            <button
                type="button"
                @click="collectionMode = 'new'"
                class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                :class="
                    collectionMode === 'new'
                        ? 'bg-accent-500 text-surface shadow-md'
                        : 'text-muted-foreground hover:text-white'
                "
            >
                <Plus class="h-3.5 w-3.5" />
                <span>{{ t('media_detail.fix_match.define_new') }}</span>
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
                            t('media_detail.fix_match.search_collections')
                        "
                        class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 py-2 ps-9 pe-3 text-xs text-white focus:outline-none"
                    />
                </div>
                <span
                    class="text-muted-foreground shrink-0 rounded-xl border border-white/5 bg-surface-raised/60 px-2.5 py-1.5 font-mono text-xs"
                >
                    {{ filteredCollections.length }}
                    {{ t('media_detail.fix_match.collections_lower') }}
                </span>
            </div>

            <div
                v-if="isLoadingCollections"
                class="text-muted-foreground flex items-center justify-center gap-2 py-8 text-center text-xs"
            >
                <RefreshCw class="text-accent-400 h-4 w-4 animate-spin" />
                <span>{{
                    t('media_detail.fix_match.loading_collections')
                }}</span>
            </div>
            <div
                v-else-if="filteredCollections.length === 0"
                class="rounded-xl border border-white/5 bg-surface-raised/40 py-8 text-center text-xs text-ink-muted"
            >
                {{ t('collections.no_matches') }}
            </div>
            <div v-else class="max-h-56 space-y-1.5 overflow-y-auto pe-1">
                <div
                    v-for="col in filteredCollections"
                    :key="col.name"
                    @click="selectExistingCollection(col)"
                    class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-2.5 text-start transition"
                    :class="
                        selectedExistingCollection === col.name
                            ? 'border-accent-500 bg-accent-500/15 text-white shadow-sm'
                            : 'border-white/5 bg-surface-raised/50 text-ink-soft hover:bg-surface-raised'
                    "
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <Layers
                            class="h-4 w-4 shrink-0"
                            :class="
                                selectedExistingCollection === col.name
                                    ? 'text-accent-400'
                                    : 'text-ink-muted'
                            "
                        />
                        <div class="min-w-0">
                            <span class="block truncate text-xs font-bold">{{
                                col.name
                            }}</span>
                            <div
                                class="text-muted-foreground flex items-center gap-2 font-mono text-[10px]"
                            >
                                <span v-if="col.id"
                                    >ID: {{ col.id }} ({{
                                        (col.source || 'tmdb').toUpperCase()
                                    }})</span
                                >
                                <span
                                    >&bull; {{ col.count }}
                                    {{
                                        t('media_detail.fix_match.owned_movies')
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="selectedExistingCollection === col.name"
                        class="bg-accent-500 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-surface"
                    >
                        <Check class="h-3.5 w-3.5 stroke-[3]" />
                    </div>
                </div>
            </div>
        </div>

        <!-- New Collection Form -->
        <div
            v-if="collectionMode === 'new'"
            class="space-y-3 rounded-xl border border-white/5 bg-surface-raised/50 p-4"
        >
            <div>
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                >
                    {{ t('media_detail.fix_match.collection_name_new') }}
                    <span class="text-danger-400">*</span>
                </label>
                <input
                    v-model="newCollectionName"
                    type="text"
                    placeholder="e.g. Bad Boys Collection"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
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
                        class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 font-mono text-xs text-white focus:outline-none"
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
                        class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-xs text-white focus:outline-none"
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
            class="flex items-start gap-3 rounded-xl border border-white/10 bg-surface-raised/70 p-3.5"
        >
            <input
                id="reorgCheck"
                v-model="reorganizeDiskFolder"
                type="checkbox"
                class="text-accent-500 focus:ring-accent-500 mt-0.5 h-4 w-4 cursor-pointer rounded border-white/20 bg-surface"
            />
            <label
                for="reorgCheck"
                class="cursor-pointer text-xs text-ink-soft select-none"
            >
                <span class="block font-bold text-white">{{
                    t('media_detail.fix_match.reorganize_folder')
                }}</span>
                <span class="text-muted-foreground mt-0.5 block text-[11px]">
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
                    (collectionMode === 'new' && !newCollectionName.trim())
                "
                class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold shadow-lg transition hover:brightness-105 disabled:opacity-50"
            >
                <RefreshCw
                    v-if="isSavingCollection"
                    class="size-4 animate-spin"
                />
                <Save v-else class="size-4" />
                <span>{{ t('media_detail.fix_match.save_collection') }}</span>
            </button>
        </div>
    </div>
</template>
