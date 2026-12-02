<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import {
    Database,
    FolderSearch,
    Sliders,
    ChevronDown,
    Check,
    Play,
    Pause,
    X,
    Sparkles,
    Languages,
    Tag,
} from '@lucide/vue';

export interface OrganizerStrategy {
    id: string;
    tag: string;
    nameAr: string;
    nameEn: string;
    descAr: string;
    descEn: string;
    movie: string;
    series: string;
    exampleMovie: string;
    exampleSeries: string;
}

/** Progress fields read by the inline dry-run panel. */
interface PlanProgress {
    status?: string;
    current_item?: string | null;
    processed?: number;
    total?: number;
    progress_percent?: number;
}

type TitleLanguage = 'original' | 'english' | 'arabic';
type ConflictStrategy = 'skip' | 'overwrite' | 'rename' | 'keep_higher_quality';

defineProps<{
    sourceMode: 'virtual' | 'folder';
    sourceFolder: string;
    targetRoot: string;
    selectedStrategyId: string;
    strategies: OrganizerStrategy[];
    movieTemplate: string;
    seriesTemplate: string;
    conflictStrategy: 'skip' | 'overwrite' | 'rename' | 'keep_higher_quality';
    omitEpisodeTitle: boolean;
    fetchEpisodeTitles: boolean;
    titleLanguage: 'original' | 'english' | 'arabic';
    watcher?: Record<string, unknown> | null;
    isGeneratingPlan: boolean;
    planJobStatus?: PlanProgress;
}>();

const emit = defineEmits<{
    (e: 'update:sourceMode', val: 'virtual' | 'folder'): void;
    (e: 'update:sourceFolder', val: string): void;
    (e: 'update:targetRoot', val: string): void;
    (e: 'update:selectedStrategyId', val: string): void;
    (e: 'update:movieTemplate', val: string): void;
    (e: 'update:seriesTemplate', val: string): void;
    (
        e: 'update:conflictStrategy',
        val: 'skip' | 'overwrite' | 'rename' | 'keep_higher_quality',
    ): void;
    (e: 'update:titleLanguage', val: 'original' | 'english' | 'arabic'): void;
    (e: 'toggle-omit-episode-title'): void;
    (e: 'toggle-fetch-episode-titles'): void;
    (e: 'toggle-watcher'): void;
    (e: 'add-watch-folder', path: string): void;
    (e: 'remove-watch-folder', path: string): void;
    (e: 'start-dry-run'): void;
    (e: 'pause-plan'): void;
    (e: 'resume-plan'): void;
    (e: 'cancel-plan'): void;
}>();

const { t, isRTL } = useI18n();

const showAdvancedCustom = ref(false);

const handleSelectStrategy = (strat: OrganizerStrategy) => {
    emit('update:selectedStrategyId', strat.id);
    if (strat.id !== 'custom') {
        emit('update:movieTemplate', strat.movie);
        emit('update:seriesTemplate', strat.series);
    } else {
        showAdvancedCustom.value = true;
    }
};
</script>

<template>
    <div class="space-y-8">
        <!-- Source Selector: Virtual vs Folder -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <!-- Virtual Library -->
            <div
                @click="emit('update:sourceMode', 'virtual')"
                class="group relative cursor-pointer rounded-3xl border p-6 backdrop-blur-xl transition"
                :class="
                    sourceMode === 'virtual'
                        ? 'border-primary bg-primary/10 shadow-primary/10 shadow-xl'
                        : 'cf-glass border-border/80 hover:border-primary/40'
                "
            >
                <div class="flex items-start justify-between">
                    <div class="flex items-center gap-3.5">
                        <div
                            class="bg-primary/15 text-primary flex h-12 w-12 items-center justify-center rounded-2xl"
                        >
                            <Database class="h-6 w-6" />
                        </div>
                        <div>
                            <h3 class="text-foreground text-lg font-extrabold">
                                {{ t('organizer.current_virtual_library') }}
                            </h3>
                            <p class="text-muted-foreground mt-1 text-xs">
                                {{
                                    t(
                                        'organizer.organize_all_movies_series_already',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex h-6 w-6 items-center justify-center rounded-full border-2 transition-colors"
                        :class="
                            sourceMode === 'virtual'
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border'
                        "
                    >
                        <Check
                            v-if="sourceMode === 'virtual'"
                            class="h-3.5 w-3.5 stroke-[3]"
                        />
                    </div>
                </div>
            </div>

            <!-- Custom Raw Folder -->
            <div
                @click="emit('update:sourceMode', 'folder')"
                class="group relative cursor-pointer rounded-3xl border p-6 backdrop-blur-xl transition"
                :class="
                    sourceMode === 'folder'
                        ? 'border-primary bg-primary/10 shadow-primary/10 shadow-xl'
                        : 'cf-glass border-border/80 hover:border-primary/40'
                "
            >
                <div class="flex items-start justify-between">
                    <div class="flex items-center gap-3.5">
                        <div
                            class="flex h-12 w-12 items-center justify-center rounded-2xl bg-purple-500/15 text-purple-400"
                        >
                            <FolderSearch class="h-6 w-6" />
                        </div>
                        <div>
                            <h3 class="text-foreground text-lg font-extrabold">
                                {{ t('organizer.raw_unorganized_folder') }}
                            </h3>
                            <p class="text-muted-foreground mt-1 text-xs">
                                {{
                                    t(
                                        'organizer.scan_a_raw_downloads_torrent_folder',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex h-6 w-6 items-center justify-center rounded-full border-2 transition-colors"
                        :class="
                            sourceMode === 'folder'
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border'
                        "
                    >
                        <Check
                            v-if="sourceMode === 'folder'"
                            class="h-3.5 w-3.5 stroke-[3]"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Target Root & Source Folder Input Card -->
        <div
            class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 backdrop-blur-xl"
        >
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div v-if="sourceMode === 'folder'" class="space-y-1.5">
                    <label
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                    >
                        {{ t('organizer.source_folder_path') }}
                    </label>
                    <input
                        :value="sourceFolder"
                        @input="
                            emit(
                                'update:sourceFolder',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                        type="text"
                        placeholder="e.g. D:/Downloads"
                        class="cf-field border-border/80 bg-card/80 text-foreground focus:border-primary h-10 w-full rounded-xl border px-4 font-mono text-xs focus:outline-none"
                    />
                </div>

                <div
                    class="space-y-1.5"
                    :class="{ 'md:col-span-2': sourceMode === 'virtual' }"
                >
                    <label
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                    >
                        {{ t('organizer.destination_library_root_path') }}
                    </label>
                    <input
                        :value="targetRoot"
                        @input="
                            emit(
                                'update:targetRoot',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                        type="text"
                        placeholder="e.g. H:/Entertainment"
                        class="cf-field border-border/80 bg-card/80 text-foreground focus:border-primary h-10 w-full rounded-xl border px-4 font-mono text-xs focus:outline-none"
                    />
                </div>
            </div>
        </div>

        <!-- Strategy Presets -->
        <div class="space-y-4">
            <h2
                class="text-foreground flex items-center gap-2 text-sm font-extrabold tracking-wider uppercase"
            >
                <Sliders class="text-primary h-4 w-4" />
                {{ t('organizer.choose_organization_preset_structure') }}
            </h2>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div
                    v-for="strat in strategies"
                    :key="strat.id"
                    @click="handleSelectStrategy(strat)"
                    class="relative cursor-pointer rounded-2xl border p-5 backdrop-blur-xl transition"
                    :class="
                        selectedStrategyId === strat.id
                            ? 'border-primary bg-primary/10 shadow-primary/10 shadow-lg'
                            : 'cf-glass border-border/70 hover:border-primary/40'
                    "
                >
                    <div class="mb-2 flex items-center justify-between">
                        <span
                            class="border-primary/30 bg-primary/15 text-primary rounded-md border px-2 py-0.5 text-[10px] font-bold"
                        >
                            {{ strat.tag }}
                        </span>
                        <div
                            class="flex h-5 w-5 items-center justify-center rounded-full border"
                            :class="
                                selectedStrategyId === strat.id
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border'
                            "
                        >
                            <Check
                                v-if="selectedStrategyId === strat.id"
                                class="h-3 w-3 stroke-[3]"
                            />
                        </div>
                    </div>
                    <h4 class="text-foreground text-sm font-bold">
                        {{ isRTL ? strat.nameAr : strat.nameEn }}
                    </h4>
                    <p class="text-muted-foreground mt-1 text-xs">
                        {{ isRTL ? strat.descAr : strat.descEn }}
                    </p>
                </div>
            </div>

            <!-- Collapsible Template Preview & Custom Editor -->
            <div class="pt-1">
                <button
                    type="button"
                    @click="showAdvancedCustom = !showAdvancedCustom"
                    class="tap-area-y text-muted-foreground hover:text-primary flex cursor-pointer items-center gap-1.5 text-xs font-bold transition-colors"
                >
                    <ChevronDown
                        class="h-4 w-4 transition-transform"
                        :class="{ 'rotate-180': showAdvancedCustom }"
                    />
                    {{ t('organizer.preview_customize_path_templates') }}
                </button>

                <div
                    v-if="showAdvancedCustom || selectedStrategyId === 'custom'"
                    class="cf-glass border-border/80 mt-3 space-y-4 rounded-2xl border p-5"
                >
                    <div class="space-y-1.5">
                        <label
                            class="text-muted-foreground block text-xs font-bold"
                        >
                            {{ t('organizer.movie_path_template') }}
                        </label>
                        <input
                            :value="movieTemplate"
                            @input="
                                emit(
                                    'update:movieTemplate',
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                            type="text"
                            dir="ltr"
                            class="cf-field border-border/80 bg-card/80 text-primary focus:border-primary h-10 w-full rounded-xl border px-3.5 font-mono text-xs focus:outline-none"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label
                            class="text-muted-foreground block text-xs font-bold"
                        >
                            {{ t('organizer.series_path_template') }}
                        </label>
                        <input
                            :value="seriesTemplate"
                            @input="
                                emit(
                                    'update:seriesTemplate',
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                            type="text"
                            dir="ltr"
                            class="cf-field border-border/80 bg-card/80 text-primary focus:border-primary h-10 w-full rounded-xl border px-3.5 font-mono text-xs focus:outline-none"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Naming Preferences & Conflict Handling -->
        <div
            class="cf-glass border-border/80 space-y-5 rounded-3xl border p-6 backdrop-blur-xl"
        >
            <h3
                class="text-foreground flex items-center gap-2 text-xs font-bold tracking-wider uppercase"
            >
                <Tag class="text-primary h-4 w-4" />
                {{ t('organizer.naming_preferences_conflict_rules') }}
            </h3>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <!-- Title Language -->
                <div class="space-y-1.5">
                    <label
                        class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                    >
                        <Languages class="text-primary h-3.5 w-3.5" />
                        {{ t('organizer.preferred_title_language') }}
                    </label>
                    <select
                        :value="titleLanguage"
                        @change="
                            emit(
                                'update:titleLanguage',
                                ($event.target as HTMLSelectElement)
                                    .value as TitleLanguage,
                            )
                        "
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 w-full rounded-xl border px-4 text-xs font-bold focus:outline-none"
                    >
                        <option
                            value="original"
                            class="bg-card text-foreground"
                        >
                            {{ t('organizer.original_metadata_title') }}
                        </option>
                        <option value="english" class="bg-card text-foreground">
                            {{ t('organizer.english_title') }}
                        </option>
                        <option value="arabic" class="bg-card text-foreground">
                            {{ t('organizer.arabic_title') }}
                        </option>
                    </select>
                </div>

                <!-- Conflict Strategy -->
                <div class="space-y-1.5">
                    <label
                        class="text-muted-foreground block text-xs font-semibold"
                    >
                        {{ t('organizer.existing_file_conflict_rule') }}
                    </label>
                    <select
                        :value="conflictStrategy"
                        @change="
                            emit(
                                'update:conflictStrategy',
                                ($event.target as HTMLSelectElement)
                                    .value as ConflictStrategy,
                            )
                        "
                        class="cf-glass border-border/80 bg-card text-foreground focus:border-primary h-10 w-full rounded-xl border px-4 text-xs font-bold focus:outline-none"
                    >
                        <option value="skip" class="bg-card text-foreground">
                            {{ t('organizer.skip_if_destination_exists') }}
                        </option>
                        <option
                            value="keep_higher_quality"
                            class="bg-card text-foreground"
                        >
                            {{ t('organizer.replace_only_if_higher_quality') }}
                        </option>
                        <option value="rename" class="bg-card text-foreground">
                            {{ t('organizer.rename_with_unique_suffix') }}
                        </option>
                        <option
                            value="overwrite"
                            class="bg-card text-foreground"
                        >
                            {{ t('organizer.overwrite_existing_files') }}
                        </option>
                    </select>
                </div>
            </div>

            <!-- Naming Switches -->
            <div class="grid grid-cols-1 gap-3 pt-1 sm:grid-cols-2">
                <label
                    class="cf-glass border-border/70 hover:border-primary/40 flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition-colors"
                >
                    <span class="text-foreground text-xs font-semibold">
                        {{ t('organizer.fetch_episode_titles_from_tmdb') }}
                    </span>
                    <input
                        type="checkbox"
                        :checked="fetchEpisodeTitles"
                        @change="emit('toggle-fetch-episode-titles')"
                        class="border-border bg-card text-primary focus:ring-primary rounded"
                    />
                </label>

                <label
                    class="cf-glass border-border/70 hover:border-primary/40 flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition-colors"
                >
                    <span class="text-foreground text-xs font-semibold">
                        {{ t('organizer.omit_episode_title_sxxexx_only') }}
                    </span>
                    <input
                        type="checkbox"
                        :checked="omitEpisodeTitle"
                        @change="emit('toggle-omit-episode-title')"
                        class="border-border bg-card text-primary focus:ring-primary rounded"
                    />
                </label>
            </div>
        </div>

        <!-- Inline Dry-Run Progress Panel -->
        <div
            v-if="
                isGeneratingPlan ||
                ['generating', 'scanning'].includes(
                    planJobStatus?.status ?? '',
                ) ||
                planJobStatus?.status === 'paused'
            "
            class="cf-glass-elevated border-primary/35 bg-primary/10 space-y-3 rounded-3xl border p-5 backdrop-blur-xl"
        >
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-0.5">
                    <div
                        class="text-foreground flex items-center gap-2 text-sm font-extrabold"
                    >
                        <span
                            class="h-2 w-2 animate-pulse rounded-full"
                            :class="
                                planJobStatus?.status === 'paused'
                                    ? 'bg-warning-400'
                                    : 'bg-primary'
                            "
                        />
                        {{
                            planJobStatus?.status === 'paused'
                                ? t('organizer.dry_run_analysis_paused')
                                : t(
                                      'organizer.analyzing_files_building_dry_run',
                                  )
                        }}
                    </div>
                    <p
                        class="text-muted-foreground max-w-xl truncate font-mono text-xs"
                    >
                        {{
                            planJobStatus?.current_item ||
                            t('organizer.preparing_scanner')
                        }}
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        v-if="
                            ['generating', 'scanning'].includes(
                                planJobStatus?.status ?? '',
                            )
                        "
                        type="button"
                        @click="emit('pause-plan')"
                        class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold"
                    >
                        <Pause class="h-3.5 w-3.5" />
                        {{ t('common.pause') }}
                    </button>
                    <button
                        v-else-if="planJobStatus?.status === 'paused'"
                        type="button"
                        @click="emit('resume-plan')"
                        class="border-success-500/35 bg-success-500/20 text-success-300 hover:bg-success-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold"
                    >
                        <Play class="h-3.5 w-3.5" />
                        {{ t('common.resume') }}
                    </button>
                    <button
                        type="button"
                        @click="emit('cancel-plan')"
                        class="border-destructive/35 bg-destructive/20 text-destructive hover:bg-destructive/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold"
                    >
                        <X class="h-3.5 w-3.5" />
                        {{ t('organizer.cancel') }}
                    </button>
                </div>
            </div>

            <div class="space-y-1">
                <div
                    class="bg-muted/50 h-2 w-full overflow-hidden rounded-full"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{
                            width: `${Math.min(100, Number(planJobStatus?.progress_percent || 0))}%`,
                        }"
                    />
                </div>
                <div
                    class="text-muted-foreground flex justify-between font-mono text-[11px] tabular-nums"
                >
                    <span
                        >{{ planJobStatus?.processed || 0 }} /
                        {{ planJobStatus?.total || 0 }}</span
                    >
                    <span
                        >{{
                            Math.round(
                                Number(planJobStatus?.progress_percent || 0),
                            )
                        }}%</span
                    >
                </div>
            </div>
        </div>

        <!-- Launch Dry-Run Button -->
        <div class="flex justify-end pt-2">
            <button
                type="button"
                @click="emit('start-dry-run')"
                :disabled="
                    isGeneratingPlan ||
                    ['generating', 'scanning'].includes(
                        planJobStatus?.status ?? '',
                    ) ||
                    planJobStatus?.status === 'paused'
                "
                class="bg-primary text-primary-foreground shadow-primary/25 flex min-h-12 cursor-pointer items-center gap-2 rounded-2xl px-8 py-3.5 text-sm font-black shadow-xl transition hover:brightness-105 active:scale-95 disabled:opacity-50"
            >
                <Sparkles class="h-4 w-4 fill-current" />
                {{ t('organizer.start_safe_dry_run_simulation') }}
            </button>
        </div>
    </div>
</template>
