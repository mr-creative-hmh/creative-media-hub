<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted, defineAsyncComponent } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import PageBanner from '@/components/common/PageBanner.vue';
import OrganizerConfigStep, {
    type OrganizerStrategy,
} from '@/components/organizer/OrganizerConfigStep.vue';
import type { PlanItem } from '@/components/organizer/OrganizerItemCorrectionModal.vue';
import { useOrganizerPlan } from '@/composables/useOrganizerPlan';
import type { PlanJobStatus } from '@/composables/useOrganizerPlan';
import { useOrganizerExecution } from '@/composables/useOrganizerExecution';
import { useToast } from '@/composables/useToast';
import { api } from '@/lib/http';
import { status as planStatusRoute } from '@/routes/api/organizer/plan';
import { pin as pinCatalogRoute } from '@/routes/api/organizer/offline-catalog';
import { HardDrive, Check } from '@lucide/vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';

const OrganizerDryRunStep = defineAsyncComponent(
    () => import('@/components/organizer/OrganizerDryRunStep.vue'),
);
const OrganizerExecutionStep = defineAsyncComponent(
    () => import('@/components/organizer/OrganizerExecutionStep.vue'),
);
const OrganizerItemCorrectionModal = defineAsyncComponent(
    () => import('@/components/organizer/OrganizerItemCorrectionModal.vue'),
);
const OrganizerBatchCorrectionModal = defineAsyncComponent(
    () => import('@/components/organizer/OrganizerBatchCorrectionModal.vue'),
);

const props = defineProps<{
    defaultMovieTemplate: string;
    defaultSeriesTemplate: string;
    defaultWorkingDir?: string;
    watcherStatus?: Record<string, unknown> | null;
}>();

const { t } = useI18n();
const toast = useToast();

// Moving files runs as an app-wide job (it keeps going on other pages and after a reload).
const {
    executionStatus,
    totalItems: executionTotalItems,
    processedCount,
    currentFile: currentExecutionFile,
    currentAction: currentExecutionAction,
    logs: executionLogs,
    progressPercent: executionProgressPercent,
    libraryScan,
    autoScanLibrary,
    setAutoScanLibrary,
    scanOrganizedIntoLibrary,
    start: startExecution,
    pause: pauseExecution,
    resume: resumeExecution,
    cancel: cancelExecution,
    reset: resetExecution,
} = useOrganizerExecution();

// A run in progress (or just finished) opens straight on the execution step.
const step = ref<1 | 2 | 3>(executionStatus.value === 'idle' ? 1 : 3);
watch(executionStatus, (status) => {
    if (status === 'running' || status === 'paused') {
        step.value = 3;
    }
});
const sourceMode = ref<'virtual' | 'folder'>('virtual');
const sourceFolder = ref('D:/Downloads');
const targetRoot = ref(props.defaultWorkingDir || 'H:/Entertainment');

// Strategies catalog
const strategies: OrganizerStrategy[] = [
    {
        id: 'cmh',
        tag: 'Creative Media Hub',
        nameAr: 'نمط Creative Media Hub الذكي (موصى به)',
        nameEn: 'Creative Media Hub Smart Standard (Recommended)',
        descAr: 'تصنيف تلقائي متكامل: ينظم الأفلام حسب النوع ويجمع سلاسل الأفلام (Collections) تلقائياً مع معالجة الأفلام الفردية بنظافة.',
        descEn: 'Intelligent multi-tier structure: auto-detects movie collections/franchises and genres with clean standalone fallbacks.',
        movie: '{Type}/{Genre}/{Collection}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}',
        series: '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}',
        exampleMovie:
            'Movies/Fantasy/Harry Potter Collection/Harry Potter and the Goblet of Fire (2005)/... [1080p].mkv',
        exampleSeries:
            'TV Shows/Breaking Bad (2008)/Season 01/Breaking Bad - S01E01 - Pilot [1080p].mkv',
    },
    {
        id: 'plex',
        tag: 'Plex / Emby',
        nameAr: 'نمط Plex و Emby القياسي',
        nameEn: 'Plex & Emby Standard',
        descAr: 'المعيار المعتمد لمخدمات Plex و Emby: مجلد مخصص لكل فيلم ومجلدات مواسم للمسلسلات.',
        descEn: 'Industry standard: dedicated folder per movie, Season subfolders for series.',
        movie: '{Type}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}',
        series: '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}',
        exampleMovie: 'Movies/Inception (2010)/Inception (2010) [1080p].mkv',
        exampleSeries:
            'TV Shows/Rick and Morty (2013)/Season 01/Rick and Morty - S01E01 - Pilot [1080p].mkv',
    },
    {
        id: 'jellyfin',
        tag: 'Jellyfin / Kodi',
        nameAr: 'نمط Jellyfin و Kodi النظيف',
        nameEn: 'Jellyfin & Kodi Clean Standard',
        descAr: 'هيكل مجلدات مبسط ومثالي لمخدمات Jellyfin، Kodi، و Infuse.',
        descEn: 'Clean minimalist structure optimized for Jellyfin, Kodi, and Infuse.',
        movie: '{Type}/{Title} ({Year})/{Title} ({Year}).{ext}',
        series: '{Type}/{Title}/Season {Season:02}/{Title} S{Season:02}E{Episode:02}.{ext}',
        exampleMovie: 'Movies/Interstellar (2014)/Interstellar (2014).mp4',
        exampleSeries:
            'TV Shows/Breaking Bad/Season 01/Breaking Bad S01E01.mkv',
    },
    {
        id: 'custom',
        tag: 'Dynamic Syntax',
        nameAr: 'تخصيص يدوي متقدم للرموز',
        nameEn: 'Custom Pattern Builder',
        descAr: 'صمم القوالب بحرية تامة باستخدام الرموز الديناميكية المتاحة.',
        descEn: 'Build completely custom folder and file naming patterns with tokens.',
        movie: '{Type}/{Genre}/{Collection}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}',
        series: '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}',
        exampleMovie: 'Customizable syntax below',
        exampleSeries: 'Customizable syntax below',
    },
];

const selectedStrategyId = ref('cmh');
const movieTemplate = ref(props.defaultMovieTemplate || strategies[0].movie);
const seriesTemplate = ref(props.defaultSeriesTemplate || strategies[0].series);
const conflictStrategy = ref<
    'skip' | 'overwrite' | 'rename' | 'keep_higher_quality'
>('skip');
const omitEpisodeTitle = ref(false);
const fetchEpisodeTitles = ref(true);
const titleLanguage = ref<'original' | 'english' | 'arabic'>('original');

// Plan Composable
const {
    startPlanJob,
    pausePlanJob,
    resumePlanJob,
    cancelPlanJob,
    planJobStatus,
    isAnalyzing,
} = useOrganizerPlan();

// Local Plan Items array for step 2 review & manual corrections
const localPlanItems = ref<PlanItem[]>([]);

// Modals
const showCorrectionModal = ref(false);
const activeEditItem = ref<PlanItem | null>(null);
const showBatchModal = ref(false);
const batchSelectedItems = ref<PlanItem[]>([]);
const showExecutionConfirmModal = ref(false);

// Execution mode selected at the end of Step 2
const executeMode = ref<'move' | 'copy'>('move');
const cleanupEmptyFolders = ref(true);

// Watch plan job completion from background worker
watch(
    () => planJobStatus.value.status,
    (newStatus) => {
        if (
            newStatus === 'completed' &&
            planJobStatus.value.plan_items.length > 0
        ) {
            localPlanItems.value = JSON.parse(
                JSON.stringify(planJobStatus.value.plan_items),
            );
            step.value = 2;
            const url = new URL(window.location.href);
            url.searchParams.set('step', '2');
            window.history.replaceState({}, '', url.toString());
            toast.success(t('organizer.dry_run_plan_generated_successfully'));
        }
    },
);

const handleStepNav = (e: Event) => {
    const detail = (e as CustomEvent<{ step?: 1 | 2 | 3 }>).detail;
    if (detail?.step) {
        step.value = detail.step;
    }
};

onMounted(async () => {
    const params = new URLSearchParams(window.location.search);
    const requestedStep = params.get('step');

    try {
        const data = await api.get<PlanJobStatus>(planStatusRoute());
        if (data.plan_items && data.plan_items.length > 0) {
            localPlanItems.value = data.plan_items;
            // Step 3 stays when a move is shown (running, paused or just finished).
            if (
                requestedStep === '2' ||
                (data.status === 'completed' && step.value !== 3)
            ) {
                step.value = 2;
            }
        }
    } catch {}

    window.addEventListener('cmh:navigate-step', handleStepNav);
    window.addEventListener('organizer:navigate-step', handleStepNav);
});

onUnmounted(() => {
    window.removeEventListener('cmh:navigate-step', handleStepNav);
    window.removeEventListener('organizer:navigate-step', handleStepNav);
});

const startDryRun = async () => {
    try {
        await startPlanJob({
            source_path: sourceFolder.value,
            target_root: targetRoot.value,
            movie_template: movieTemplate.value,
            series_template: seriesTemplate.value,
            source_mode: sourceMode.value,
            title_language: titleLanguage.value,
            fetch_episode_titles: fetchEpisodeTitles.value,
        });
    } catch {
        toast.error(t('organizer.failed_to_launch_plan_job'));
    }
};

const openEditModal = (item: PlanItem) => {
    activeEditItem.value = JSON.parse(JSON.stringify(item));
    showCorrectionModal.value = true;
};

const pinManualOverrideInCatalog = (item: PlanItem, primaryGenre: string) => {
    const filenameStem = item.filename
        ? item.filename.replace(/\.[^/.]+$/, '')
        : undefined;
    const yearNum =
        typeof item.year === 'number'
            ? item.year
            : typeof item.year === 'string' && /^\d{4}/.test(item.year)
              ? Number(item.year.slice(0, 4))
              : undefined;

    void api
        .post(pinCatalogRoute(), {
            media_type: item.type,
            title: item.clean_title,
            release_year: yearNum,
            primary_genre: primaryGenre,
            genres: item.genres ?? [primaryGenre],
            collection_name: item.collection_name ?? undefined,
            tmdb_id: item.tmdb_id ?? undefined,
            imdb_id: item.imdb_id ?? undefined,
            filename_stem: filenameStem,
        })
        .catch(() => {});
};

const handleApplyCorrection = (updatedItem: PlanItem) => {
    const idx = localPlanItems.value.findIndex(
        (i) => i.source_path === updatedItem.source_path,
    );
    if (idx !== -1) {
        localPlanItems.value[idx] = updatedItem;
        if (updatedItem.genre) {
            pinManualOverrideInCatalog(updatedItem, updatedItem.genre);
        }
        toast.success(t('organizer.correction_applied'));
    }
    showCorrectionModal.value = false;
};

const rebuildDestinationForGenre = (
    item: PlanItem,
    newGenre: string,
): string => {
    const root = (targetRoot.value || 'H:/Entertainment')
        .replace(/\\/g, '/')
        .replace(/\/+$/, '');
    const ext = item.filename.split('.').pop() || 'mkv';
    const sanitize = (v: string) => v.replace(/[<>:"/\\|?*]/g, '').trim();
    const sTitle = sanitize(item.clean_title || 'Unknown');
    const sYear = item.year ? sanitize(String(item.year)) : '';
    const sColl = item.collection_name ? sanitize(item.collection_name) : '';
    const sGenre = sanitize(newGenre);
    const sRes = sanitize(item.resolution || '1080p');
    const typeDir = item.type === 'series' ? 'TV Shows' : 'Movies';

    let path = (
        item.type === 'series' ? seriesTemplate.value : movieTemplate.value
    )
        .replace(/{Type}/g, typeDir)
        .replace(/{Title}/g, sTitle)
        .replace(/{CleanResolution}/g, sRes)
        .replace(/{Resolution}/g, sRes)
        .replace(/{ext}/g, ext);

    path = sColl
        ? path.replace(/{Collection}/g, sColl)
        : path
              .replace(/\/Collections\/{Collection}/g, '')
              .replace(/Collections\/{Collection}\//g, '')
              .replace(/\/{Collection}/g, '')
              .replace(/{Collection}\//g, '')
              .replace(/{Collection}/g, '');

    path = sGenre
        ? path.replace(/{Genre}/g, sGenre)
        : path
              .replace(/\/{Genre}/g, '')
              .replace(/{Genre}\//g, '')
              .replace(/{Genre}/g, '');

    path = sYear
        ? path.replace(/{Year}/g, sYear)
        : path
              .replace(/\s*\({Year}\)/g, '')
              .replace(/\({Year}\)/g, '')
              .replace(/{Year}/g, '');

    path = path
        .replace(/\/+/g, '/')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\[\s*\]/g, '')
        .replace(/\(\s*\)/g, '')
        .replace(/\s+\./g, '.');

    return `${root}/${path}`.replace(/\/+/g, '/');
};

const handleQuickGenreChange = (item: PlanItem, newGenre: string) => {
    const idx = localPlanItems.value.findIndex(
        (i) => i.source_path === item.source_path,
    );
    if (idx === -1) return;

    const current = localPlanItems.value[idx];
    const original =
        current.original_item || JSON.parse(JSON.stringify(current));
    const newDest = rebuildDestinationForGenre(current, newGenre);
    const destDir = newDest.substring(0, newDest.lastIndexOf('/'));
    const fullName = newDest.substring(newDest.lastIndexOf('/') + 1);
    const destBase =
        fullName.substring(0, fullName.lastIndexOf('.')) || fullName;

    const updatedSubs = (current.subtitles ?? []).map((sub) => {
        const lang = sub.language || 'und';
        const suffix = ['ar', 'en', 'fr', 'es', 'de'].includes(lang)
            ? `.${lang}`
            : '';
        const subExt = sub.destination?.split('.').pop() || 'srt';
        return {
            ...sub,
            destination: `${destDir}/${destBase}${suffix}.${subExt}`,
        };
    });

    const updated: PlanItem = {
        ...current,
        original_item: original,
        is_manually_edited: true,
        genre: newGenre,
        classification_source: 'pinned_manual',
        classification_confidence: 'high',
        needs_review: newGenre === 'Uncategorized',
        destination_path: newDest,
        subtitles: updatedSubs,
        status: 'ready',
        selected: true,
    };

    localPlanItems.value[idx] = updated;
    if (newGenre !== 'Uncategorized') {
        pinManualOverrideInCatalog(updated, newGenre);
    }
    toast.success(t('organizer.correction_applied'));
};

const handleLoadAuditPlan = (auditItems: PlanItem[]) => {
    if (!auditItems || auditItems.length === 0) return;
    localPlanItems.value = JSON.parse(JSON.stringify(auditItems));
    step.value = 2;
};

const handleResetItem = (item: PlanItem) => {
    const idx = localPlanItems.value.findIndex(
        (i) => i.source_path === item.source_path,
    );
    if (idx !== -1 && item.original_item) {
        localPlanItems.value[idx] = JSON.parse(
            JSON.stringify(item.original_item),
        );
        toast.info(t('organizer.item_reset_to_original_plan'));
    }
};

const openBatchModal = (items: PlanItem[]) => {
    batchSelectedItems.value = items;
    showBatchModal.value = true;
};

const handleApplyBatchCorrection = (updates: Partial<PlanItem>) => {
    for (const selected of batchSelectedItems.value) {
        const idx = localPlanItems.value.findIndex(
            (i) => i.source_path === selected.source_path,
        );
        if (idx !== -1) {
            localPlanItems.value[idx] = {
                ...localPlanItems.value[idx],
                ...updates,
                is_manually_edited: true,
            };
        }
    }
    toast.success(t('organizer.batch_corrections_applied'));
    showBatchModal.value = false;
};

// Execution Engine (Chunked Batch Runner)
const openExecutionConfirmation = () => {
    showExecutionConfirmModal.value = true;
};

const confirmAndExecutePlan = async () => {
    showExecutionConfirmModal.value = false;
    step.value = 3;

    const approvedItems = localPlanItems.value.filter(
        (i) => i.status === 'ready' || i.selected !== false,
    );
    await startExecution(
        approvedItems.length > 0 ? approvedItems : localPlanItems.value,
        executeMode.value,
        cleanupEmptyFolders.value,
        conflictStrategy.value,
    );
};

const resetWorkflow = () => {
    step.value = 1;
    localPlanItems.value = [];
    resetExecution();
};
</script>

<template>
    <div>
        <Head :title="t('organizer.smart_disk_organizer')" />

        <div class="space-y-8 pb-12">
            <!-- PageBanner Header with Step Navigator -->
            <PageBanner
                :icon="HardDrive"
                :title="t('organizer.title')"
                :description="
                    t('organizer.standardize_folder_hierarchy_rename')
                "
                :badge="t('organizer.storage_studio_badge')"
            >
                <template #actions>
                    <!-- Step Navigator Indicator -->
                    <div
                        class="cf-glass border-border/80 flex items-center gap-1.5 rounded-2xl border p-1.5"
                    >
                        <button
                            type="button"
                            @click="step = 1"
                            :disabled="step === 3"
                            class="flex min-h-9 cursor-pointer items-center gap-2 rounded-xl px-3.5 py-1.5 text-xs font-bold transition active:scale-95"
                            :class="
                                step === 1
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                        >
                            <span
                                class="text-2xs flex h-5 w-5 items-center justify-center rounded-full bg-black/20 tabular-nums"
                                >1</span
                            >
                            <span>{{ t('organizer.configure') }}</span>
                        </button>
                        <button
                            type="button"
                            @click="step = 2"
                            :disabled="
                                step === 1 ||
                                step === 3 ||
                                localPlanItems.length === 0
                            "
                            class="flex min-h-9 cursor-pointer items-center gap-2 rounded-xl px-3.5 py-1.5 text-xs font-bold transition active:scale-95"
                            :class="
                                step === 2
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40'
                            "
                        >
                            <span
                                class="text-2xs flex h-5 w-5 items-center justify-center rounded-full bg-black/20 tabular-nums"
                                >2</span
                            >
                            <span>{{ t('organizer.review_plan') }}</span>
                        </button>
                        <button
                            type="button"
                            @click="step = 3"
                            :disabled="step !== 3"
                            class="flex min-h-9 cursor-pointer items-center gap-2 rounded-xl px-3.5 py-1.5 text-xs font-bold transition active:scale-95"
                            :class="
                                step === 3
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40'
                            "
                        >
                            <span
                                class="text-2xs flex h-5 w-5 items-center justify-center rounded-full bg-black/20 tabular-nums"
                                >3</span
                            >
                            <span>{{ t('organizer.execute') }}</span>
                        </button>
                    </div>
                </template>
            </PageBanner>

            <!-- Step 1: Configuration -->
            <OrganizerConfigStep
                v-if="step === 1"
                v-model:source-mode="sourceMode"
                v-model:source-folder="sourceFolder"
                v-model:target-root="targetRoot"
                v-model:selected-strategy-id="selectedStrategyId"
                v-model:movie-template="movieTemplate"
                v-model:series-template="seriesTemplate"
                v-model:conflict-strategy="conflictStrategy"
                v-model:title-language="titleLanguage"
                :strategies="strategies"
                :omit-episode-title="omitEpisodeTitle"
                :fetch-episode-titles="fetchEpisodeTitles"
                :watcher="props.watcherStatus"
                :is-generating-plan="isAnalyzing"
                :plan-job-status="planJobStatus"
                @toggle-omit-episode-title="
                    omitEpisodeTitle = !omitEpisodeTitle
                "
                @toggle-fetch-episode-titles="
                    fetchEpisodeTitles = !fetchEpisodeTitles
                "
                @start-dry-run="startDryRun"
                @pause-plan="pausePlanJob"
                @resume-plan="resumePlanJob"
                @cancel-plan="cancelPlanJob"
                @load-audit-plan="handleLoadAuditPlan"
            />

            <!-- Step 2: Dry Run Review & Manual Corrections -->
            <OrganizerDryRunStep
                v-else-if="step === 2"
                :plan-items="localPlanItems"
                @back="step = 1"
                @execute="openExecutionConfirmation"
                @edit-item="openEditModal"
                @reset-item="handleResetItem"
                @batch-edit="openBatchModal"
                @quick-genre-change="handleQuickGenreChange"
            />

            <!-- Step 3: Execution Progress & Real-Time Logs -->
            <OrganizerExecutionStep
                v-else-if="step === 3"
                :library-scan="libraryScan"
                :auto-scan="autoScanLibrary"
                @update:auto-scan="setAutoScanLibrary"
                @scan-library="scanOrganizedIntoLibrary"
                :status="executionStatus"
                :progress-percent="executionProgressPercent"
                :total-files="executionTotalItems"
                :processed-count="processedCount"
                :current-file="currentExecutionFile"
                :current-action="currentExecutionAction"
                :logs="executionLogs"
                @pause="pauseExecution"
                @resume="resumeExecution"
                @cancel="cancelExecution"
                @reset="resetWorkflow"
            />
        </div>

        <!-- Modals -->
        <OrganizerItemCorrectionModal
            v-if="showCorrectionModal"
            :is-open="showCorrectionModal"
            :item="activeEditItem"
            :target-root="targetRoot"
            :movie-template="movieTemplate"
            :series-template="seriesTemplate"
            @close="showCorrectionModal = false"
            @save="handleApplyCorrection"
        />

        <OrganizerBatchCorrectionModal
            v-if="showBatchModal"
            :is-open="showBatchModal"
            :selected-items="batchSelectedItems"
            :target-root="targetRoot"
            :movie-template="movieTemplate"
            :series-template="seriesTemplate"
            @close="showBatchModal = false"
            @apply="handleApplyBatchCorrection"
        />

        <!-- Step 2 Execution Confirmation Modal (Move vs Copy selection at the end) -->
        <ConfirmModal
            :show="showExecutionConfirmModal"
            size="md"
            :title="t('organizer.confirm_title')"
            :message="t('organizer.confirm_desc')"
            :confirm-text="t('organizer.confirm_btn')"
            :cancel-text="t('organizer.cancel')"
            type="info"
            @confirm="confirmAndExecutePlan"
            @close="showExecutionConfirmModal = false"
        >
            <div class="mt-4 space-y-5 text-xs">
                <!-- Summary info -->
                <div
                    class="cf-glass border-border/80 space-y-2 rounded-2xl border p-4"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground font-semibold">{{
                            t('organizer.approved_files')
                        }}</span>
                        <span
                            class="text-foreground font-mono font-bold tabular-nums"
                            >{{
                                localPlanItems.filter(
                                    (i) => i.status === 'ready',
                                ).length
                            }}
                            {{ t('common.files') }}</span
                        >
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground font-semibold">{{
                            t('organizer.target_root')
                        }}</span>
                        <span
                            class="text-primary max-w-[240px] truncate font-mono font-bold"
                            :title="targetRoot"
                            >{{ targetRoot }}</span
                        >
                    </div>
                </div>

                <!-- Action selection: Move vs Copy -->
                <div class="space-y-2">
                    <label
                        class="text-muted-foreground block text-xs font-bold tracking-wider uppercase"
                    >
                        {{ t('organizer.action_mode') }}
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div
                            @click="executeMode = 'move'"
                            class="flex cursor-pointer flex-col gap-1.5 rounded-2xl border p-3.5 transition"
                            :class="
                                executeMode === 'move'
                                    ? 'border-primary bg-primary/15 text-primary ring-primary/40 shadow-md ring-1'
                                    : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/35 hover:text-foreground'
                            "
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-black">{{
                                    t('organizer.move')
                                }}</span>
                                <Check
                                    v-if="executeMode === 'move'"
                                    class="text-primary h-4 w-4"
                                />
                            </div>
                            <p
                                class="text-muted-foreground text-2xs leading-relaxed"
                            >
                                {{ t('organizer.mode_move_desc') }}
                            </p>
                        </div>

                        <div
                            @click="executeMode = 'copy'"
                            class="flex cursor-pointer flex-col gap-1.5 rounded-2xl border p-3.5 transition"
                            :class="
                                executeMode === 'copy'
                                    ? 'border-primary bg-primary/15 text-primary ring-primary/40 shadow-md ring-1'
                                    : 'cf-glass border-border/70 text-muted-foreground hover:border-primary/35 hover:text-foreground'
                            "
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-black">{{
                                    t('organizer.copy')
                                }}</span>
                                <Check
                                    v-if="executeMode === 'copy'"
                                    class="text-primary h-4 w-4"
                                />
                            </div>
                            <p
                                class="text-muted-foreground text-2xs leading-relaxed"
                            >
                                {{ t('organizer.mode_copy_desc') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Clean empty folders option -->
                <div
                    v-if="executeMode === 'move'"
                    class="cf-glass border-border/70 rounded-xl border p-3"
                >
                    <label
                        class="text-foreground flex cursor-pointer items-center gap-2 select-none"
                    >
                        <input
                            type="checkbox"
                            v-model="cleanupEmptyFolders"
                            class="border-border bg-card text-primary cursor-pointer rounded"
                        />
                        <span class="text-xs font-bold">{{
                            t('organizer.clean_empty_folders')
                        }}</span>
                    </label>
                </div>
            </div>
        </ConfirmModal>
    </div>
</template>
