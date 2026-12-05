<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { X, Search, Download, Loader2, Sparkles, Star } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { api, isHttpError } from '@/lib/http';
import { download, search } from '@/routes/api/subtitles';
import type { Subtitle } from '@/types';

/** A single online subtitle hit returned by `/api/subtitles/search`. */
interface SubtitleSearchResult {
    id?: string | number;
    subtitle_id?: string | number;
    file_id?: string | number;
    language?: string;
    provider?: string;
    source?: string;
    release?: string;
    release_name?: string;
    title?: string;
    file_name?: string;
    format?: string;
    rating?: number | string;
    downloads?: number | string;
    download_url?: string;
}

/** The media being played (movie or episode payload from the player). */
interface SubtitleSearchTarget {
    id?: number;
    watchable_id?: number;
    title?: string;
    series_title?: string;
    series?: { title?: string } | null;
}

const props = defineProps<{
    isOpen: boolean;
    item: SubtitleSearchTarget | null;
    isEpisode: boolean;
    isTranslating?: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'downloaded', subtitle?: Subtitle): void;
    (e: 'translate'): void;
}>();

const { t } = useI18n();
const toast = useToast();

const searchQuery = ref('');
const isSearching = ref(false);
const searchResults = ref<SubtitleSearchResult[]>([]);
const downloadingId = ref<string | number | null>(null);
const selectedLangFilter = ref<'ar,en' | 'ar' | 'en'>('ar,en');
const selectedSourceFilter = ref<
    'all' | 'subsense' | 'opensubtitles' | 'subdl' | 'yts'
>('all');

const normalizeLangCode = (lang: unknown): string => {
    const l = String(lang || '')
        .toLowerCase()
        .trim();
    if (l === 'ara' || l.includes('arab') || l === 'ar') return 'ar';
    if (l === 'eng' || l.includes('engl') || l === 'en') return 'en';
    return l || 'en';
};

const getItemId = (res: SubtitleSearchResult): string =>
    String(res?.subtitle_id ?? res?.id ?? '');

const languageFilteredResults = computed(() => {
    const list = Array.isArray(searchResults.value)
        ? [...searchResults.value]
        : [];
    const filtered = list.filter((res) => {
        const l = normalizeLangCode(res.language);
        if (selectedLangFilter.value === 'ar') return l === 'ar';
        if (selectedLangFilter.value === 'en') return l === 'en';
        return true;
    });

    // Always enforce Arabic-first sorting when showing All (AR First)
    if (selectedLangFilter.value === 'ar,en') {
        filtered.sort((a, b) => {
            const rank = (code: string) =>
                code === 'ar' ? 0 : code === 'en' ? 1 : 2;
            const cmp =
                rank(normalizeLangCode(a.language)) -
                rank(normalizeLangCode(b.language));
            if (cmp !== 0) return cmp;
            return (
                (Number(b.rating) || 0) - (Number(a.rating) || 0) ||
                (Number(b.downloads) || 0) - (Number(a.downloads) || 0)
            );
        });
    }

    return filtered;
});

const matchesSourceFilter = (
    res: SubtitleSearchResult,
    filterKey: 'subsense' | 'opensubtitles' | 'subdl' | 'yts',
): boolean => {
    const provider = String(res?.provider || '').toLowerCase();
    const source = String(res?.source || '').toLowerCase();
    if (filterKey === 'subsense') return provider.includes('subsense');
    if (filterKey === 'opensubtitles')
        return source === 'opensubtitles' || provider.includes('opensubtitles');
    if (filterKey === 'subdl')
        return source === 'subdl' || provider.includes('subdl');
    if (filterKey === 'yts')
        return source.includes('yts') || provider.includes('yts');
    return true;
};

const sourceCounts = computed(() => {
    const items = languageFilteredResults.value;
    return {
        all: items.length,
        subsense: items.filter((r) => matchesSourceFilter(r, 'subsense'))
            .length,
        opensubtitles: items.filter((r) =>
            matchesSourceFilter(r, 'opensubtitles'),
        ).length,
        subdl: items.filter((r) => matchesSourceFilter(r, 'subdl')).length,
        yts: items.filter((r) => matchesSourceFilter(r, 'yts')).length,
    };
});

const filteredResults = computed(() => {
    const items = languageFilteredResults.value;
    if (selectedSourceFilter.value === 'all') {
        return items;
    }
    return items.filter((r) =>
        matchesSourceFilter(
            r,
            selectedSourceFilter.value as Exclude<
                typeof selectedSourceFilter.value,
                'all'
            >,
        ),
    );
});

const initQuery = () => {
    if (props.isEpisode) {
        searchQuery.value =
            props.item?.series?.title ||
            props.item?.series_title ||
            props.item?.title ||
            '';
    } else {
        searchQuery.value = (props.item?.title || '')
            .replace(/\s*\(\d{4}\).*$/, '')
            .trim();
    }
};

watch(
    () => props.isOpen,
    (open) => {
        if (open) {
            selectedLangFilter.value = 'ar,en';
            selectedSourceFilter.value = 'all';
            initQuery();
            performSearch();
        } else {
            searchResults.value = [];
        }
    },
);

const setLangFilter = (langFilter: 'ar,en' | 'ar' | 'en') => {
    selectedLangFilter.value = langFilter;
    selectedSourceFilter.value = 'all';
    performSearch();
};

const performSearch = async () => {
    if (!searchQuery.value.trim()) return;
    isSearching.value = true;
    try {
        const type = props.isEpisode ? 'episode' : 'movie';
        const id = props.item?.watchable_id || props.item?.id;
        const data = await api.get<{ results?: SubtitleSearchResult[] }>(
            search(),
            {
                query: {
                    media_type: type,
                    type: type,
                    media_id: String(id),
                    id: String(id),
                    query: searchQuery.value,
                    q: searchQuery.value,
                    language: selectedLangFilter.value,
                    languages: selectedLangFilter.value,
                },
            },
        );
        searchResults.value = Array.isArray(data.results) ? data.results : [];
    } catch (e) {
        toast.error(t('player.subtitle_search_error'));
    } finally {
        isSearching.value = false;
    }
};

const downloadSubtitle = async (result: SubtitleSearchResult) => {
    const itemId = getItemId(result);
    downloadingId.value = itemId;
    try {
        const type = props.isEpisode ? 'episode' : 'movie';
        const id = props.item?.watchable_id || props.item?.id;
        const releaseLabel =
            result.release ||
            result.release_name ||
            result.title ||
            result.file_name ||
            'Downloaded';
        const fileName = result.file_name || `${releaseLabel}.srt`;
        const data = await api.post<{ subtitle?: Subtitle; message?: string }>(
            download(),
            {
                media_type: type,
                type,
                media_id: id,
                id,
                subtitle_id: itemId,
                file_id: String(result.file_id ?? itemId),
                download_url: result.download_url,
                language: normalizeLangCode(result.language || 'ar'),
                release: releaseLabel,
                release_name: releaseLabel,
                file_name: fileName,
                source: result.source || 'opensubtitles',
            },
        );

        if (data?.subtitle) {
            toast.success(t('player.subtitle_downloaded'));
            emit('downloaded', data.subtitle);
            emit('close');
        } else {
            toast.error(data?.message || t('player.subtitle_download_failed'));
        }
    } catch (e) {
        toast.error(
            isHttpError(e) && e.data?.message
                ? e.data.message
                : t('player.subtitle_download_failed'),
        );
    } finally {
        downloadingId.value = null;
    }
};

const getProviderBadgeClass = (res: SubtitleSearchResult): string => {
    const provider = String(res?.provider || res?.source || '').toLowerCase();
    if (provider.includes('yts'))
        return 'bg-success-500/15 text-success-300 border-success-500/30';
    if (provider.includes('subdl'))
        return 'bg-accent-500/15 text-accent-300 border-accent-500/30';
    if (provider.includes('subsense'))
        return 'bg-accent-500/15 text-accent-300 border-accent-500/30';
    return 'bg-accent-500/15 text-accent-300 border-accent-500/30';
};
</script>

<template>
    <div
        v-if="isOpen"
        class="animate-in fade-in absolute inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-md duration-200"
        @click.self="emit('close')"
    >
        <div
            class="bg-surface-raised/95 w-full max-w-2xl space-y-4 rounded-3xl border border-white/10 p-6 shadow-2xl"
        >
            <!-- Header -->
            <div
                class="flex items-center justify-between border-b border-white/10 pb-3"
            >
                <div class="flex items-center gap-2">
                    <Search class="text-accent-400 h-5 w-5" />
                    <h3 class="text-base font-bold text-white">
                        {{ t('player.search_online_subtitles') }}
                    </h3>
                </div>
                <button
                    :aria-label="t('common.close')"
                    @click="emit('close')"
                    class="text-muted-foreground rounded-xl p-2 transition hover:bg-white/10 hover:text-white"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- AI Arabic Subtitle Translator Banner -->
            <div
                class="border-success-500/30 from-success-500/10 via-accent-500/10 flex items-center justify-between gap-3 rounded-2xl border bg-gradient-to-r to-transparent p-3.5"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <div
                        class="border-success-500/30 bg-success-500/20 text-success-400 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border"
                    >
                        <Sparkles class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-xs font-bold text-white">
                            {{ t('player.instant_arabic_translation') }}
                        </div>
                        <div class="text-success-300/80 truncate text-[11px]">
                            {{ t('player.ai_synthesized_arabic') }}
                        </div>
                    </div>
                </div>
                <button
                    type="button"
                    @click="emit('translate')"
                    :disabled="props.isTranslating"
                    class="bg-success-600 shadow-success-500/20 hover:bg-success-500 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-white shadow-md transition disabled:opacity-50"
                >
                    <Loader2
                        v-if="props.isTranslating"
                        class="h-3.5 w-3.5 animate-spin"
                    />
                    <Sparkles v-else class="h-3.5 w-3.5" />
                    <span>{{
                        props.isTranslating
                            ? t('player.translating')
                            : t('player.translate_now')
                    }}</span>
                </button>
            </div>

            <!-- Search Form -->
            <form
                @submit.prevent="performSearch"
                class="flex items-center gap-2"
            >
                <input
                    v-model="searchQuery"
                    type="text"
                    :placeholder="t('player.search_subtitles_placeholder')"
                    class="focus:border-accent-400 placeholder-ink-muted flex-1 rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 text-xs text-white focus:outline-none"
                />
                <button
                    type="submit"
                    :disabled="isSearching"
                    class="bg-accent-500 hover:bg-accent-400 text-surface flex shrink-0 items-center gap-1.5 rounded-xl px-4 py-2.5 text-xs font-bold transition disabled:opacity-50"
                >
                    <Loader2 v-if="isSearching" class="h-4 w-4 animate-spin" />
                    <Search v-else class="h-4 w-4" />
                    {{ t('common.search') }}
                </button>
            </form>

            <!-- Language & Source Filters -->
            <div
                class="flex flex-col justify-between gap-2 pt-1 sm:flex-row sm:items-center"
            >
                <!-- Language Filter Pills -->
                <div
                    class="flex items-center gap-1.5 rounded-xl border border-white/10 bg-white/5 p-1"
                >
                    <button
                        type="button"
                        @click="setLangFilter('ar,en')"
                        class="cursor-pointer rounded-lg px-2.5 py-1 text-xs font-bold transition"
                        :class="
                            selectedLangFilter === 'ar,en'
                                ? 'bg-success-500 text-surface shadow-sm'
                                : 'text-ink-soft hover:text-white'
                        "
                    >
                        {{ t('player.all_ar_first') }}
                    </button>
                    <button
                        type="button"
                        @click="setLangFilter('ar')"
                        class="cursor-pointer rounded-lg px-2.5 py-1 text-xs font-bold transition"
                        :class="
                            selectedLangFilter === 'ar'
                                ? 'bg-success-500 text-surface shadow-sm'
                                : 'text-ink-soft hover:text-white'
                        "
                    >
                        {{ t('player.arabic_ar') }}
                    </button>
                    <button
                        type="button"
                        @click="setLangFilter('en')"
                        class="cursor-pointer rounded-lg px-2.5 py-1 text-xs font-bold transition"
                        :class="
                            selectedLangFilter === 'en'
                                ? 'bg-accent-500 text-surface shadow-sm'
                                : 'text-ink-soft hover:text-white'
                        "
                    >
                        {{ t('player.english_en') }}
                    </button>
                </div>

                <!-- Source Filter Pills -->
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="selectedSourceFilter = 'all'"
                        class="cursor-pointer rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                        :class="
                            selectedSourceFilter === 'all'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                        "
                    >
                        {{ t('player.all_sources') }} ({{ sourceCounts.all }})
                    </button>
                    <button
                        v-if="sourceCounts.subsense > 0"
                        type="button"
                        @click="selectedSourceFilter = 'subsense'"
                        class="cursor-pointer rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                        :class="
                            selectedSourceFilter === 'subsense'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                        "
                    >
                        SubSense ({{ sourceCounts.subsense }})
                    </button>
                    <button
                        v-if="sourceCounts.opensubtitles > 0"
                        type="button"
                        @click="selectedSourceFilter = 'opensubtitles'"
                        class="cursor-pointer rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                        :class="
                            selectedSourceFilter === 'opensubtitles'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                        "
                    >
                        OpenSubtitles ({{ sourceCounts.opensubtitles }})
                    </button>
                    <button
                        v-if="sourceCounts.subdl > 0"
                        type="button"
                        @click="selectedSourceFilter = 'subdl'"
                        class="cursor-pointer rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                        :class="
                            selectedSourceFilter === 'subdl'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                                : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                        "
                    >
                        SubDL ({{ sourceCounts.subdl }})
                    </button>
                    <button
                        v-if="sourceCounts.yts > 0"
                        type="button"
                        @click="selectedSourceFilter = 'yts'"
                        class="cursor-pointer rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                        :class="
                            selectedSourceFilter === 'yts'
                                ? 'border-success-500/40 bg-success-500/20 text-success-300'
                                : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white'
                        "
                    >
                        YTS ({{ sourceCounts.yts }})
                    </button>
                </div>
            </div>

            <!-- Results List -->
            <div class="max-h-72 space-y-2 overflow-y-auto pe-1">
                <div
                    v-if="isSearching"
                    class="text-muted-foreground flex items-center justify-center gap-2 py-8 text-center text-xs"
                >
                    <Loader2 class="text-accent-400 h-4 w-4 animate-spin" />
                    {{ t('player.searching_providers') }}
                </div>

                <div
                    v-else-if="filteredResults.length === 0"
                    class="text-ink-muted flex flex-col items-center gap-2.5 py-8 text-center text-xs"
                >
                    <span>{{ t('player.no_subtitles_found') }}</span>
                    <button
                        type="button"
                        @click="emit('translate')"
                        :disabled="props.isTranslating"
                        class="bg-success-600 shadow-success-500/20 hover:bg-success-500 inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold text-white shadow-lg transition disabled:opacity-50"
                    >
                        <Loader2
                            v-if="props.isTranslating"
                            class="h-3.5 w-3.5 animate-spin"
                        />
                        <Sparkles v-else class="h-3.5 w-3.5" />
                        <span>{{
                            props.isTranslating
                                ? t('player.translating_to_arabic')
                                : t('player.generate_arabic_now')
                        }}</span>
                    </button>
                </div>

                <div
                    v-for="res in filteredResults"
                    :key="getItemId(res)"
                    class="hover:border-accent-500/30 flex items-center justify-between gap-3 rounded-2xl border border-white/5 bg-white/5 p-3 transition"
                >
                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex flex-wrap items-center gap-1.5">
                            <!-- Language Pill -->
                            <span
                                class="rounded border px-1.5 py-0.5 text-[11px] font-bold uppercase"
                                :class="
                                    normalizeLangCode(res.language) === 'ar'
                                        ? 'border-success-500/30 bg-success-500/20 text-success-300'
                                        : 'border-info-500/30 bg-info-500/20 text-info-300'
                                "
                            >
                                {{ normalizeLangCode(res.language) }}
                            </span>

                            <!-- Provider / Source Pill -->
                            <span
                                class="rounded border px-1.5 py-0.5 text-[11px] font-bold uppercase"
                                :class="getProviderBadgeClass(res)"
                            >
                                {{
                                    res.provider ||
                                    res.source ||
                                    'OpenSubtitles'
                                }}
                            </span>

                            <!-- Format Badge -->
                            <span
                                class="text-ink-soft rounded bg-white/10 px-1.5 py-0.5 font-mono text-[11px] font-bold uppercase"
                            >
                                {{ res.format || 'srt' }}
                            </span>

                            <!-- Rating & Downloads -->
                            <span
                                v-if="res.rating && Number(res.rating) > 0"
                                class="text-warning-400 inline-flex items-center gap-0.5 text-[11px] font-semibold"
                            >
                                <Star
                                    class="fill-warning-400 text-warning-400 h-3 w-3"
                                />
                                {{ Number(res.rating).toFixed(1) }}
                            </span>
                            <span
                                v-if="
                                    res.downloads && Number(res.downloads) > 0
                                "
                                class="text-muted-foreground text-[11px]"
                            >
                                · {{ Number(res.downloads).toLocaleString() }}
                            </span>
                        </div>
                        <div
                            class="truncate font-mono text-xs font-medium text-white"
                            :title="
                                res.release ||
                                res.file_name ||
                                res.release_name ||
                                res.title
                            "
                        >
                            {{
                                res.release ||
                                res.file_name ||
                                res.release_name ||
                                res.title ||
                                'Subtitle'
                            }}
                        </div>
                    </div>

                    <button
                        @click="downloadSubtitle(res)"
                        :disabled="downloadingId === getItemId(res)"
                        class="border-accent-500/30 bg-accent-500/15 text-accent-300 hover:bg-accent-500/25 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-bold transition disabled:opacity-50"
                        :title="t('player.download_subtitle')"
                        :aria-label="t('player.download_subtitle')"
                    >
                        <Loader2
                            v-if="downloadingId === getItemId(res)"
                            class="h-4 w-4 animate-spin"
                        />
                        <Download v-else class="h-4 w-4" />
                        <span class="hidden sm:inline">{{
                            t('player.apply')
                        }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
