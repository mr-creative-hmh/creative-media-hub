<script setup lang="ts">
import { ChevronDown, Languages } from '@lucide/vue';
import { onMounted, reactive, ref } from 'vue';
import {
    index as episodeTitles,
    updateSeasonLanguage,
    updateSeriesLanguage,
    updateTitles,
} from '@/actions/App/Http/Controllers/EpisodeTitleController';
import ActionButton from '@/components/common/ActionButton.vue';
import { Spinner } from '@/components/ui/spinner';
import { useToast } from '@/composables/useToast';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';

type TitleLanguage = 'auto' | 'ar' | 'en';

interface EpisodeTitles {
    id: number;
    episode_number: number;
    title: string;
    title_ar: string | null;
}

interface SeasonTitles {
    id: number;
    season_number: number;
    /** Null follows the series setting. */
    language: TitleLanguage | null;
    shows_english: boolean;
    arabic_count: number;
    episodes: EpisodeTitles[];
}

interface EpisodeTitlesResponse {
    language: TitleLanguage;
    seasons: SeasonTitles[];
}

const props = defineProps<{ seriesId: number }>();

const { t } = useI18n();
const toast = useToast();

const isLoading = ref(true);
const seriesLanguage = ref<TitleLanguage>('auto');
const seasons = ref<SeasonTitles[]>([]);
const openSeasonId = ref<number | null>(null);
/** Edited titles by episode id, so typing survives a reload of the list. */
const drafts = reactive<Record<number, { title: string; title_ar: string }>>(
    {},
);

const languages: TitleLanguage[] = ['auto', 'ar', 'en'];

const apply = (data: EpisodeTitlesResponse): void => {
    seriesLanguage.value = data.language;
    seasons.value = data.seasons;
    for (const season of data.seasons) {
        for (const episode of season.episodes) {
            drafts[episode.id] = {
                title: episode.title,
                title_ar: episode.title_ar ?? '',
            };
        }
    }
};

const load = async (): Promise<void> => {
    isLoading.value = true;
    try {
        apply(
            await api.get<EpisodeTitlesResponse>(episodeTitles(props.seriesId)),
        );
    } catch {
        toast.error(t('media_detail.fix_match.episodes_load_failed'));
    } finally {
        isLoading.value = false;
    }
};

onMounted(load);

/** Runs a change and reports it; resolves false on failure so the button shows the error. */
const save = async (
    request: () => Promise<EpisodeTitlesResponse>,
): Promise<boolean> => {
    try {
        apply(await request());
        toast.success(t('media_detail.fix_match.episodes_saved'));

        return true;
    } catch {
        toast.error(t('media_detail.fix_match.episodes_save_failed'));

        return false;
    }
};

const setSeriesLanguage = (language: TitleLanguage): Promise<boolean> =>
    save(() =>
        api.put<EpisodeTitlesResponse>(updateSeriesLanguage(props.seriesId), {
            language,
        }),
    );

const setSeasonLanguage = (
    season: SeasonTitles,
    value: string,
): Promise<boolean> =>
    save(() =>
        api.put<EpisodeTitlesResponse>(updateSeasonLanguage(season.id), {
            language: value === 'inherit' ? null : value,
        }),
    );

const saveEpisode = (episode: EpisodeTitles): Promise<boolean> =>
    save(() =>
        api.put<EpisodeTitlesResponse>(updateTitles(episode.id), {
            title: drafts[episode.id].title.trim() || episode.title,
            title_ar: drafts[episode.id].title_ar.trim() || null,
        }),
    );

const isDirty = (episode: EpisodeTitles): boolean =>
    drafts[episode.id]?.title !== episode.title ||
    drafts[episode.id]?.title_ar !== (episode.title_ar ?? '');

const languageLabel = (language: TitleLanguage): string =>
    t(`media_detail.fix_match.language_${language}`);

const inputClass =
    'focus:border-accent-500 bg-surface-raised/90 h-9 w-full min-w-0 rounded-xl border border-white/10 px-3 text-xs text-white focus:outline-none';
</script>

<template>
    <div class="flex-1 space-y-4 overflow-y-auto pe-1">
        <div
            v-if="isLoading"
            class="text-muted-foreground flex items-center justify-center gap-2 py-10 text-xs"
        >
            <Spinner class="size-4" />
            {{ t('common.loading') }}
        </div>

        <template v-else>
            <!-- Series-wide language -->
            <section
                class="border-border/70 bg-card/60 space-y-3 rounded-2xl border p-4"
            >
                <div class="flex items-start gap-3">
                    <Languages class="text-primary mt-0.5 size-4 shrink-0" />
                    <div class="min-w-0">
                        <h4 class="text-foreground text-sm font-bold">
                            {{ t('media_detail.fix_match.episodes_language') }}
                        </h4>
                        <p class="text-muted-foreground mt-0.5 text-xs">
                            {{
                                t(
                                    'media_detail.fix_match.episodes_language_hint',
                                )
                            }}
                        </p>
                    </div>
                </div>
                <div
                    role="radiogroup"
                    :aria-label="t('media_detail.fix_match.episodes_language')"
                    class="flex flex-wrap gap-2"
                >
                    <ActionButton
                        v-for="language in languages"
                        :key="language"
                        role="radio"
                        :aria-checked="seriesLanguage === language"
                        size="sm"
                        :variant="
                            seriesLanguage === language ? 'default' : 'outline'
                        "
                        :label="languageLabel(language)"
                        @click="() => setSeriesLanguage(language)"
                    />
                </div>
            </section>

            <!-- Seasons -->
            <section
                v-for="season in seasons"
                :key="season.id"
                class="border-border/70 bg-card/40 rounded-2xl border"
            >
                <div class="flex flex-wrap items-center gap-3 p-3 sm:p-4">
                    <button
                        type="button"
                        class="focus-ring flex min-w-0 flex-1 cursor-pointer items-center gap-2 rounded-xl text-start"
                        :aria-expanded="openSeasonId === season.id"
                        @click="
                            openSeasonId =
                                openSeasonId === season.id ? null : season.id
                        "
                    >
                        <ChevronDown
                            class="text-muted-foreground size-4 shrink-0 transition-transform duration-200 motion-reduce:transition-none"
                            :class="
                                openSeasonId === season.id ? '' : '-rotate-90'
                            "
                        />
                        <span class="text-foreground text-sm font-bold">
                            {{
                                t('media_detail.fix_match.season_number', {
                                    number: season.season_number,
                                })
                            }}
                        </span>
                        <span
                            class="text-muted-foreground text-xs tabular-nums"
                        >
                            {{
                                t('media_detail.fix_match.arabic_coverage', {
                                    count: season.arabic_count,
                                    total: season.episodes.length,
                                })
                            }}
                        </span>
                        <span
                            class="text-2xs rounded-md border px-1.5 py-0.5 font-bold"
                            :class="
                                season.shows_english
                                    ? 'border-white/15 text-white/70'
                                    : 'border-primary/35 text-primary'
                            "
                        >
                            {{
                                season.shows_english
                                    ? t('media_detail.fix_match.shows_english')
                                    : t('media_detail.fix_match.shows_arabic')
                            }}
                        </span>
                    </button>

                    <label class="flex items-center gap-2 text-xs">
                        <span
                            class="text-muted-foreground sr-only sm:not-sr-only sm:whitespace-nowrap"
                        >
                            {{ t('media_detail.fix_match.season_language') }}
                        </span>
                        <select
                            :value="season.language ?? 'inherit'"
                            :class="[inputClass, 'w-auto']"
                            @change="
                                setSeasonLanguage(
                                    season,
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option value="inherit">
                                {{
                                    t('media_detail.fix_match.follow_series', {
                                        language: languageLabel(seriesLanguage),
                                    })
                                }}
                            </option>
                            <option
                                v-for="language in languages"
                                :key="language"
                                :value="language"
                            >
                                {{ languageLabel(language) }}
                            </option>
                        </select>
                    </label>
                </div>

                <ul
                    v-if="openSeasonId === season.id"
                    class="border-border/60 divide-border/40 divide-y border-t"
                >
                    <li
                        v-for="episode in season.episodes"
                        :key="episode.id"
                        class="grid grid-cols-[2.5rem_1fr] items-center gap-2 px-3 py-2.5 sm:grid-cols-[2.5rem_1fr_1fr_2rem] sm:px-4"
                    >
                        <span
                            class="text-muted-foreground text-xs font-bold tabular-nums"
                            >E{{ episode.episode_number }}</span
                        >
                        <input
                            v-model="drafts[episode.id].title"
                            type="text"
                            dir="ltr"
                            :class="inputClass"
                            :aria-label="
                                t('media_detail.fix_match.english_title_for', {
                                    number: episode.episode_number,
                                })
                            "
                        />
                        <input
                            v-model="drafts[episode.id].title_ar"
                            type="text"
                            dir="rtl"
                            :placeholder="
                                t('media_detail.fix_match.missing_arabic_title')
                            "
                            :class="[
                                inputClass,
                                'col-start-2 sm:col-start-auto',
                            ]"
                            :aria-label="
                                t('media_detail.fix_match.arabic_title_for', {
                                    number: episode.episode_number,
                                })
                            "
                        />
                        <ActionButton
                            action="save"
                            size="icon-sm"
                            class="col-start-2 justify-self-end sm:col-start-auto"
                            :disabled="!isDirty(episode)"
                            :label="t('common.save')"
                            @click="() => saveEpisode(episode)"
                        />
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
