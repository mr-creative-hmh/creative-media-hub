<script setup lang="ts">
import { ref, watch, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';
import { DialogTitle } from '@/components/ui/dialog';
import { api } from '@/lib/http';
import { identify as identifyRoute } from '@/routes/api/organizer';
import {
    X,
    Edit3,
    RotateCcw,
    Check,
    Film,
    Tv,
    Tag,
    Subtitles,
    ArrowRight,
    ChevronDown,
    Search,
    Sparkles,
} from '@lucide/vue';

export interface SeriesFolderMigration {
    series_id?: number | null;
    series_title: string;
    old_folder: string;
    new_folder: string;
    old_label: string;
    new_label: string;
    new_end_year?: number | null;
    affected_episodes_count: number;
    affected_subtitles_count: number;
    action: string;
}

export interface PlanItem {
    id: string;
    source_path: string;
    destination_path: string;
    filename: string;
    clean_title: string;
    collection_name?: string | null;
    collection_id?: number | null;
    genre?: string | null;
    genres?: string[];
    genre_candidates?: Array<{ genre: string; score: number }>;
    classification_source?: string;
    classification_confidence?: 'high' | 'medium' | 'low';
    needs_review?: boolean;
    classification_reason?: string;
    tmdb_id?: number | null;
    imdb_id?: string | null;
    poster_path?: string | null;
    series_folder_migration?: SeriesFolderMigration | null;
    type: 'movie' | 'series';
    year?: string | number | null;
    season?: number | null;
    episode?: number | null;
    episode_title?: string | null;
    resolution?: string | null;
    size_bytes?: number;
    size_formatted?: string;
    status: string;
    selected: boolean;
    subtitles?: Array<{
        source: string;
        destination: string;
        language?: string;
        exists?: boolean;
    }>;
    is_manually_edited?: boolean;
    original_item?: PlanItem;
}

interface IdentifyResultHit {
    provider: string;
    media_type: 'movie' | 'series';
    tmdb_id: number | null;
    imdb_id: string | null;
    title: string;
    original_title: string | null;
    release_year: number | null;
    end_year: number | null;
    original_language: string | null;
    origin_country: string | null;
    collection_name: string | null;
    poster_path: string | null;
    genres: string[];
    recommended_genre: string;
    rating: number | null;
}

const props = defineProps<{
    isOpen: boolean;
    item: PlanItem | null;
    movieTemplate: string;
    seriesTemplate: string;
    targetRoot: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'save', updatedItem: PlanItem): void;
    (e: 'reset', item: PlanItem): void;
}>();

const { t } = useI18n();

// Form state
const type = ref<'movie' | 'series'>('movie');
const customCategory = ref('');
const showCustomCategoryInput = ref(false);

const cleanTitle = ref('');
const year = ref('');
const season = ref<number | string>('');
const episode = ref<number | string>('');
const episodeTitle = ref('');
const collectionName = ref('');
const genre = ref('');
const resolution = ref('');
const customPathOverride = ref(false);
const manualDestinationPath = ref('');

// Popular genres dropdown suggestions
const commonGenres = [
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

const identifyQuery = ref('');
const isIdentifying = ref(false);
const identifyResults = ref<IdentifyResultHit[]>([]);
const identifyAttempted = ref(false);
const selectedTmdbId = ref<number | null>(null);
const selectedImdbId = ref<string | null>(null);
const selectedGenresList = ref<string[]>([]);

const runIdentifySearch = async () => {
    const q = (identifyQuery.value || cleanTitle.value).trim();
    if (!q) return;
    isIdentifying.value = true;
    identifyAttempted.value = true;
    try {
        const res = await api.get<{
            success: boolean;
            results: IdentifyResultHit[];
        }>(
            identifyRoute.url({
                query: {
                    query: q,
                    type: type.value,
                    year: year.value ? Number(year.value) : undefined,
                },
            }),
        );
        identifyResults.value = res.results ?? [];
    } catch {
        identifyResults.value = [];
    } finally {
        isIdentifying.value = false;
    }
};

const applyIdentifyHit = (hit: IdentifyResultHit) => {
    cleanTitle.value = hit.title || cleanTitle.value;
    if (hit.release_year) {
        year.value =
            hit.end_year && hit.end_year > hit.release_year
                ? `${hit.release_year} - ${hit.end_year}`
                : String(hit.release_year);
    }
    if (hit.recommended_genre) {
        genre.value = hit.recommended_genre;
    }
    if (hit.collection_name) {
        collectionName.value = hit.collection_name;
    }
    selectedTmdbId.value = hit.tmdb_id;
    selectedImdbId.value = hit.imdb_id;
    selectedGenresList.value = hit.genres ?? [];
    identifyResults.value = [];
};

const isGenreDropdownOpen = ref(false);

const filteredGenres = computed(() => {
    if (!genre.value) return commonGenres;
    const q = genre.value.trim().toLowerCase();
    const matched = commonGenres.filter((g) => g.toLowerCase().includes(q));
    return matched.length > 0 ? matched : commonGenres;
});

const isGenreActive = (g: string) => {
    if (!genre.value) return false;
    const current = genre.value.trim().toLowerCase();
    return (
        current === g.toLowerCase() ||
        current
            .split(',')
            .map((s) => s.trim().toLowerCase())
            .includes(g.toLowerCase())
    );
};

const selectGenre = (g: string) => {
    if (genre.value.trim().toLowerCase() === g.toLowerCase()) {
        genre.value = '';
    } else {
        genre.value = g;
    }
    isGenreDropdownOpen.value = false;
};

const clearGenre = () => {
    genre.value = '';
    isGenreDropdownOpen.value = false;
};

const setCategoryPreset = (
    categoryType: 'movie' | 'series',
    categoryFolder = '',
) => {
    type.value = categoryType;
    customCategory.value = categoryFolder;
    showCustomCategoryInput.value = false;
};

watch(
    () => props.item,
    (newItem) => {
        if (newItem) {
            type.value = newItem.type || 'movie';
            if (newItem.destination_path) {
                const norm = newItem.destination_path.replace(/\\/g, '/');
                if (norm.includes('/TV Shows/Arabic Series/')) {
                    customCategory.value = 'TV Shows/Arabic Series';
                } else if (norm.includes('/Anime/')) {
                    customCategory.value = 'Anime';
                } else if (norm.includes('/Documentaries/')) {
                    customCategory.value = 'Documentaries';
                } else {
                    customCategory.value = '';
                }
            } else {
                customCategory.value = '';
            }
            showCustomCategoryInput.value =
                !!customCategory.value &&
                !['TV Shows/Arabic Series', 'Anime', 'Documentaries'].includes(
                    customCategory.value,
                );

            cleanTitle.value = newItem.clean_title || '';
            year.value = newItem.year ? String(newItem.year) : '';
            season.value =
                newItem.season !== null && newItem.season !== undefined
                    ? newItem.season
                    : 1;
            episode.value =
                newItem.episode !== null && newItem.episode !== undefined
                    ? newItem.episode
                    : 1;
            episodeTitle.value = newItem.episode_title || '';
            collectionName.value = newItem.collection_name || '';
            genre.value = newItem.genre || '';
            resolution.value = newItem.resolution || '1080p';
            manualDestinationPath.value = newItem.destination_path || '';
            identifyQuery.value = newItem.clean_title || '';
            identifyResults.value = [];
            identifyAttempted.value = false;
            selectedTmdbId.value = newItem.tmdb_id ?? null;
            selectedImdbId.value = newItem.imdb_id ?? null;
            selectedGenresList.value = newItem.genres ?? [];
            customPathOverride.value =
                !!newItem.is_manually_edited && !isPathGeneratedFromTemplate();
        }
    },
    { immediate: true },
);

function sanitizeSegment(val: string): string {
    return val.replace(/[<>:"/\\|?*]/g, '').trim();
}

function sanitizePathCategory(val: string): string {
    return val
        .replace(/\\/g, '/')
        .replace(/[<>:"|?*]/g, '')
        .split('/')
        .map((s) => s.trim())
        .filter(Boolean)
        .join('/');
}

function isPathGeneratedFromTemplate(): boolean {
    return true;
}

// Compute live recalculated destination path
const calculatedDestination = computed(() => {
    if (customPathOverride.value && manualDestinationPath.value.trim()) {
        return manualDestinationPath.value.trim().replace(/\\/g, '/');
    }

    if (!props.item) return '';

    const root = (props.targetRoot || 'H:/Entertainment')
        .replace(/\\/g, '/')
        .replace(/\/+$/, '');
    const isSeries = type.value === 'series';
    const pattern = isSeries ? props.seriesTemplate : props.movieTemplate;

    const ext = props.item.filename.split('.').pop() || 'mkv';
    const sTitle = sanitizeSegment(cleanTitle.value || 'Unknown');
    const sYear = sanitizeSegment(year.value || '');
    const sColl = sanitizeSegment(collectionName.value || '');
    const sGenre = sanitizeSegment(genre.value || '');
    const sRes = sanitizeSegment(resolution.value || '1080p');
    const sEpTitle = sanitizeSegment(episodeTitle.value || '');
    const sNum = parseInt(String(season.value), 10) || 1;
    const epNum = parseInt(String(episode.value), 10) || 1;

    const effectiveTypeDir = customCategory.value.trim()
        ? sanitizePathCategory(customCategory.value.trim())
        : isSeries
          ? 'TV Shows'
          : 'Movies';

    let path = pattern
        .replace(/{Type}/g, effectiveTypeDir)
        .replace(/{Title}/g, sTitle)
        .replace(/{CleanResolution}/g, sRes)
        .replace(/{Resolution}/g, sRes)
        .replace(/{ext}/g, ext);

    if (sColl) {
        path = path.replace(/{Collection}/g, sColl);
    } else {
        path = path
            .replace(/\/Collections\/{Collection}/g, '')
            .replace(/Collections\/{Collection}\//g, '')
            .replace(/\/{Collection}/g, '')
            .replace(/{Collection}\//g, '')
            .replace(/{Collection}/g, '');
    }

    if (sGenre) {
        path = path.replace(/{Genre}/g, sGenre);
    } else {
        path = path
            .replace(/\/{Genre}/g, '')
            .replace(/{Genre}\//g, '')
            .replace(/{Genre}/g, '');
    }

    if (sYear) {
        path = path.replace(/{Year}/g, sYear);
    } else {
        path = path
            .replace(/\s*\({Year}\)/g, '')
            .replace(/\({Year}\)/g, '')
            .replace(/{Year}/g, '');
    }

    if (isSeries) {
        path = path
            .replace(/{Season:02}/g, String(sNum).padStart(2, '0'))
            .replace(/{Episode:02}/g, String(epNum).padStart(2, '0'));

        if (sEpTitle) {
            path = path.replace(/{EpisodeTitle}/g, sEpTitle);
        } else {
            path = path
                .replace(/\s*-\s*{EpisodeTitle}/g, '')
                .replace(/{EpisodeTitle}/g, '');
        }
    }

    path = path.replace(/\/+/g, '/').replace(/\s+/g, ' ').trim();
    path = path
        .replace(/\[\s*\]/g, '')
        .replace(/\(\s*\)/g, '')
        .replace(/\s+\./g, '.');

    return `${root}/${path}`.replace(/\/+/g, '/');
});

// Calculate companion subtitles destination based on updated destination path
const updatedSubtitles = computed(() => {
    if (!props.item?.subtitles || props.item.subtitles.length === 0) return [];

    const dest = calculatedDestination.value;
    const destDir = dest.substring(0, dest.lastIndexOf('/'));
    const fullFileName = dest.substring(dest.lastIndexOf('/') + 1);
    const destBase =
        fullFileName.substring(0, fullFileName.lastIndexOf('.')) ||
        fullFileName;

    return props.item.subtitles.map((sub) => {
        const lang = sub.language || 'und';
        const langSuffix = ['ar', 'en', 'fr', 'es', 'de'].includes(lang)
            ? `.${lang}`
            : '';
        const subExt = sub.destination?.split('.').pop() || 'srt';
        return {
            ...sub,
            destination: `${destDir}/${destBase}${langSuffix}.${subExt}`,
        };
    });
});

function handleSave() {
    if (!props.item) return;

    const original =
        props.item.original_item || JSON.parse(JSON.stringify(props.item));

    const updated: PlanItem = {
        ...props.item,
        original_item: original,
        is_manually_edited: true,
        type: type.value,
        clean_title: cleanTitle.value.trim(),
        year: year.value.trim() ? year.value.trim() : null,
        season:
            type.value === 'series'
                ? parseInt(String(season.value), 10) || 1
                : null,
        episode:
            type.value === 'series'
                ? parseInt(String(episode.value), 10) || 1
                : null,
        episode_title:
            type.value === 'series' ? episodeTitle.value.trim() : null,
        collection_name: collectionName.value.trim()
            ? collectionName.value.trim()
            : null,
        genre: genre.value.trim() ? genre.value.trim() : null,
        genres:
            selectedGenresList.value.length > 0
                ? selectedGenresList.value
                : genre.value.trim()
                  ? [genre.value.trim()]
                  : [],
        tmdb_id: selectedTmdbId.value,
        imdb_id: selectedImdbId.value,
        classification_source: 'pinned_manual',
        classification_confidence: 'high',
        needs_review: false,
        resolution: resolution.value.trim()
            ? resolution.value.trim()
            : props.item.resolution,
        destination_path: calculatedDestination.value,
        subtitles: updatedSubtitles.value,
        status: 'ready',
        selected: true,
    };

    emit('save', updated);
    emit('close');
}

function handleReset() {
    if (!props.item) return;
    if (props.item.original_item) {
        emit('reset', props.item.original_item);
    }
    emit('close');
}
</script>

<template>
    <BaseModal
        :open="isOpen && !!item"
        :title="t('organizer.manual_item_correction_path_override')"
        size="xl"
        body-class="custom-scrollbar min-h-0 flex-1 space-y-6 overflow-y-auto px-5 py-4 text-xs sm:px-6"
        @close="emit('close')"
    >
        <template v-if="item" #header>
            <div class="flex min-w-0 items-center gap-3">
                <div
                    class="border-primary/35 bg-primary/15 text-primary flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border"
                >
                    <Edit3 class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <DialogTitle
                        as="h3"
                        class="text-foreground flex items-center gap-2 text-base font-black"
                    >
                        <span>{{
                            t('organizer.manual_item_correction_path_override')
                        }}</span>
                        <span
                            v-if="item.is_manually_edited"
                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 text-2xs rounded-full border px-2 py-0.5 font-bold"
                        >
                            {{ t('organizer.edited') }}
                        </span>
                    </DialogTitle>
                    <p
                        class="text-muted-foreground max-w-lg truncate font-mono text-xs"
                        :title="item.filename"
                    >
                        {{ item.filename }}
                    </p>
                </div>
            </div>
        </template>

        <template v-if="item">
            <!-- Source Path Info -->
            <div
                class="cf-glass border-border/70 space-y-1 rounded-2xl border p-3.5"
            >
                <div
                    class="text-muted-foreground text-2xs font-bold tracking-wider uppercase"
                >
                    {{ t('organizer.current_source_path_on_disk') }}
                </div>
                <div
                    class="text-foreground truncate font-mono"
                    :title="item.source_path"
                >
                    {{ item.source_path }}
                </div>
            </div>

            <!-- Media Type & Category Preset Selector -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <label class="text-foreground block font-bold">
                        {{ t('organizer.category_media_type_target_folder') }}
                    </label>
                    <button
                        type="button"
                        @click="
                            showCustomCategoryInput = !showCustomCategoryInput
                        "
                        class="text-primary cursor-pointer text-xs font-bold transition-colors hover:brightness-110"
                    >
                        {{
                            showCustomCategoryInput
                                ? t('organizer.hide_custom')
                                : t('organizer.custom_category_folder')
                        }}
                    </button>
                </div>

                <!-- Category Preset Buttons -->
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    <!-- Movies -->
                    <button
                        type="button"
                        @click="setCategoryPreset('movie')"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border p-2.5 font-bold transition',
                            type === 'movie' && !customCategory
                                ? 'border-primary bg-primary/20 text-primary ring-primary/50 shadow-md ring-1'
                                : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/40 hover:text-foreground',
                        ]"
                    >
                        <Film class="h-4 w-4" />
                        <span class="text-xs">{{ t('organizer.movies') }}</span>
                    </button>

                    <!-- TV Series -->
                    <button
                        type="button"
                        @click="setCategoryPreset('series')"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border p-2.5 font-bold transition',
                            type === 'series' && !customCategory
                                ? 'border-accent-400 bg-accent-500/20 text-accent-300 ring-accent-500/50 shadow-md ring-1'
                                : 'cf-glass border-border/70 text-muted-foreground hover:text-foreground hover:border-accent-500/40',
                        ]"
                    >
                        <Tv class="h-4 w-4" />
                        <span class="text-xs">{{
                            t('organizer.tv_shows')
                        }}</span>
                    </button>

                    <!-- Arabic Series -->
                    <button
                        type="button"
                        @click="
                            setCategoryPreset(
                                'series',
                                'TV Shows/Arabic Series',
                            )
                        "
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border p-2.5 font-bold transition',
                            customCategory === 'TV Shows/Arabic Series'
                                ? 'border-success-400 bg-success-500/20 text-success-300 ring-success-500/50 shadow-md ring-1'
                                : 'cf-glass border-border/70 text-muted-foreground hover:text-foreground hover:border-success-500/40',
                        ]"
                    >
                        <span class="text-sm">🕌</span>
                        <span class="text-xs">{{
                            t('organizer.arabic_series')
                        }}</span>
                    </button>

                    <!-- Anime -->
                    <button
                        type="button"
                        @click="setCategoryPreset('series', 'Anime')"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border p-2.5 font-bold transition',
                            customCategory === 'Anime'
                                ? 'border-danger-400 bg-danger-500/20 text-danger-300 ring-danger-500/50 shadow-md ring-1'
                                : 'cf-glass border-border/70 text-muted-foreground hover:text-foreground hover:border-danger-500/40',
                        ]"
                    >
                        <span class="text-sm">🎌</span>
                        <span class="text-xs">{{ t('organizer.anime') }}</span>
                    </button>

                    <!-- Documentaries -->
                    <button
                        type="button"
                        @click="setCategoryPreset('movie', 'Documentaries')"
                        :class="[
                            'col-span-2 flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border p-2.5 font-bold transition sm:col-span-1',
                            customCategory === 'Documentaries'
                                ? 'border-warning-400 bg-warning-500/20 text-warning-300 ring-warning-500/50 shadow-md ring-1'
                                : 'cf-glass border-border/70 text-muted-foreground hover:text-foreground hover:border-warning-500/40',
                        ]"
                    >
                        <span class="text-sm">📽️</span>
                        <span class="text-xs">{{
                            t('organizer.documentary')
                        }}</span>
                    </button>
                </div>

                <!-- Optional Custom Category Folder Input -->
                <div v-if="showCustomCategoryInput" class="pt-1">
                    <input
                        v-model="customCategory"
                        type="text"
                        class="cf-field border-primary/40 text-primary w-full px-3.5 font-mono text-xs"
                        :placeholder="
                            type === 'series'
                                ? 'e.g. TV Shows/Anime or Cartoons'
                                : 'e.g. Movies/4K UHD or Animation'
                        "
                    />
                </div>
            </div>

            <!-- Identify via TMDb / OMDb Online Search -->
            <div
                class="cf-glass border-primary/25 bg-primary/5 space-y-2.5 rounded-2xl border p-3.5"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <Sparkles class="text-primary size-3.5" />
                        <span
                            class="text-foreground text-xs font-bold tracking-wider uppercase"
                        >
                            {{ t('organizer.identify_via_tmdb_omdb') }}
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-3.5 -translate-y-1/2"
                        />
                        <input
                            v-model="identifyQuery"
                            type="text"
                            @keydown.enter.prevent="runIdentifySearch"
                            :placeholder="t('organizer.identify_placeholder')"
                            class="cf-field w-full ps-8 pe-3 text-xs"
                        />
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="isIdentifying"
                        @click="runIdentifySearch"
                    >
                        {{
                            isIdentifying
                                ? t('organizer.searching')
                                : t('organizer.identify_btn')
                        }}
                    </Button>
                </div>

                <div
                    v-if="identifyResults.length > 0"
                    class="border-border/70 divide-border/50 max-h-44 divide-y overflow-y-auto rounded-xl border bg-black/20"
                >
                    <button
                        v-for="hit in identifyResults"
                        :key="`${hit.provider}-${hit.tmdb_id ?? hit.imdb_id ?? hit.title}`"
                        type="button"
                        @click="applyIdentifyHit(hit)"
                        class="hover:bg-primary/15 flex w-full cursor-pointer items-center justify-between gap-3 px-3 py-2 text-start text-xs transition"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="text-foreground truncate font-bold">
                                {{ hit.title }}
                                <span
                                    v-if="hit.release_year"
                                    class="text-muted-foreground font-mono"
                                >
                                    ({{ hit.release_year }})
                                </span>
                            </div>
                            <div
                                class="text-muted-foreground text-2xs truncate"
                            >
                                {{ hit.genres.join(', ') }}
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <span
                                class="border-primary/30 bg-primary/15 text-primary text-2xs rounded border px-1.5 py-0.5 font-bold"
                            >
                                {{ hit.recommended_genre }}
                            </span>
                            <span
                                class="border-border text-muted-foreground text-2xs rounded border px-1.5 py-0.5 font-mono"
                            >
                                {{ hit.provider }}
                            </span>
                        </div>
                    </button>
                </div>
                <p
                    v-else-if="identifyAttempted && !isIdentifying"
                    class="text-muted-foreground text-2xs"
                >
                    {{ t('organizer.no_identify_results') }}
                </p>
            </div>

            <!-- Core Metadata Grid -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <!-- Title -->
                <div class="space-y-1.5 md:col-span-2">
                    <label class="text-foreground block font-bold">
                        {{
                            type === 'series'
                                ? t('organizer.clean_series_title')
                                : t('organizer.clean_movie_title')
                        }}
                    </label>
                    <input
                        v-model="cleanTitle"
                        type="text"
                        class="cf-field placeholder:text-muted-foreground w-full px-3.5"
                        :placeholder="
                            type === 'series'
                                ? 'e.g. Breaking Bad'
                                : 'e.g. Inception'
                        "
                    />
                </div>

                <!-- Year -->
                <div class="space-y-1.5">
                    <label class="text-foreground block font-bold">
                        {{ t('organizer.release_year') }}
                    </label>
                    <input
                        v-model="year"
                        type="text"
                        maxlength="4"
                        class="cf-field placeholder:text-muted-foreground w-full px-3.5 font-mono tabular-nums"
                        placeholder="e.g. 2024"
                    />
                </div>

                <!-- Genre (Interactive Search & Autocomplete) -->
                <div class="relative space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="text-foreground block font-bold">
                            {{ t('organizer.primary_genre') }}
                        </label>
                        <button
                            v-if="genre"
                            type="button"
                            @click="clearGenre"
                            class="text-destructive text-2xs cursor-pointer font-bold transition-colors hover:brightness-110"
                        >
                            {{ t('common.clear') }}
                        </button>
                    </div>

                    <div class="relative">
                        <input
                            v-model="genre"
                            @focus="isGenreDropdownOpen = true"
                            type="text"
                            class="cf-field placeholder:text-muted-foreground w-full ps-3.5 pe-8"
                            placeholder="e.g. Action, Drama, Sci-Fi"
                        />
                        <button
                            :aria-label="t('common.clear')"
                            v-if="genre"
                            type="button"
                            @click="clearGenre"
                            class="text-muted-foreground hover:text-foreground absolute end-2.5 top-1/2 -translate-y-1/2 cursor-pointer p-1"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                        <button
                            :aria-label="t('common.expand')"
                            :aria-expanded="isGenreDropdownOpen"
                            v-else
                            type="button"
                            @click="isGenreDropdownOpen = !isGenreDropdownOpen"
                            class="text-muted-foreground hover:text-foreground absolute end-2.5 top-1/2 -translate-y-1/2 cursor-pointer p-1"
                        >
                            <ChevronDown class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <!-- Filtered Dropdown Popover -->
                    <div
                        v-if="isGenreDropdownOpen"
                        class="cf-glass-popover border-border/80 absolute inset-x-0 top-full z-20 mt-1 max-h-48 space-y-1 overflow-y-auto rounded-2xl border p-2 shadow-2xl backdrop-blur-xl"
                    >
                        <button
                            v-for="g in filteredGenres"
                            :key="g"
                            type="button"
                            @click="selectGenre(g)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-lg px-3 py-1.5 text-start text-xs transition-colors"
                            :class="
                                isGenreActive(g)
                                    ? 'bg-primary/20 text-primary font-bold'
                                    : 'text-foreground hover:bg-muted/60'
                            "
                        >
                            <span>{{ g }}</span>
                            <Check
                                v-if="isGenreActive(g)"
                                class="text-primary h-3.5 w-3.5"
                            />
                        </button>
                    </div>
                </div>

                <!-- Quick Select Genre Badges / Chips -->
                <div class="space-y-1.5 pt-1 md:col-span-2">
                    <div
                        class="text-muted-foreground flex items-center gap-1.5 text-xs font-bold"
                    >
                        <Tag class="text-primary h-3.5 w-3.5" />
                        <span>{{
                            t('organizer.popular_genres_click_to_select')
                        }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="g in commonGenres"
                            :key="g"
                            type="button"
                            @click="selectGenre(g)"
                            :class="[
                                'flex cursor-pointer items-center gap-1.5 rounded-xl border px-2.5 py-1 text-xs font-bold transition',
                                isGenreActive(g)
                                    ? 'border-primary bg-primary/20 text-primary ring-primary/40 scale-105 shadow-sm ring-1'
                                    : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/35 hover:text-foreground',
                            ]"
                        >
                            <span>{{ g }}</span>
                            <Check
                                v-if="isGenreActive(g)"
                                class="text-primary h-3 w-3"
                            />
                        </button>
                    </div>
                </div>

                <!-- Series Specific Fields -->
                <template v-if="type === 'series'">
                    <div class="space-y-1.5">
                        <label class="text-foreground block font-bold">
                            {{ t('organizer.season_number') }}
                        </label>
                        <input
                            v-model.number="season"
                            type="number"
                            min="1"
                            max="99"
                            class="cf-field placeholder:text-muted-foreground w-full px-3.5 font-mono tabular-nums"
                            placeholder="1"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-foreground block font-bold">
                            {{ t('organizer.episode_number') }}
                        </label>
                        <input
                            v-model.number="episode"
                            type="number"
                            min="1"
                            max="999"
                            class="cf-field placeholder:text-muted-foreground w-full px-3.5 font-mono tabular-nums"
                            placeholder="1"
                        />
                    </div>

                    <div class="space-y-1.5 md:col-span-2">
                        <label class="text-foreground block font-bold">
                            {{ t('organizer.episode_title_optional') }}
                        </label>
                        <input
                            v-model="episodeTitle"
                            type="text"
                            class="cf-field placeholder:text-muted-foreground w-full px-3.5"
                            placeholder="e.g. Pilot, Ozymandias"
                        />
                    </div>
                </template>

                <!-- Movie Specific: Collection -->
                <div v-if="type === 'movie'" class="space-y-1.5 md:col-span-2">
                    <label
                        class="text-foreground flex items-center justify-between font-bold"
                    >
                        <span>{{
                            t('organizer.movie_collection_franchise')
                        }}</span>
                        <span
                            class="text-muted-foreground text-2xs font-normal"
                        >
                            {{
                                t('organizer.leave_blank_for_standalone_films')
                            }}
                        </span>
                    </label>
                    <input
                        v-model="collectionName"
                        type="text"
                        class="cf-field placeholder:text-muted-foreground w-full px-3.5"
                        placeholder="e.g. Harry Potter Collection, Marvel Cinematic Universe"
                    />
                </div>
            </div>

            <!-- Custom Path Override Toggle -->
            <div class="border-border/70 space-y-3 border-t pt-2">
                <div class="flex items-center justify-between">
                    <label
                        class="flex cursor-pointer items-center gap-2 select-none"
                    >
                        <input
                            type="checkbox"
                            v-model="customPathOverride"
                            class="border-border bg-card text-primary cursor-pointer rounded focus:ring-0"
                        />
                        <span class="text-foreground font-bold">
                            {{
                                t(
                                    'organizer.direct_path_override_manual_custom',
                                )
                            }}
                        </span>
                    </label>
                </div>

                <div v-if="customPathOverride">
                    <input
                        v-model="manualDestinationPath"
                        type="text"
                        class="cf-field border-primary/50 text-primary w-full px-3.5 font-mono text-xs"
                        :placeholder="calculatedDestination"
                    />
                </div>
            </div>

            <!-- Live Result Destination Preview -->
            <div
                class="border-primary/35 bg-primary/10 space-y-2.5 rounded-2xl border p-4"
            >
                <div
                    class="text-primary flex items-center justify-between text-xs font-bold"
                >
                    <span class="flex items-center gap-1.5">
                        <ArrowRight class="h-3.5 w-3.5 rtl:rotate-180" />
                        <span>{{
                            t('organizer.calculated_final_destination_path')
                        }}</span>
                    </span>
                    <div class="text-2xs flex items-center gap-1.5 font-mono">
                        <span
                            class="border-primary/35 bg-primary/15 text-primary rounded-md border px-2 py-0.5"
                        >
                            {{
                                customCategory ||
                                (type === 'series' ? 'TV Shows' : 'Movies')
                            }}
                        </span>
                        <span
                            v-if="genre"
                            class="border-accent-400/30 bg-accent-500/15 text-accent-300 rounded-md border px-2 py-0.5"
                        >
                            {{ genre }}
                        </span>
                    </div>
                </div>
                <div
                    class="border-border/60 text-foreground rounded-xl border bg-black/50 p-2.5 font-mono text-xs break-all select-all"
                >
                    {{ calculatedDestination }}
                </div>
            </div>

            <!-- Companion Subtitles Preview -->
            <div v-if="updatedSubtitles.length > 0" class="space-y-2">
                <div
                    class="text-foreground flex items-center gap-1.5 text-xs font-bold"
                >
                    <Subtitles class="text-primary h-3.5 w-3.5" />
                    <span>{{
                        t('organizer.companion_subtitles_synced', {
                            count: updatedSubtitles.length,
                        })
                    }}</span>
                </div>
                <div class="space-y-1.5">
                    <div
                        v-for="(sub, idx) in updatedSubtitles"
                        :key="idx"
                        class="cf-glass border-border/70 text-foreground flex items-center justify-between gap-2 rounded-xl border p-2.5 font-mono text-xs"
                    >
                        <span
                            class="flex-1 truncate"
                            :title="sub.destination"
                            >{{ sub.destination }}</span
                        >
                        <span
                            class="border-primary/30 bg-primary/10 text-primary text-2xs shrink-0 rounded border px-1.5 py-0.5 font-bold uppercase"
                        >
                            {{ sub.language || 'und' }}
                        </span>
                    </div>
                </div>
            </div>
        </template>

        <template v-if="item" #footer>
            <div class="flex w-full items-center justify-between gap-3">
                <div>
                    <Button
                        v-if="item.is_manually_edited"
                        variant="outline"
                        class="border-warning-500/35 text-warning-400 hover:bg-warning-500/15 hover:text-warning-300"
                        @click="handleReset"
                    >
                        <RotateCcw class="size-3.5" />
                        <span>{{ t('organizer.reset_to_auto_proposal') }}</span>
                    </Button>
                </div>

                <div class="flex items-center gap-3">
                    <Button variant="outline" @click="emit('close')">
                        {{ t('organizer.cancel') }}
                    </Button>

                    <Button @click="handleSave">
                        <Check class="h-4 w-4" />
                        <span>{{ t('organizer.apply_corrections') }}</span>
                    </Button>
                </div>
            </div>
        </template>
    </BaseModal>
</template>
