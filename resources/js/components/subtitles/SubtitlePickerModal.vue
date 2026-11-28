<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { api, isHttpError } from '@/lib/http';
import {
    search as searchSubtitlesRoute,
    download as downloadSubtitleRoute,
    generateArabic as generateArabicRoute,
} from '@/routes/api/subtitles';
import type { Subtitle } from '@/types';
import {
    X,
    Search,
    Download,
    Sparkles,
    AlertCircle,
    Loader2,
    Star,
    RefreshCw,
} from '@lucide/vue';

interface SubtitleResult {
    provider: string;
    subtitle_id: string | number;
    language: string;
    language_raw?: string;
    release: string;
    file_name: string;
    download_url?: string;
    source?: string;
    format: string;
    downloads?: number;
    rating?: number;
}

interface MediaContext {
    id: number;
    type?: 'movie' | 'episode';
    title: string;
    title_ar?: string | null;
    year?: number | null;
    imdb_id?: string | null;
    season_number?: number;
    episode_number?: number;
    series_title?: string | null;
    season_info?: string;
    file_path?: string | null;
}

interface SubtitleSearchResponse {
    results?: SubtitleResult[];
    meta?: { engine_used?: string };
}

interface SubtitleActionResponse {
    status?: string;
    message?: string;
    subtitle?: Subtitle;
}

/** Server message from a failed request (JSON body or thrown error). */
const errorMessage = (err: unknown): string | null => {
    if (isHttpError(err)) {
        return (
            (err.data as SubtitleActionResponse | null)?.message || err.message
        );
    }
    return err instanceof Error ? err.message : null;
};

const props = defineProps<{
    isOpen: boolean;
    media: MediaContext | null;
    initialLanguage?: 'ar' | 'en' | string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'downloaded', subtitle: Subtitle | undefined): void;
}>();

const { t, isRTL } = useI18n();
const toast = useToast();

const targetLanguage = ref<'ar' | 'en'>(
    props.initialLanguage === 'en' ? 'en' : 'ar',
);
const searchQuery = ref('');
const isLoading = ref(false);
const isDownloadingId = ref<string | number | null>(null);
const searchResults = ref<SubtitleResult[]>([]);
const enginesQueried = ref<string>('');
const hasSearched = ref(false);

const modalTitle = computed(() => {
    if (!props.media) return t('subtitles.search_and_download_subtitles');
    if (props.media.type === 'episode') {
        const show = props.media.series_title || t('subtitles.series');
        const ep =
            props.media.season_info ||
            `S${props.media.season_number}E${props.media.episode_number}`;
        return `${show} - ${ep} (${props.media.title})`;
    }
    return `${props.media.title} ${props.media.year ? `(${props.media.year})` : ''}`;
});

const filteredResults = computed(() => {
    if (!searchResults.value || !Array.isArray(searchResults.value)) return [];

    return searchResults.value.filter((sub) => {
        if (!targetLanguage.value) return true;
        const subLang = (sub.language || '').toLowerCase();
        if (targetLanguage.value === 'ar') {
            return (
                subLang === 'ar' ||
                subLang === 'ara' ||
                subLang.includes('arab')
            );
        }
        return (
            subLang === 'en' || subLang === 'eng' || subLang.includes('engl')
        );
    });
});

const fetchSubtitles = async () => {
    if (!props.media) return;
    isLoading.value = true;
    hasSearched.value = true;
    searchResults.value = [];

    try {
        const data = await api.get<SubtitleSearchResponse>(
            searchSubtitlesRoute(),
            {
                query: {
                    query:
                        searchQuery.value ||
                        (props.media.type === 'episode'
                            ? props.media.series_title || props.media.title
                            : props.media.title),
                    language: targetLanguage.value,
                    media_id: String(props.media.id),
                    media_type: props.media.type || 'movie',
                    imdb_id: props.media.imdb_id || undefined,
                    year: props.media.year || undefined,
                    season_number: props.media.season_number || undefined,
                    episode_number: props.media.episode_number || undefined,
                },
            },
        );
        searchResults.value = data.results || [];
        enginesQueried.value = data.meta?.engine_used || 'multi-source';

        if (searchResults.value.length === 0) {
            toast.info(
                targetLanguage.value === 'ar'
                    ? 'لم يتم العثور على ترجمة عربية مطابقة، جرب تعديل اسم البحث أو محرك آخر'
                    : 'No subtitles found for this query. Try adjusting title keywords.',
                t('subtitles.no_results'),
            );
        }
    } catch (err) {
        toast.error(
            errorMessage(err) || t('subtitles.failed_to_search_subtitles'),
            t('subtitles.search_error'),
        );
    } finally {
        isLoading.value = false;
    }
};

const handleDownload = async (sub: SubtitleResult) => {
    if (!props.media) return;
    isDownloadingId.value = sub.subtitle_id;

    try {
        const data = await api.post<SubtitleActionResponse>(
            downloadSubtitleRoute(),
            {
                media_id: props.media.id,
                media_type: props.media.type || 'movie',
                language: targetLanguage.value,
                download_url: sub.download_url,
                release: sub.release,
                file_name: sub.file_name,
                source: sub.source,
                file_id: sub.subtitle_id,
            },
        );
        if (data.status === 'error') {
            throw new Error(
                data.message || t('subtitles.failed_to_download_subtitle'),
            );
        }

        toast.success(
            targetLanguage.value === 'ar'
                ? 'تم تحميل وتثبيت الترجمة العربية بنجاح بنقاء UTF-8!'
                : 'Subtitle downloaded and attached successfully!',
            t('subtitles.subtitle_ready'),
        );

        emit('downloaded', data.subtitle);
        emit('close');
    } catch (err) {
        toast.error(
            errorMessage(err) || t('subtitles.error_downloading_subtitle'),
            t('subtitles.download_failed'),
        );
    } finally {
        isDownloadingId.value = null;
    }
};

const setLanguage = (lang: 'ar' | 'en') => {
    if (targetLanguage.value !== lang) {
        targetLanguage.value = lang;
        fetchSubtitles();
    }
};

const isTranslating = ref(false);

const handleGenerateArabicFromEnglish = async () => {
    if (!props.media) return;
    isTranslating.value = true;
    try {
        const data = await api.post<SubtitleActionResponse>(
            generateArabicRoute(),
            {
                media_id: props.media.id,
                media_type: props.media.type || 'movie',
            },
        );
        if (data.status === 'error') {
            throw new Error(
                data.message ||
                    t('subtitles.failed_to_generate_arabic_translation'),
            );
        }

        toast.success(
            t('subtitles.arabic_subtitle_successfully_translated_from_english'),
            t('subtitles.translation_ready'),
        );

        emit('downloaded', data.subtitle);
        emit('close');
    } catch (err) {
        toast.error(
            errorMessage(err) ||
                t('subtitles.error_generating_arabic_subtitle'),
            t('subtitles.translation_failed'),
        );
    } finally {
        isTranslating.value = false;
    }
};

watch(
    () => props.isOpen,
    (newVal) => {
        if (newVal && props.media) {
            targetLanguage.value = props.initialLanguage === 'en' ? 'en' : 'ar';
            searchQuery.value =
                props.media.type === 'episode'
                    ? props.media.series_title || props.media.title
                    : props.media.title;
            fetchSubtitles();
        }
    },
    { immediate: true },
);
</script>

<template>
    <div
        v-if="isOpen"
        class="fixed inset-0 z-[99990] flex items-center justify-center bg-black/80 p-4 backdrop-blur-md transition-opacity sm:p-6"
        :dir="isRTL ? 'rtl' : 'ltr'"
        @click.self="emit('close')"
    >
        <!-- Modal Dialog Container -->
        <div
            class="cf-glass-elevated animate-in fade-in zoom-in-95 border-border/80 bg-card/95 flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-3xl border shadow-2xl duration-200"
            @click.stop
        >
            <!-- Header -->
            <div
                class="border-border/70 bg-background/40 flex items-center justify-between border-b px-6 py-5"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="border-primary/30 bg-primary/15 text-primary flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border"
                    >
                        <Sparkles class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h2
                            class="text-foreground truncate text-base font-bold sm:text-lg"
                        >
                            {{ modalTitle }}
                        </h2>
                        <div
                            class="text-muted-foreground mt-0.5 flex items-center gap-2 text-xs"
                        >
                            <span>{{
                                media?.type === 'episode'
                                    ? t('subtitles.episode')
                                    : t('subtitles.movie')
                            }}</span>
                            <span
                                v-if="media?.imdb_id"
                                class="border-primary/30 bg-primary/10 text-primary rounded border px-1.5 py-0.5 font-mono text-[10px] tabular-nums"
                            >
                                {{ media.imdb_id }}
                            </span>
                            <span
                                v-if="enginesQueried"
                                class="text-muted-foreground/80"
                            >
                                · {{ t('subtitles.sources') }}
                                {{ enginesQueried }}
                            </span>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    class="border-border/60 bg-background/80 text-muted-foreground hover:bg-muted hover:text-foreground flex size-8 cursor-pointer items-center justify-center rounded-xl border transition"
                    @click="emit('close')"
                    :aria-label="t('common.close')"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Controls: Language Switcher & Keyword Query Input -->
            <div
                class="border-border/60 bg-background/30 flex flex-col items-stretch justify-between gap-4 border-b px-6 py-4 sm:flex-row sm:items-center"
            >
                <!-- Language Selector -->
                <div
                    class="cf-glass border-border/80 flex shrink-0 items-center rounded-xl border p-1"
                >
                    <button
                        type="button"
                        class="flex cursor-pointer items-center gap-2 rounded-lg px-4 py-1.5 text-xs font-semibold transition-all duration-200"
                        :class="
                            targetLanguage === 'ar'
                                ? 'bg-primary text-primary-foreground font-bold shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="setLanguage('ar')"
                    >
                        <span>🇪🇬 / 🇸🇦 العربية</span>
                        <span class="text-[10px] opacity-80">(Arabic)</span>
                    </button>
                    <button
                        type="button"
                        class="flex cursor-pointer items-center gap-2 rounded-lg px-4 py-1.5 text-xs font-semibold transition-all duration-200"
                        :class="
                            targetLanguage === 'en'
                                ? 'bg-primary text-primary-foreground font-bold shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="setLanguage('en')"
                    >
                        <span>🇬🇧 English</span>
                        <span class="text-[10px] opacity-80">(الإنجليزية)</span>
                    </button>
                </div>

                <!-- Custom Search Bar -->
                <form
                    class="flex flex-1 items-center gap-2"
                    @submit.prevent="fetchSubtitles"
                >
                    <div class="relative flex-1">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                        />
                        <input
                            v-model="searchQuery"
                            type="text"
                            :placeholder="t('subtitles.title_or_keywords')"
                            class="cf-field border-border/80 bg-card/80 text-foreground placeholder:text-muted-foreground focus:border-primary h-10 w-full rounded-xl border ps-9 pe-4 text-xs transition focus:outline-none"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="isLoading"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border px-4 text-xs font-bold transition disabled:opacity-50"
                    >
                        <RefreshCw v-if="!isLoading" class="h-3.5 w-3.5" />
                        <Loader2
                            v-else
                            class="text-primary h-3.5 w-3.5 animate-spin"
                        />
                        <span>{{ t('common.search') }}</span>
                    </button>

                    <button
                        v-if="targetLanguage === 'ar'"
                        type="button"
                        :disabled="isTranslating"
                        @click="handleGenerateArabicFromEnglish"
                        class="border-primary/40 bg-primary/15 text-primary hover:bg-primary/25 flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold transition active:scale-95 disabled:opacity-50"
                        :title="t('subtitles.translate_full_ar_from_en')"
                    >
                        <Loader2
                            v-if="isTranslating"
                            class="h-3.5 w-3.5 animate-spin"
                        />
                        <Sparkles v-else class="text-primary h-3.5 w-3.5" />
                        <span>{{
                            isTranslating
                                ? t('subtitles.translating_short')
                                : t('subtitles.translate_from_en')
                        }}</span>
                    </button>
                </form>
            </div>

            <!-- Content Body: Subtitle Result List -->
            <div
                class="custom-scrollbar min-h-[300px] flex-1 space-y-3 overflow-y-auto p-6"
            >
                <!-- Loading State -->
                <div
                    v-if="isLoading"
                    class="text-muted-foreground flex flex-col items-center justify-center gap-3 py-16"
                >
                    <Loader2 class="text-primary h-8 w-8 animate-spin" />
                    <p class="text-foreground text-sm font-medium">
                        {{
                            t(
                                'subtitles.aggregating_subtitles_from_free_high_speed',
                            )
                        }}
                    </p>
                    <p class="text-muted-foreground text-xs">
                        {{
                            t(
                                'subtitles.querying_subsense_yts_subs_opensubtitles_and',
                            )
                        }}
                    </p>
                </div>

                <!-- Empty State -->
                <div
                    v-else-if="filteredResults.length === 0 && hasSearched"
                    class="flex flex-col items-center justify-center px-4 py-16 text-center"
                >
                    <div
                        class="border-border/80 bg-muted/40 text-muted-foreground mb-3 flex h-12 w-12 items-center justify-center rounded-2xl border"
                    >
                        <AlertCircle class="h-6 w-6" />
                    </div>
                    <h3 class="text-foreground mb-1 text-sm font-semibold">
                        {{
                            targetLanguage === 'ar'
                                ? 'لا توجد ترجمة متوفرة لهذا الاسم'
                                : 'No Subtitles Found'
                        }}
                    </h3>
                    <p class="text-muted-foreground mb-4 max-w-sm text-xs">
                        {{
                            targetLanguage === 'ar'
                                ? 'حاول اختصار اسم البحث أعلاه (مثلاً كتابة الكلمة الأولى فقط أو اسم السلسلة) ثم النقر على Search مجدداً.'
                                : 'Try adjusting or shortening your search query keywords above, or switch language.'
                        }}
                    </p>
                    <button
                        type="button"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 cursor-pointer rounded-xl border px-4 py-2 text-xs font-bold transition"
                        @click="fetchSubtitles"
                    >
                        {{ t('subtitles.retry_search') }}
                    </button>

                    <!-- Instant Arabic Translation Fallback Box -->
                    <div
                        v-if="targetLanguage === 'ar'"
                        class="border-primary/35 bg-primary/10 mx-auto mt-6 flex max-w-md flex-col items-center gap-2 rounded-2xl border p-4"
                    >
                        <div
                            class="text-primary flex items-center gap-2 text-xs font-bold"
                        >
                            <Sparkles class="h-4 w-4 animate-pulse" />
                            <span>{{
                                t('subtitles.instant_translation_title')
                            }}</span>
                        </div>
                        <p
                            class="text-muted-foreground text-center text-[11px]"
                        >
                            {{ t('subtitles.instant_translation_desc') }}
                        </p>
                        <button
                            type="button"
                            :disabled="isTranslating"
                            @click="handleGenerateArabicFromEnglish"
                            class="bg-primary text-primary-foreground shadow-primary/25 mt-1 flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition-all hover:brightness-105 active:scale-95 disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isTranslating"
                                class="h-4 w-4 animate-spin"
                            />
                            <Sparkles v-else class="h-4 w-4" />
                            <span>{{
                                isTranslating
                                    ? t('subtitles.translating_action')
                                    : t('subtitles.generate_ar_from_en_now')
                            }}</span>
                        </button>
                    </div>
                </div>

                <!-- Result Cards List -->
                <div
                    v-for="sub in filteredResults"
                    :key="sub.subtitle_id"
                    class="cf-glass group border-border/80 hover:border-primary/45 flex flex-col justify-between gap-4 rounded-2xl border p-4 transition-all sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Provider Badge -->
                            <span
                                class="rounded-md border px-2 py-0.5 text-[10px] font-bold tracking-wide uppercase"
                                :class="{
                                    'border-primary/30 bg-primary/10 text-primary':
                                        sub.provider.includes('SubSense') ||
                                        sub.provider.includes('OpenSubtitles'),
                                    'border-emerald-500/30 bg-emerald-500/10 text-emerald-400':
                                        sub.provider.includes('YTS'),
                                    'border-indigo-500/30 bg-indigo-500/10 text-indigo-400':
                                        sub.provider.includes('SubDL'),
                                    'border-border bg-muted text-muted-foreground':
                                        !sub.provider.includes('SubSense') &&
                                        !sub.provider.includes('YTS') &&
                                        !sub.provider.includes('SubDL'),
                                }"
                            >
                                {{ sub.provider }}
                            </span>

                            <!-- Format Badge -->
                            <span
                                class="border-border/80 bg-muted/60 text-foreground rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold uppercase"
                            >
                                {{ sub.format || 'SRT' }}
                            </span>

                            <!-- Language Badge -->
                            <span
                                class="bg-muted/40 text-muted-foreground rounded-md px-2 py-0.5 text-[10px] font-semibold"
                            >
                                {{
                                    sub.language === 'ar' ||
                                    sub.language === 'ara'
                                        ? 'العربية (Arabic)'
                                        : 'English'
                                }}
                            </span>

                            <!-- Rating/Downloads if available -->
                            <span
                                v-if="sub.rating && sub.rating > 0"
                                class="flex items-center gap-1 text-[10px] font-bold text-amber-400 tabular-nums"
                            >
                                <Star
                                    class="h-3 w-3 fill-amber-400 text-amber-400"
                                />
                                <span>{{ sub.rating.toFixed(1) }}</span>
                            </span>
                            <span
                                v-if="sub.downloads && sub.downloads > 0"
                                class="text-muted-foreground text-[10px] tabular-nums"
                            >
                                · {{ sub.downloads.toLocaleString() }}
                                {{ t('subtitles.downloads') }}
                            </span>
                        </div>

                        <!-- Subtitle Release File Name -->
                        <p
                            class="text-foreground group-hover:text-primary line-clamp-2 font-mono text-xs font-medium break-all transition"
                        >
                            {{ sub.release || sub.file_name }}
                        </p>
                    </div>

                    <!-- Action Button: Download & Apply -->
                    <div class="flex shrink-0 items-center">
                        <button
                            type="button"
                            :disabled="isDownloadingId !== null"
                            class="flex min-h-9 w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition-all sm:w-auto"
                            :class="
                                isDownloadingId === sub.subtitle_id
                                    ? 'bg-primary/80 text-primary-foreground cursor-wait'
                                    : 'bg-primary text-primary-foreground shadow-primary/25 hover:brightness-105 active:scale-95'
                            "
                            @click="handleDownload(sub)"
                        >
                            <Loader2
                                v-if="isDownloadingId === sub.subtitle_id"
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Download v-else class="h-3.5 w-3.5" />
                            <span>{{
                                isDownloadingId === sub.subtitle_id
                                    ? t('subtitles.downloading')
                                    : t('subtitles.download_and_apply')
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div
                class="border-border/70 bg-background/40 text-muted-foreground flex items-center justify-between border-t px-6 py-4 text-xs"
            >
                <div class="flex items-center gap-2">
                    <span
                        class="inline-block h-2 w-2 rounded-full bg-emerald-400"
                    ></span>
                    <span>{{
                        t(
                            'subtitles.free_high_speed_aggregator_online_subtitles',
                        )
                    }}</span>
                </div>

                <button
                    type="button"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 cursor-pointer rounded-xl border px-4 py-1.5 font-bold transition"
                    @click="emit('close')"
                >
                    {{ t('common.close') }}
                </button>
            </div>
        </div>
    </div>
</template>
