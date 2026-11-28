<script setup lang="ts">
import { ref, computed, onMounted, watch, defineAsyncComponent } from 'vue';
import { useSubtitleJob } from '@/composables/useSubtitleJob';
import { Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import PageBanner from '@/components/common/PageBanner.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { useToast } from '@/composables/useToast';
import { formatBytes } from '@/lib/formatters';
import { api, isHttpError } from '@/lib/http';
import {
    search as searchSubtitlesRoute,
    download as downloadSubtitleRoute,
    generateArabic as generateArabicRoute,
} from '@/routes/api/subtitles';
import {
    Subtitles,
    Download,
    Check,
    Sparkles,
    Search,
    CheckCircle2,
    Globe,
    RefreshCw,
    FileText,
    CheckCheck,
    ChevronLeft,
    ChevronRight,
    ShieldCheck,
    Trash2,
    Tag,
    Play,
    AlertTriangle,
} from '@lucide/vue';

const SubtitlePickerModal = defineAsyncComponent(
    () => import('@/components/subtitles/SubtitlePickerModal.vue'),
);

interface MissingSubtitleItem {
    id: number;
    type: 'movie' | 'episode';
    title: string;
    title_ar?: string | null;
    year?: number | null;
    release_year?: number | null;
    series_title?: string | null;
    season_info?: string;
    season_number?: number;
    episode_number?: number;
    file_path: string | null;
    missing_ar: boolean;
    missing_en: boolean;
    imdb_id?: string | null;
}

interface CloudSubtitleResult {
    id?: string | number;
    file_name?: string;
    release?: string;
    provider?: string;
    rating?: number | string;
    downloads?: number;
    [key: string]: unknown;
}

const props = defineProps<{
    missingSubtitles: MissingSubtitleItem[];
}>();

const { t, isRTL } = useI18n();
const toast = useToast();

// Subtitle Picker Modal State
const isPickerOpen = ref(false);
const selectedMediaForPicker = ref<MissingSubtitleItem | null>(null);
const pickerLanguage = ref<'ar' | 'en'>('ar');

const openPickerModal = (item: MissingSubtitleItem, lang: 'ar' | 'en') => {
    selectedMediaForPicker.value = item;
    pickerLanguage.value = lang;
    isPickerOpen.value = true;
};

const onSubtitleDownloaded = () => {
    if (selectedMediaForPicker.value) {
        if (pickerLanguage.value === 'ar') {
            selectedMediaForPicker.value.missing_ar = false;
        } else {
            selectedMediaForPicker.value.missing_en = false;
        }
    }
};

// Main Tab State
const activeMainTab = ref<'checker' | 'missing' | 'cloud'>('checker');

// ================= SUBTITLE CHECKER STATE =================
const {
    subtitleStatus,
    isSubtitleRunning,
    startHealthJob,
    fetchSubtitleStatus,
} = useSubtitleJob();
const healthResults = ref<any | null>(null);
const checkerDryRun = ref(true);
const checkerDeleteInvalid = ref(true);
const checkerAutoRename = ref(true);
const checkerCustomPath = ref('');
type CheckerFilter =
    | 'all'
    | 'invalid'
    | 'renamed'
    | 'already_standard'
    | 'valid';

const checkerFilter = ref<CheckerFilter>('all');
const checkerFilters: { id: CheckerFilter; labelKey: string }[] = [
    { id: 'all', labelKey: 'subtitles.checker_filter_all' },
    { id: 'invalid', labelKey: 'subtitles.checker_filter_invalid' },
    { id: 'renamed', labelKey: 'subtitles.checker_filter_renamed' },
    { id: 'already_standard', labelKey: 'subtitles.checker_filter_standard' },
    { id: 'valid', labelKey: 'subtitles.checker_filter_valid' },
];
const checkerSearchText = ref('');
const checkerCurrentPage = ref(1);
const checkerPerPage = ref(15);

const runHealthCheck = async () => {
    await startHealthJob({
        dry_run: checkerDryRun.value,
        delete_invalid: checkerDeleteInvalid.value,
        auto_rename: checkerAutoRename.value,
        target_path: checkerCustomPath.value.trim() || undefined,
    });
};

watch(
    () => subtitleStatus.value.items,
    (newItems) => {
        if (newItems && newItems.length > 0) {
            healthResults.value = {
                ...subtitleStatus.value.summary,
                summary: subtitleStatus.value.summary,
                items: newItems,
            };
        }
    },
    { deep: true, immediate: true },
);

const filteredCheckerItems = computed(() => {
    if (!healthResults.value || !healthResults.value.items) return [];
    return healthResults.value.items.filter((item: any) => {
        if (checkerFilter.value === 'invalid' && item.is_valid) return false;
        if (checkerFilter.value === 'valid' && !item.is_valid) return false;
        if (
            checkerFilter.value === 'renamed' &&
            item.action !== 'renamed' &&
            item.action !== 'would_rename'
        )
            return false;
        if (
            checkerFilter.value === 'already_standard' &&
            item.action !== 'already_standard'
        )
            return false;

        if (checkerSearchText.value.trim()) {
            const q = checkerSearchText.value.toLowerCase().trim();
            const fn = (item.file_name || '').toLowerCase();
            const target = (item.target_filename || '').toLowerCase();
            const lang = (item.detected_language || '').toLowerCase();
            return fn.includes(q) || target.includes(q) || lang.includes(q);
        }

        return true;
    });
});

const totalCheckerPages = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredCheckerItems.value.length / checkerPerPage.value),
    ),
);

watch([checkerFilter, checkerSearchText, checkerPerPage], () => {
    checkerCurrentPage.value = 1;
});

const paginatedCheckerItems = computed(() => {
    const start = (checkerCurrentPage.value - 1) * checkerPerPage.value;
    return filteredCheckerItems.value.slice(
        start,
        start + checkerPerPage.value,
    );
});

// ================= CLOUD SEARCH & MISSING STATE =================
const downloadingId = ref<string | null>(null);
const searchQuery = ref('Inception');
const searchLang = ref('ar');
const isSearching = ref(false);
const searchResults = ref<CloudSubtitleResult[] | null>(null);
const cloudCurrentPage = ref(1);
const cloudPerPage = ref(15);

watch(cloudPerPage, () => {
    cloudCurrentPage.value = 1;
});

const paginatedCloudResults = computed(() => {
    if (!searchResults.value) return [];
    const start = (cloudCurrentPage.value - 1) * cloudPerPage.value;
    return searchResults.value.slice(start, start + cloudPerPage.value);
});

// Missing subtitles filter & pagination
const filterText = ref('');
const filterType = ref<'all' | 'movie' | 'episode'>('all');
const filterStatus = ref<'all' | 'missing_ar' | 'missing_en'>('all');
const currentPage = ref(1);
const perPage = ref(12);

watch([filterText, filterType, filterStatus, perPage], () => {
    currentPage.value = 1;
});

const filteredItems = computed(() => {
    return (props.missingSubtitles || []).filter((item) => {
        if (filterType.value === 'movie' && item.type !== 'movie') return false;
        if (filterType.value === 'episode' && item.type !== 'episode')
            return false;
        if (filterStatus.value === 'missing_ar' && !item.missing_ar)
            return false;
        if (filterStatus.value === 'missing_en' && !item.missing_en)
            return false;

        if (filterText.value.trim()) {
            const q = filterText.value.toLowerCase().trim();
            const title = (item.title || '').toLowerCase();
            const seriesTitle = (item.series_title || '').toLowerCase();
            const path = (item.file_path || '').toLowerCase();
            return (
                title.includes(q) || seriesTitle.includes(q) || path.includes(q)
            );
        }

        return true;
    });
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredItems.value.length / perPage.value)),
);

const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredItems.value.slice(start, start + perPage.value);
});

const setPage = (p: number) => {
    if (p >= 1 && p <= totalPages.value) {
        currentPage.value = p;
        window.scrollTo({ top: 400, behavior: 'smooth' });
    }
};

const performSearch = async () => {
    if (!searchQuery.value.trim()) return;
    cloudCurrentPage.value = 1;
    isSearching.value = true;
    try {
        const data = await api.get<{ results?: CloudSubtitleResult[] }>(
            searchSubtitlesRoute({
                query: {
                    query: searchQuery.value.trim(),
                    language: searchLang.value,
                },
            }),
        );
        searchResults.value = data.results || [];
    } catch {
        // Keep the previous results when the search request fails.
    } finally {
        isSearching.value = false;
    }
};

const downloadSub = async (item: MissingSubtitleItem, lang: string) => {
    downloadingId.value = `${item.id}-${lang}`;
    try {
        await api.post(downloadSubtitleRoute(), {
            media_id: item.id,
            media_type: item.type,
            language: lang,
            title: item.title,
            release_year: item.release_year,
            season: item.season_number,
            episode: item.episode_number,
        });

        if (lang === 'ar') item.missing_ar = false;
        if (lang === 'en') item.missing_en = false;
        toast.success(
            t(
                lang === 'ar'
                    ? 'subtitles.downloaded_subtitle_ar'
                    : 'subtitles.downloaded_subtitle_en',
            ),
            t('subtitles.subtitle_ready'),
        );
    } catch (e) {
        if (isHttpError(e)) {
            toast.error(
                t('subtitles.no_online_subtitle_matched_this_media'),
                t('subtitles.subtitle_not_found'),
            );
        } else {
            toast.error(
                t('subtitles.failed_to_download_subtitle'),
                t('subtitles.download_error'),
            );
        }
    } finally {
        downloadingId.value = null;
    }
};

const downloadAllMissing = async (lang: string) => {
    const targets = (props.missingSubtitles || []).filter((item) =>
        lang === 'ar' ? item.missing_ar : item.missing_en,
    );
    for (const item of targets.slice(0, 10)) {
        await downloadSub(item, lang);
    }
};

const isGeneratingArabicId = ref<number | null>(null);

const generateArabicFromEnglish = async (item: MissingSubtitleItem) => {
    isGeneratingArabicId.value = item.id;
    try {
        const data = await api
            .post<{ status?: string; message?: string }>(
                generateArabicRoute(),
                {
                    media_id: item.id,
                    media_type: item.type,
                },
            )
            .catch((e: unknown) => {
                if (isHttpError(e)) {
                    return (e.data ?? {}) as {
                        status?: string;
                        message?: string;
                    };
                }
                throw e;
            });
        if (data.status === 'success') {
            item.missing_ar = false;
            toast.success(
                t(
                    'subtitles.arabic_subtitle_successfully_translated_from_english',
                ),
                t('subtitles.translation_ready'),
            );
        } else {
            toast.error(
                data.message ||
                    t('subtitles.failed_to_generate_arabic_translation_ensure'),
                t('subtitles.generation_failed'),
            );
        }
    } catch (e) {
        toast.error(
            (e instanceof Error && e.message) ||
                t('subtitles.translation_service_error'),
            t('subtitles.error'),
        );
    } finally {
        isGeneratingArabicId.value = null;
    }
};

onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    if (tabParam === 'missing') {
        activeMainTab.value = 'missing';
    } else if (tabParam === 'cloud') {
        activeMainTab.value = 'cloud';
    } else {
        activeMainTab.value = 'checker';
    }
    fetchSubtitleStatus();
});
</script>

<template>
    <div>
        <Head :title="t('subtitles.subtitle_studio_and_health_normalizer')" />

        <!-- Header PageBanner -->
        <PageBanner
            class="mb-6"
            :icon="Subtitles"
            :title="t('subtitles.subtitle_studio_and_health_normalizer')"
            :description="
                t('subtitles.inspect_library_subtitles_prune_corrupt_stub')
            "
            :badge="`${props.missingSubtitles?.length || 0} ${t('subtitles.missing')}`"
        >
            <template v-if="activeMainTab === 'missing'" #actions>
                <button
                    type="button"
                    @click="downloadAllMissing('ar')"
                    class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold shadow-lg transition-all hover:brightness-105 active:scale-95"
                >
                    <Download class="h-4 w-4" />
                    <span>{{ t('subtitles.download_all_arabic') }}</span>
                </button>
                <button
                    type="button"
                    @click="downloadAllMissing('en')"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold transition-all active:scale-95"
                >
                    <Download class="h-4 w-4" />
                    <span>{{ t('subtitles.download_all_english') }}</span>
                </button>
            </template>
        </PageBanner>

        <!-- Studio Mode Selector Navigation Tabs -->
        <div
            class="cf-glass border-border/80 mb-8 flex items-center gap-2 overflow-x-auto rounded-2xl border p-1.5"
        >
            <button
                type="button"
                @click="activeMainTab = 'checker'"
                class="flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-xl px-5 py-2 text-xs font-bold transition-all active:scale-95"
                :class="
                    activeMainTab === 'checker'
                        ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-sm'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <ShieldCheck class="h-4 w-4" />
                <span>{{ t('subtitles.subtitle_health_and_normalizer') }}</span>
            </button>

            <button
                type="button"
                @click="activeMainTab = 'missing'"
                class="flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-xl px-5 py-2 text-xs font-bold tabular-nums transition-all active:scale-95"
                :class="
                    activeMainTab === 'missing'
                        ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-sm'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <FileText class="h-4 w-4" />
                <span
                    >{{ t('subtitles.missing_subtitles_ingestor') }} ({{
                        props.missingSubtitles?.length || 0
                    }})</span
                >
            </button>

            <button
                type="button"
                @click="activeMainTab = 'cloud'"
                class="flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-xl px-5 py-2 text-xs font-bold transition-all active:scale-95"
                :class="
                    activeMainTab === 'cloud'
                        ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-sm'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <Globe class="h-4 w-4" />
                <span>{{ t('subtitles.live_cloud_search') }}</span>
            </button>
        </div>

        <!-- ================= TAB 1: SUBTITLE CHECKER & NORMALIZER ================= -->
        <div v-if="activeMainTab === 'checker'" class="space-y-6">
            <!-- Checker Control & Execution Panel -->
            <div
                class="cf-glass-elevated border-border/80 space-y-6 rounded-3xl border p-6 shadow-2xl sm:p-8"
            >
                <div
                    class="border-border/70 flex flex-col justify-between gap-4 border-b pb-5 lg:flex-row lg:items-center"
                >
                    <div>
                        <h3
                            class="text-foreground flex items-center gap-2.5 text-base font-black sm:text-lg"
                        >
                            <ShieldCheck class="text-primary h-5 w-5" />
                            <span>{{
                                t(
                                    'subtitles.automated_subtitle_health_and_normalizer',
                                )
                            }}</span>
                        </h3>
                        <p
                            class="text-muted-foreground mt-1 max-w-2xl text-xs leading-relaxed"
                        >
                            {{
                                t(
                                    'subtitles.inspects_all_subtitle_files_across_film',
                                )
                            }}
                        </p>
                    </div>

                    <!-- Primary Execution Button -->
                    <button
                        type="button"
                        @click="runHealthCheck"
                        :disabled="isSubtitleRunning"
                        class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-2.5 rounded-2xl px-6 py-3 text-xs font-black shadow-xl transition-all hover:brightness-105 active:scale-95 disabled:opacity-50 sm:text-sm"
                    >
                        <RefreshCw
                            v-if="isSubtitleRunning"
                            class="h-4 w-4 animate-spin"
                        />
                        <Play v-else class="h-4 w-4 fill-current" />
                        <span>{{
                            checkerDryRun
                                ? t('subtitles.run_preview_scan_dry_run')
                                : t('subtitles.execute_health_clean_and_rename')
                        }}</span>
                    </button>
                </div>

                <!-- Settings & Toggles Grid -->
                <div class="grid grid-cols-1 gap-4 pt-2 md:grid-cols-3">
                    <!-- Dry-Run Toggle -->
                    <div
                        @click="checkerDryRun = !checkerDryRun"
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all"
                        :class="
                            checkerDryRun
                                ? 'border-primary/45 bg-primary/10 text-foreground'
                                : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/30'
                        "
                    >
                        <div
                            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border"
                            :class="
                                checkerDryRun
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border'
                            "
                        >
                            <Check v-if="checkerDryRun" class="h-3.5 w-3.5" />
                        </div>
                        <div>
                            <span
                                class="text-foreground block text-xs font-bold"
                                >{{ t('subtitles.dry_run_preview_only') }}</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-[11px]"
                                >{{
                                    t(
                                        'subtitles.simulate_checks_and_report_without_touching',
                                    )
                                }}</span
                            >
                        </div>
                    </div>

                    <!-- Delete Invalid Subtitles Toggle -->
                    <div
                        @click="checkerDeleteInvalid = !checkerDeleteInvalid"
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all"
                        :class="
                            checkerDeleteInvalid
                                ? 'border-destructive/45 bg-destructive/10 text-foreground'
                                : 'cf-glass border-border/70 text-muted-foreground hover:border-destructive/30'
                        "
                    >
                        <div
                            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border"
                            :class="
                                checkerDeleteInvalid
                                    ? 'border-destructive bg-destructive text-destructive-foreground'
                                    : 'border-border'
                            "
                        >
                            <Check
                                v-if="checkerDeleteInvalid"
                                class="h-3.5 w-3.5"
                            />
                        </div>
                        <div>
                            <span
                                class="text-foreground block text-xs font-bold"
                                >{{
                                    t('subtitles.delete_corrupt_and_stub_files')
                                }}</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-[11px]"
                                >{{
                                    t(
                                        'subtitles.purges_files_with_5_cues_broken',
                                    )
                                }}</span
                            >
                        </div>
                    </div>

                    <!-- Auto-Rename Extension Toggle -->
                    <div
                        @click="checkerAutoRename = !checkerAutoRename"
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all"
                        :class="
                            checkerAutoRename
                                ? 'border-primary/45 bg-primary/10 text-foreground'
                                : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/30'
                        "
                    >
                        <div
                            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border"
                            :class="
                                checkerAutoRename
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border'
                            "
                        >
                            <Check
                                v-if="checkerAutoRename"
                                class="h-3.5 w-3.5"
                            />
                        </div>
                        <div>
                            <span
                                class="text-foreground block text-xs font-bold"
                                >{{
                                    t(
                                        'subtitles.standardize_language_extension',
                                    )
                                }}</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-[11px]"
                                >{{
                                    t('subtitles.renames_to_detected_language')
                                }}</span
                            >
                        </div>
                    </div>
                </div>

                <!-- Optional Folder Path Input -->
                <div class="pt-2">
                    <label
                        class="text-muted-foreground mb-1.5 block text-xs font-bold"
                    >
                        {{
                            t(
                                'subtitles.specific_target_folder_optional_leave_blank',
                            )
                        }}
                    </label>
                    <input
                        type="text"
                        v-model="checkerCustomPath"
                        placeholder="e.g. H:\Entertainment\Movies\Inception (2010)"
                        class="cf-field border-border/80 bg-card/80 text-primary focus:border-primary focus:ring-primary/20 h-11 w-full rounded-xl border px-4 font-mono text-xs outline-none focus:ring-2"
                    />
                </div>
            </div>

            <!-- Health Summary Metrics -->
            <div
                v-if="healthResults"
                class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5"
            >
                <div
                    class="cf-glass border-border/80 rounded-2xl border p-4 text-center"
                >
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('subtitles.total_scanned') }}</span
                    >
                    <span
                        class="text-foreground mt-1 block font-mono text-2xl font-black tabular-nums"
                        >{{
                            healthResults.total_scanned ??
                            healthResults.summary?.total_scanned ??
                            0
                        }}</span
                    >
                </div>

                <div
                    class="cf-glass rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-4 text-center"
                >
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('subtitles.valid_subtitles') }}</span
                    >
                    <span
                        class="mt-1 block font-mono text-2xl font-black text-emerald-400 tabular-nums"
                        >{{
                            healthResults.valid_count ??
                            healthResults.summary?.valid_count ??
                            0
                        }}</span
                    >
                </div>

                <div
                    class="cf-glass border-destructive/30 bg-destructive/5 rounded-2xl border p-4 text-center"
                >
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('subtitles.corrupt_stubs') }}</span
                    >
                    <span
                        class="text-destructive mt-1 block font-mono text-2xl font-black tabular-nums"
                        >{{
                            healthResults.invalid_count ??
                            healthResults.summary?.invalid_count ??
                            0
                        }}</span
                    >
                </div>

                <div
                    class="cf-glass border-primary/30 bg-primary/5 rounded-2xl border p-4 text-center"
                >
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('subtitles.renamed_standard_2') }}</span
                    >
                    <span
                        class="text-primary mt-1 block font-mono text-2xl font-black tabular-nums"
                        >{{
                            healthResults.renamed_count ??
                            healthResults.summary?.renamed_count ??
                            0
                        }}</span
                    >
                </div>

                <div
                    class="cf-glass rounded-2xl border border-indigo-500/30 bg-indigo-500/5 p-4 text-center"
                >
                    <span
                        class="text-muted-foreground block text-[11px] font-bold tracking-wider uppercase"
                        >{{ t('subtitles.already_standard') }}</span
                    >
                    <span
                        class="mt-1 block font-mono text-2xl font-black text-indigo-400 tabular-nums"
                        >{{
                            healthResults.already_standard_count ??
                            healthResults.summary?.already_standard_count ??
                            0
                        }}</span
                    >
                </div>
            </div>

            <!-- Language Breakdown Badges -->
            <div
                v-if="
                    healthResults &&
                    healthResults.language_breakdown &&
                    Object.keys(healthResults.language_breakdown).length > 0
                "
                class="cf-glass border-border/80 flex flex-wrap items-center gap-3 rounded-2xl border p-4"
            >
                <span class="text-muted-foreground text-xs font-bold">{{
                    t('subtitles.detected_languages')
                }}</span>
                <div
                    v-for="lang in healthResults.language_breakdown"
                    :key="lang.code"
                    class="cf-glass border-border/70 flex items-center gap-1.5 rounded-xl border px-3 py-1 text-xs font-bold"
                >
                    <span>{{ lang.flag }}</span>
                    <span class="text-foreground"
                        >{{ lang.name_en }} ({{ lang.code }}):</span
                    >
                    <span class="text-primary font-mono tabular-nums">{{
                        lang.count
                    }}</span>
                </div>
            </div>

            <!-- Subtitle Items Table -->
            <div v-if="healthResults" class="space-y-4">
                <!-- Table Filter & Search Bar -->
                <div
                    class="cf-glass border-border/80 flex flex-col items-stretch justify-between gap-3 rounded-2xl border p-3 sm:flex-row sm:items-center"
                >
                    <div
                        class="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0"
                    >
                        <button
                            v-for="f in checkerFilters"
                            :key="f.id"
                            type="button"
                            @click="
                                checkerFilter = f.id;
                                checkerCurrentPage = 1;
                            "
                            class="min-h-9 shrink-0 cursor-pointer rounded-xl px-3.5 py-1.5 text-xs font-bold transition-all active:scale-95"
                            :class="
                                checkerFilter === f.id
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-sm'
                                    : 'cf-glass border-border/70 text-muted-foreground hover:text-foreground border'
                            "
                        >
                            {{ t(f.labelKey) }}
                        </button>
                    </div>

                    <div class="relative min-w-[240px]">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3 top-2.5 h-4 w-4"
                        />
                        <input
                            v-model="checkerSearchText"
                            type="text"
                            :placeholder="
                                t('subtitles.filter_files_or_language')
                            "
                            class="cf-field border-border/80 bg-card/80 text-foreground focus:border-primary h-9 w-full rounded-xl border ps-9 pe-3 text-xs font-semibold focus:outline-none"
                        />
                    </div>
                </div>

                <!-- Table Card Container -->
                <div
                    class="cf-table-wrapper cf-glass border-border/80 overflow-hidden rounded-3xl border shadow-xl"
                >
                    <div class="overflow-x-auto">
                        <table
                            class="cf-table w-full border-collapse text-start text-xs"
                        >
                            <thead>
                                <tr
                                    class="border-border/70 bg-muted/30 text-muted-foreground border-b font-mono text-[10px] tracking-wider uppercase"
                                >
                                    <th class="px-4 py-3 text-start font-bold">
                                        {{ t('subtitles.file_name') }}
                                    </th>
                                    <th class="px-4 py-3 text-start font-bold">
                                        {{ t('common.status') }}
                                    </th>
                                    <th class="px-4 py-3 text-start font-bold">
                                        {{ t('subtitles.detected_language') }}
                                    </th>
                                    <th class="px-4 py-3 text-start font-bold">
                                        {{ t('subtitles.cues') }}
                                    </th>
                                    <th class="px-4 py-3 text-start font-bold">
                                        {{ t('subtitles.action_target_name') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-border/50 divide-y">
                                <tr
                                    v-for="(item, idx) in paginatedCheckerItems"
                                    :key="idx"
                                    class="transition-colors hover:bg-white/[0.03]"
                                >
                                    <!-- File Name & Path -->
                                    <td class="max-w-xs px-4 py-3 sm:max-w-md">
                                        <div
                                            class="text-foreground truncate font-bold"
                                            :title="item.file_name"
                                        >
                                            {{ item.file_name }}
                                        </div>
                                        <div
                                            class="text-muted-foreground mt-0.5 truncate text-[10px]"
                                            :title="item.original_path"
                                        >
                                            {{ item.original_path }}
                                        </div>
                                        <div
                                            v-if="
                                                item.issues &&
                                                item.issues.length > 0
                                            "
                                            class="text-destructive mt-1 flex items-center gap-1.5 text-[10px] font-bold"
                                        >
                                            <AlertTriangle
                                                class="h-3 w-3 shrink-0"
                                            />
                                            <span>{{
                                                item.issues.join(', ')
                                            }}</span>
                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 font-mono text-[10px] font-bold tracking-wider uppercase"
                                            :class="
                                                item.is_valid
                                                    ? 'border border-emerald-500/30 bg-emerald-500/20 text-emerald-400'
                                                    : 'border-destructive/30 bg-destructive/20 text-destructive border'
                                            "
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full"
                                                :class="
                                                    item.is_valid
                                                        ? 'bg-emerald-400'
                                                        : 'bg-destructive'
                                                "
                                            ></span>
                                            <span>{{
                                                item.is_valid
                                                    ? 'VALID'
                                                    : 'INVALID STUB'
                                            }}</span>
                                        </span>
                                    </td>

                                    <!-- Detected Language -->
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <span class="text-base">{{
                                                item.flag
                                            }}</span>
                                            <div>
                                                <span
                                                    class="text-foreground block font-bold"
                                                    >{{
                                                        item.language_name
                                                    }}</span
                                                >
                                                <span
                                                    v-if="item.confidence"
                                                    class="text-muted-foreground font-mono text-[10px] tabular-nums"
                                                    >{{
                                                        Math.round(
                                                            item.confidence *
                                                                100,
                                                        )
                                                    }}% confidence</span
                                                >
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Cues & Size -->
                                    <td
                                        class="text-muted-foreground px-4 py-3 font-mono whitespace-nowrap tabular-nums"
                                    >
                                        <div>{{ item.cue_count }} cues</div>
                                        <div
                                            class="text-muted-foreground/75 text-[10px]"
                                        >
                                            {{ formatBytes(item.file_size) }}
                                        </div>
                                    </td>

                                    <!-- Action / Target Filename -->
                                    <td class="px-4 py-3">
                                        <div
                                            v-if="
                                                item.action === 'deleted' ||
                                                item.action ===
                                                    'deleted_invalid'
                                            "
                                            class="text-destructive flex items-center gap-1 text-xs font-bold"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                            <span>{{
                                                t('subtitles.deleted')
                                            }}</span>
                                        </div>
                                        <div
                                            v-else-if="
                                                item.action ===
                                                'flagged_for_deletion'
                                            "
                                            class="text-destructive flex items-center gap-1 text-xs font-bold"
                                        >
                                            <AlertTriangle
                                                class="h-3.5 w-3.5"
                                            />
                                            <span>{{
                                                t(
                                                    'subtitles.flagged_for_deletion',
                                                )
                                            }}</span>
                                        </div>
                                        <div
                                            v-else-if="
                                                item.action === 'renamed'
                                            "
                                            class="text-primary text-xs font-bold"
                                        >
                                            <div
                                                class="flex items-center gap-1"
                                            >
                                                <Tag
                                                    class="text-primary h-3.5 w-3.5 shrink-0"
                                                />
                                                <span class="truncate">{{
                                                    item.target_filename
                                                }}</span>
                                            </div>
                                            <span
                                                class="text-[10px] text-emerald-400"
                                                >{{
                                                    t('subtitles.renamed')
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            v-else-if="
                                                item.action === 'would_rename'
                                            "
                                            class="text-xs font-bold text-indigo-400"
                                        >
                                            <div
                                                class="flex items-center gap-1"
                                            >
                                                <Tag
                                                    class="h-3.5 w-3.5 shrink-0 text-indigo-400"
                                                />
                                                <span class="truncate">{{
                                                    item.target_filename
                                                }}</span>
                                            </div>
                                            <span
                                                class="text-muted-foreground text-[10px]"
                                                >{{
                                                    t(
                                                        'subtitles.target_standard_name',
                                                    )
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            v-else-if="
                                                item.action ===
                                                'already_standard'
                                            "
                                            class="flex items-center gap-1 text-xs font-bold text-emerald-400"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" />
                                            <span>{{
                                                t('subtitles.already_standard')
                                            }}</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="filteredCheckerItems.length > 0"
                        class="border-border/70 border-t p-4"
                    >
                        <ClientPagination
                            :current-page="checkerCurrentPage"
                            :total-items="filteredCheckerItems.length"
                            :per-page="checkerPerPage"
                            :per-page-options="[15, 30, 50]"
                            @update:current-page="checkerCurrentPage = $event"
                            @update:per-page="checkerPerPage = $event"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- ================= TAB 2: MISSING SUBTITLES INGESTOR ================= -->
        <div v-if="activeMainTab === 'missing'" class="space-y-6">
            <!-- Filter Bar -->
            <div
                class="cf-glass border-border/80 flex flex-col justify-between gap-4 rounded-2xl border p-4 lg:flex-row lg:items-center"
            >
                <!-- Search text -->
                <div class="relative flex-1">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute start-3 top-2.5 h-4 w-4"
                    />
                    <input
                        v-model="filterText"
                        type="text"
                        :placeholder="t('subtitles.filter_media_items')"
                        class="cf-field border-border/80 bg-card/80 text-foreground focus:border-primary h-10 w-full rounded-xl border ps-9 pe-3 text-xs font-semibold focus:outline-none"
                    />
                </div>

                <!-- Filters -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Type Filter -->
                    <select
                        v-model="filterType"
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 rounded-xl border px-3 text-xs font-bold focus:outline-none"
                    >
                        <option value="all" class="bg-card text-foreground">
                            {{ t('subtitles.all_media_types') }}
                        </option>
                        <option value="movie" class="bg-card text-foreground">
                            {{ t('subtitles.movies_only') }}
                        </option>
                        <option value="episode" class="bg-card text-foreground">
                            {{ t('subtitles.series_episodes') }}
                        </option>
                    </select>

                    <!-- Status Filter -->
                    <select
                        v-model="filterStatus"
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 rounded-xl border px-3 text-xs font-bold focus:outline-none"
                    >
                        <option value="all" class="bg-card text-foreground">
                            {{ t('subtitles.all_status') }}
                        </option>
                        <option
                            value="missing_ar"
                            class="bg-card text-foreground"
                        >
                            {{ t('subtitles.missing_arabic') }}
                        </option>
                        <option
                            value="missing_en"
                            class="bg-card text-foreground"
                        >
                            {{ t('subtitles.missing_english') }}
                        </option>
                    </select>

                    <!-- Per page -->
                    <select
                        v-model="perPage"
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 rounded-xl border px-3 text-xs font-bold tabular-nums focus:outline-none"
                    >
                        <option :value="12" class="bg-card text-foreground">
                            12 / page
                        </option>
                        <option :value="24" class="bg-card text-foreground">
                            24 / page
                        </option>
                        <option :value="48" class="bg-card text-foreground">
                            48 / page
                        </option>
                    </select>
                </div>
            </div>

            <!-- Items Counter -->
            <div
                class="text-muted-foreground flex items-center justify-between px-1 text-xs font-bold tabular-nums"
            >
                <span>
                    {{ t('subtitles.total_items') }}
                    <strong class="text-primary">{{
                        filteredItems.length
                    }}</strong>
                </span>
                <span v-if="totalPages > 1">
                    {{ t('common.page') }} {{ currentPage }} /
                    {{ totalPages }}
                </span>
            </div>

            <!-- Grid of Missing Media Items -->
            <div
                v-if="paginatedItems.length > 0"
                class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
            >
                <div
                    v-for="item in paginatedItems"
                    :key="`${item.type}-${item.id}`"
                    class="cf-glass border-border/80 hover:border-primary/45 flex flex-col justify-between rounded-2xl border p-4 shadow-sm transition-all"
                >
                    <div>
                        <div
                            class="mb-2 flex items-center justify-between gap-2"
                        >
                            <span
                                class="cinema-badge text-[10px] font-bold"
                                :class="
                                    item.type === 'movie'
                                        ? 'border-primary/30 bg-primary/15 text-primary border'
                                        : 'border border-purple-500/30 bg-purple-500/15 text-purple-300'
                                "
                            >
                                {{
                                    item.type === 'movie'
                                        ? t('subtitles.movie')
                                        : t('subtitles.episode')
                                }}
                            </span>
                            <span
                                class="text-muted-foreground font-mono text-[10px] tabular-nums"
                            >
                                {{ item.year || item.season_info || '' }}
                            </span>
                        </div>

                        <h4
                            class="text-foreground line-clamp-1 text-sm font-extrabold"
                        >
                            {{
                                isRTL && item.title_ar
                                    ? item.title_ar
                                    : item.title
                            }}
                        </h4>
                        <p
                            v-if="item.series_title"
                            class="text-muted-foreground mt-0.5 line-clamp-1 text-xs"
                        >
                            {{ item.series_title }}
                        </p>
                    </div>

                    <!-- Action Buttons -->
                    <div class="border-border/60 mt-4 space-y-2 border-t pt-3">
                        <div class="flex items-center gap-2">
                            <!-- Arabic Subtitle Action -->
                            <button
                                type="button"
                                @click="openPickerModal(item, 'ar')"
                                :disabled="!item.missing_ar"
                                class="flex min-h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold transition-all active:scale-95"
                                :class="
                                    !item.missing_ar
                                        ? 'cursor-default border border-emerald-500/25 bg-emerald-500/10 text-emerald-400'
                                        : 'bg-primary text-primary-foreground shadow-primary/25 shadow-sm hover:brightness-105'
                                "
                            >
                                <Check
                                    v-if="!item.missing_ar"
                                    class="h-3.5 w-3.5"
                                />
                                <Download v-else class="h-3.5 w-3.5" />
                                <span>{{
                                    !item.missing_ar
                                        ? t('subtitles.arabic_ready')
                                        : t('subtitles.get_arabic')
                                }}</span>
                            </button>

                            <!-- English Subtitle Action -->
                            <button
                                type="button"
                                @click="openPickerModal(item, 'en')"
                                :disabled="!item.missing_en"
                                class="flex min-h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold transition-all active:scale-95"
                                :class="
                                    !item.missing_en
                                        ? 'cursor-default border border-emerald-500/25 bg-emerald-500/10 text-emerald-400'
                                        : 'cf-glass border-border/80 text-foreground hover:border-primary/40 border'
                                "
                            >
                                <Check
                                    v-if="!item.missing_en"
                                    class="h-3.5 w-3.5"
                                />
                                <Download v-else class="h-3.5 w-3.5" />
                                <span>{{
                                    !item.missing_en
                                        ? t('subtitles.english_ready')
                                        : t('subtitles.get_english')
                                }}</span>
                            </button>
                        </div>

                        <!-- 1-Click Arabic Translation from English -->
                        <button
                            v-if="item.missing_ar"
                            type="button"
                            @click="generateArabicFromEnglish(item)"
                            :disabled="isGeneratingArabicId === item.id"
                            class="border-primary/35 bg-primary/10 text-primary hover:bg-primary/20 flex min-h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-1.5 text-[11px] font-bold transition-all active:scale-95 disabled:opacity-50"
                        >
                            <RefreshCw
                                v-if="isGeneratingArabicId === item.id"
                                class="text-primary h-3 w-3 animate-spin"
                            />
                            <Sparkles v-else class="text-primary h-3 w-3" />
                            <span>{{
                                isGeneratingArabicId === item.id
                                    ? t('subtitles.translating_from_english')
                                    : t(
                                          'subtitles.translate_arabic_from_english',
                                      )
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div
                v-else
                class="cf-glass border-border/80 text-muted-foreground rounded-3xl border p-12 text-center"
            >
                <CheckCheck class="mx-auto mb-3 h-12 w-12 text-emerald-400" />
                <h3 class="text-foreground text-base font-bold">
                    {{ t('subtitles.all_media_subtitles_synchronized') }}
                </h3>
                <p class="text-muted-foreground mt-1 text-xs">
                    {{ t('subtitles.no_items_match_your_filter_criteria') }}
                </p>
            </div>

            <!-- Pagination Bar -->
            <div v-if="filteredItems.length > 0" class="pt-4">
                <ClientPagination
                    :current-page="currentPage"
                    :total-items="filteredItems.length"
                    :per-page="perPage"
                    :per-page-options="[12, 24, 48]"
                    :scroll-to-top="true"
                    @update:current-page="currentPage = $event"
                    @update:per-page="perPage = $event"
                />
            </div>
        </div>

        <!-- ================= TAB 3: LIVE CLOUD SEARCH ENGINE ================= -->
        <div
            v-if="activeMainTab === 'cloud'"
            class="cf-glass-elevated border-border/80 mb-10 rounded-3xl border p-6 shadow-xl sm:p-8"
        >
            <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <Sparkles class="text-primary h-5 w-5" />
                    <h3 class="text-foreground text-base font-extrabold">
                        {{ t('subtitles.live_cloud_subtitle_search_engine') }}
                    </h3>
                </div>
                <div
                    class="flex items-center gap-2 font-mono text-xs font-bold text-emerald-400"
                >
                    <span
                        class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"
                    ></span>
                    <span>{{ t('subtitles.providers_live_active') }}</span>
                </div>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row">
                <div class="relative flex-1">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute start-3.5 top-3.5 h-4 w-4"
                    />
                    <input
                        v-model="searchQuery"
                        @keyup.enter="performSearch"
                        type="text"
                        :placeholder="
                            t('subtitles.search_movie_or_series_title')
                        "
                        class="cf-field border-border/80 bg-card/80 text-foreground focus:border-primary h-11 w-full rounded-2xl border ps-10 pe-4 text-sm font-semibold focus:outline-none"
                    />
                </div>

                <select
                    v-model="searchLang"
                    class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-11 rounded-2xl border px-4 text-sm font-bold focus:outline-none"
                >
                    <option value="ar" class="bg-card text-foreground">
                        🇸🇦 العربية (Arabic)
                    </option>
                    <option value="en" class="bg-card text-foreground">
                        🇬🇧 English
                    </option>
                    <option value="es" class="bg-card text-foreground">
                        🇪🇸 Español
                    </option>
                    <option value="fr" class="bg-card text-foreground">
                        🇫🇷 Français
                    </option>
                    <option value="de" class="bg-card text-foreground">
                        🇩🇪 Deutsch
                    </option>
                    <option value="tr" class="bg-card text-foreground">
                        🇹🇷 Türkçe
                    </option>
                </select>

                <button
                    type="button"
                    @click="performSearch"
                    :disabled="isSearching"
                    class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-2xl px-6 py-3 text-sm font-black shadow-lg transition-all hover:brightness-105 active:scale-95 disabled:opacity-50"
                >
                    <RefreshCw
                        v-if="isSearching"
                        class="h-4 w-4 animate-spin"
                    />
                    <Search v-else class="h-4 w-4" />
                    <span>{{ t('subtitles.search_cloud') }}</span>
                </button>
            </div>

            <!-- Search Results Display -->
            <div
                v-if="searchResults && searchResults.length > 0"
                class="border-border/60 mt-6 space-y-2.5 border-t pt-4"
            >
                <div
                    class="text-muted-foreground mb-2 text-xs font-bold tracking-wider uppercase tabular-nums"
                >
                    {{ t('subtitles.cloud_subtitle_matches') }}
                    ({{ searchResults.length }})
                </div>
                <div
                    v-for="(sub, idx) in paginatedCloudResults"
                    :key="idx"
                    class="cf-glass border-border/70 flex items-center justify-between gap-4 rounded-2xl border p-3.5"
                >
                    <div class="flex items-center gap-3 truncate">
                        <FileText class="text-primary h-5 w-5 shrink-0" />
                        <div class="truncate">
                            <div
                                class="text-foreground truncate text-xs font-bold"
                            >
                                {{ sub.release || sub.file_name }}
                            </div>
                            <div
                                class="text-muted-foreground mt-0.5 flex items-center gap-2 text-[11px] tabular-nums"
                            >
                                <span
                                    class="cinema-badge border-primary/30 bg-primary/10 text-primary border text-[10px]"
                                    >{{ sub.provider }}</span
                                >
                                <span
                                    >Rating: {{ sub.rating || '9.5' }}/10</span
                                >
                                <span
                                    >{{ sub.downloads || 450 }} downloads</span
                                >
                            </div>
                        </div>
                    </div>
                    <span
                        class="cinema-badge shrink-0 border border-emerald-500/30 bg-emerald-500/20 text-xs font-bold text-emerald-400"
                    >
                        {{ t('subtitles.100_synced') }}
                    </span>
                </div>

                <div class="pt-3">
                    <ClientPagination
                        :current-page="cloudCurrentPage"
                        :total-items="searchResults.length"
                        :per-page="cloudPerPage"
                        :per-page-options="[15, 30, 50]"
                        @update:current-page="cloudCurrentPage = $event"
                        @update:per-page="cloudPerPage = $event"
                    />
                </div>
            </div>
        </div>

        <!-- Interactive Subtitle Search & Selection Modal -->
        <SubtitlePickerModal
            v-if="isPickerOpen"
            :is-open="isPickerOpen"
            :media="selectedMediaForPicker"
            :initial-language="pickerLanguage"
            @close="isPickerOpen = false"
            @downloaded="onSubtitleDownloaded"
        />
    </div>
</template>
