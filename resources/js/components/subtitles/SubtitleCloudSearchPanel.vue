<script setup lang="ts">
import { computed, ref } from 'vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useToast } from '@/composables/useToast';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    download as downloadSubtitleRoute,
    library as libraryRoute,
    search as searchSubtitlesRoute,
    series as seriesDetailsRoute,
} from '@/routes/api/subtitles';
import type {
    CloudSubtitleResult,
    LibraryMediaRow,
    SeriesDetailsResponse,
} from '@/types/subtitles';
import { Download, Globe, Loader2, Search } from '@lucide/vue';

const emit = defineEmits<{
    (e: 'attached'): void;
}>();

const { t } = useI18n();
const toast = useToast();

const query = ref('');
const targetLang = ref('ar');
const isSearching = ref(false);
const results = ref<CloudSubtitleResult[] | null>(null);
const currentPage = ref(1);
const perPage = ref(15);

// Target Media Picker State
const targetSearch = ref('');
const targetCandidates = ref<LibraryMediaRow[]>([]);
const selectedSeriesEpisodes = ref<Array<{ id: number; label: string }>>([]);
const selectedTarget = ref<{
    type: 'movie' | 'episode';
    id: number;
    label: string;
} | null>(null);
const attachingIdx = ref<number | null>(null);

const paginatedResults = computed(() => {
    if (!results.value) {
        return [];
    }
    const start = (currentPage.value - 1) * perPage.value;
    return results.value.slice(start, start + perPage.value);
});

const runCloudSearch = async () => {
    if (!query.value.trim()) {
        return;
    }
    isSearching.value = true;
    currentPage.value = 1;
    try {
        const res = await api.get<{ results?: CloudSubtitleResult[] }>(
            searchSubtitlesRoute(),
            {
                query: {
                    query: query.value.trim(),
                    language: targetLang.value,
                },
            },
        );
        results.value = res.results ?? [];
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.message
                : t('subtitles.failed_to_search_subtitles'),
        );
    } finally {
        isSearching.value = false;
    }
};

const searchTargetMedia = async () => {
    if (!targetSearch.value.trim()) {
        targetCandidates.value = [];
        return;
    }
    try {
        const res = await api.get<{ data: LibraryMediaRow[] }>(libraryRoute(), {
            query: {
                search: targetSearch.value.trim(),
                per_page: 10,
            },
        });
        targetCandidates.value = res.data;
        selectedSeriesEpisodes.value = [];
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    }
};

const chooseMediaCandidate = async (candidate: LibraryMediaRow) => {
    if (candidate.kind === 'movie') {
        selectedTarget.value = {
            type: 'movie',
            id: candidate.id,
            label: candidate.title,
        };
        selectedSeriesEpisodes.value = [];
        return;
    }

    try {
        const details = await api.get<SeriesDetailsResponse>(
            seriesDetailsRoute(candidate.id),
        );
        const eps: Array<{ id: number; label: string }> = [];
        for (const season of details.seasons) {
            for (const ep of season.episodes) {
                const s = String(ep.season_number).padStart(2, '0');
                const e = String(ep.episode_number).padStart(2, '0');
                eps.push({
                    id: ep.id,
                    label: `${candidate.title} S${s}E${e} · ${ep.title}`,
                });
            }
        }
        selectedSeriesEpisodes.value = eps;
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    }
};

const attachResult = async (sub: CloudSubtitleResult, idx: number) => {
    if (!selectedTarget.value) {
        toast.warning(t('subtitles_view.pick_target_media_first'));
        return;
    }
    attachingIdx.value = idx;
    try {
        await api.post(downloadSubtitleRoute(), {
            type: selectedTarget.value.type,
            id: selectedTarget.value.id,
            language: targetLang.value,
            download_url: sub.download_url || sub.url,
            release_name: sub.release || sub.file_name,
            source: sub.provider,
            file_id: sub.file_id ?? sub.id,
        });
        toast.success(t('subtitles.subtitle_ready'));
        emit('attached');
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || t('subtitles.failed_to_download_subtitle')
                : t('subtitles.download_error'),
        );
    } finally {
        attachingIdx.value = null;
    }
};
</script>

<template>
    <div class="space-y-4">
        <!-- Cloud Search Controls + Attach Target Picker -->
        <div
            class="cf-glass border-border/70 grid grid-cols-1 gap-4 rounded-2xl border p-4 lg:grid-cols-12"
        >
            <form
                class="flex flex-wrap items-end gap-2 lg:col-span-7"
                @submit.prevent="runCloudSearch"
            >
                <div class="min-w-48 flex-1 space-y-1">
                    <label
                        class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >
                        {{ t('subtitles.live_cloud_subtitle_search_engine') }}
                    </label>
                    <input
                        v-model="query"
                        type="text"
                        :placeholder="
                            t('subtitles.search_movie_or_series_title')
                        "
                        class="border-border/70 bg-background/80 w-full rounded-xl border px-3 py-2 text-xs"
                    />
                </div>
                <select
                    v-model="targetLang"
                    class="border-border/70 bg-background/80 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <option value="ar">Arabic (ar)</option>
                    <option value="en">English (en)</option>
                    <option value="fr">French (fr)</option>
                    <option value="es">Spanish (es)</option>
                    <option value="de">German (de)</option>
                    <option value="tr">Turkish (tr)</option>
                </select>
                <Button type="submit" size="sm" :disabled="isSearching">
                    <Loader2
                        v-if="isSearching"
                        class="me-1.5 h-3.5 w-3.5 animate-spin"
                    />
                    <Search v-else class="me-1.5 h-3.5 w-3.5" />
                    {{ t('subtitles.search_cloud') }}
                </Button>
            </form>

            <!-- Target Media Picker -->
            <div class="space-y-1 lg:col-span-5">
                <label
                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                >
                    {{ t('subtitles_view.attach_target_label') }}
                </label>
                <div class="flex gap-2">
                    <input
                        v-model="targetSearch"
                        type="text"
                        :placeholder="
                            t('subtitles_view.attach_target_placeholder')
                        "
                        class="border-border/70 bg-background/80 flex-1 rounded-xl border px-3 py-2 text-xs"
                        @keyup.enter="searchTargetMedia"
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        @click="searchTargetMedia"
                    >
                        {{ t('common.search') }}
                    </Button>
                </div>

                <div
                    v-if="selectedTarget"
                    class="text-success-400 text-[11px] font-bold"
                >
                    ✓ {{ selectedTarget.label }}
                </div>

                <div
                    v-if="targetCandidates.length > 0"
                    class="flex flex-wrap gap-1 pt-1"
                >
                    <button
                        v-for="cand in targetCandidates"
                        :key="`${cand.kind}-${cand.id}`"
                        type="button"
                        class="border-border/60 bg-background/70 hover:border-primary rounded-lg border px-2 py-1 text-[11px]"
                        @click="chooseMediaCandidate(cand)"
                    >
                        {{ cand.kind === 'series' ? '📺' : '🎬' }}
                        {{ cand.title }}
                    </button>
                </div>

                <select
                    v-if="selectedSeriesEpisodes.length > 0"
                    class="border-border/70 bg-background/80 mt-1 w-full rounded-xl border px-2.5 py-1.5 text-xs"
                    @change="
                        (ev) => {
                            const id = Number(
                                (ev.target as HTMLSelectElement).value,
                            );
                            const found = selectedSeriesEpisodes.find(
                                (x) => x.id === id,
                            );
                            if (found) {
                                selectedTarget = {
                                    type: 'episode',
                                    id: found.id,
                                    label: found.label,
                                };
                            }
                        }
                    "
                >
                    <option value="">
                        {{ t('subtitles_view.choose_episode') }}
                    </option>
                    <option
                        v-for="ep in selectedSeriesEpisodes"
                        :key="ep.id"
                        :value="ep.id"
                    >
                        {{ ep.label }}
                    </option>
                </select>
            </div>
        </div>

        <!-- Results -->
        <EmptyState
            v-if="results === null"
            :icon="Globe"
            :title="t('subtitles.live_cloud_subtitle_search_engine')"
            :description="
                t('subtitles.querying_subsense_yts_subs_opensubtitles_and')
            "
            size="compact"
        />

        <EmptyState
            v-else-if="results.length === 0"
            :icon="Search"
            :title="t('subtitles.no_results')"
            size="compact"
        />

        <div v-else class="space-y-2">
            <div
                v-for="(sub, idx) in paginatedResults"
                :key="`${sub.provider}-${sub.id ?? idx}`"
                class="cf-glass border-border/70 flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-3.5 text-xs"
            >
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="bg-primary/15 text-primary rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                        >
                            {{ sub.provider || 'Cloud' }}
                        </span>
                        <span class="truncate font-bold">
                            {{ sub.release || sub.file_name || 'Subtitle' }}
                        </span>
                    </div>
                    <div class="text-muted-foreground flex gap-3 text-[11px]">
                        <span v-if="sub.rating !== undefined"
                            >★ {{ sub.rating }}</span
                        >
                        <span v-if="sub.downloads !== undefined"
                            >{{ sub.downloads }}
                            {{ t('subtitles.downloads') }}</span
                        >
                    </div>
                </div>

                <Button
                    size="sm"
                    :disabled="attachingIdx === idx"
                    @click="attachResult(sub, idx)"
                >
                    <Loader2
                        v-if="attachingIdx === idx"
                        class="me-1.5 h-3.5 w-3.5 animate-spin"
                    />
                    <Download v-else class="me-1.5 h-3.5 w-3.5" />
                    {{ t('subtitles.download_and_apply') }}
                </Button>
            </div>

            <ClientPagination
                v-model:current-page="currentPage"
                v-model:per-page="perPage"
                :total-items="results.length"
                :per-page-options="[10, 15, 30]"
            />
        </div>
    </div>
</template>
