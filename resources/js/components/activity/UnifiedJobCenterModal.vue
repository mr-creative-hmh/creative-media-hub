<script setup lang="ts">
import { ref, computed, watch, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import { useActivityCenter } from '@/composables/useActivityCenter';
import { useScanner } from '@/composables/useScanner';
import { useOrganizerPlan } from '@/composables/useOrganizerPlan';
import { useOrganizerExecution } from '@/composables/useOrganizerExecution';
import { useSubtitleJob } from '@/composables/useSubtitleJob';
import { useSegmentDetectionJob } from '@/composables/useSegmentDetectionJob';
import { useI18n } from '@/i18n/useI18n';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { DialogTitle } from '@/components/ui/dialog';
import { index as downloadsRoute } from '@/routes/downloads';
import { index as segmentsRoute } from '@/routes/segments';
import {
    Activity,
    ScanLine,
    FolderSync,
    ShieldCheck,
    Play,
    Pause,
    XCircle,
    Terminal,
    CheckCircle2,
    Check,
    ArrowUpRight,
    Copy,
    Download,
    SkipForward,
} from '@lucide/vue';

const {
    isActivityCenterOpen,
    activeTab,
    activeJobsCount,
    activeDownloadsCount,
    isAnyJobRunning,
    isAnyRunning,
    isAnyPaused,
    closeActivityCenter,
    pauseAll,
    resumeAll,
} = useActivityCenter();

const {
    scanStatus,
    isScanning,
    isPaused: isScanPaused,
    startFullScan,
    pauseScan,
    resumeScan,
    cancelScan,
} = useScanner();

const {
    planJobStatus,
    isAnalyzing,
    isPaused: isOrgPaused,
    pausePlanJob,
    resumePlanJob,
    cancelPlanJob,
} = useOrganizerPlan();

const {
    subtitleStatus,
    isSubtitleRunning,
    isSubtitlePaused,
    pauseHealthJob,
    resumeHealthJob,
    cancelHealthJob,
} = useSubtitleJob();

const {
    detection: segmentDetection,
    runState: segmentRunState,
    isSegmentRunning,
    isSegmentPaused,
    remainingSeasons,
    segmentPercent,
    refreshSegmentJob,
    startSegmentJob,
    pauseSegmentJob,
} = useSegmentDetectionJob();

/** running · pausing · paused · done · not started, for the tab and the status tile. */
const segmentStateLabel = computed(() => {
    if (segmentRunState.value === 'running') return t('jobs.segments_running');
    if (segmentRunState.value === 'stopping') return t('jobs.segments_pausing');
    if (isSegmentPaused.value) return t('jobs.paused');
    if (segmentDetection.value && remainingSeasons.value === 0)
        return t('jobs.segments_done');
    return t('jobs.idle');
});

/** "Al Zind · S1 · 21/30" while a season is being checked. */
const segmentCurrentStep = computed(() => {
    const run = segmentDetection.value?.run;
    if (!run || run.season_number === null) return null;

    return t('analytics.health_detect_current', {
        series: (isRTL.value ? run.series_ar : run.series) ?? '',
        season: run.season_number,
        episode: run.episode,
        episodes: run.episodes,
    });
});

const {
    executionStatus: moveStatus,
    totalItems: moveTotal,
    processedCount: moveProcessed,
    currentFile: moveCurrentFile,
    currentAction: moveCurrentAction,
    logs: moveLogs,
    progressPercent: moveProgressPercent,
    isMoving,
    isMovePaused,
    pause: pauseMove,
    resume: resumeMove,
    cancel: cancelMove,
} = useOrganizerExecution();

/** The organizer tab shows the file move whenever one exists and no plan is being built. */
const showMove = computed(
    () =>
        moveStatus.value !== 'idle' && !isAnalyzing.value && !isOrgPaused.value,
);
const organizerTabStatus = computed(() =>
    showMove.value ? moveStatus.value : planJobStatus.value.status,
);
const organizerTabPercent = computed(() =>
    showMove.value
        ? Math.round(moveProgressPercent.value)
        : planJobStatus.value.progress_percent,
);
const isOrganizerTabRunning = computed(
    () => isAnalyzing.value || isMoving.value,
);
const isOrganizerTabPaused = computed(
    () => isOrgPaused.value || isMovePaused.value,
);
const fileName = (path: string): string => path.split(/[\\/]/).pop() || path;

const { t, isRTL } = useI18n();

// Terminal filtering
const terminalFilter = ref<'all' | 'success' | 'info' | 'error'>('all');
const copiedLogs = ref(false);

const confirmModal = ref<{
    show: boolean;
    title: string;
    message: string;
    confirmText: string;
    type: 'danger' | 'warning' | 'info';
    action: () => Promise<void> | void;
}>({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'danger',
    action: () => {},
});

interface JobLogLine {
    time?: string;
    level?: string;
    message?: string;
}

// Logs for active engine
const activeLogs = computed(() => {
    let logs: JobLogLine[] = [];
    if (activeTab.value === 'scanner') {
        logs = scanStatus.value.logs || [];
    } else if (activeTab.value === 'organizer') {
        logs = showMove.value ? moveLogs.value : planJobStatus.value.logs || [];
    } else if (activeTab.value === 'subtitles') {
        logs = subtitleStatus.value.logs || [];
    } else if (activeTab.value === 'segments') {
        logs = segmentDetection.value?.run.logs || [];
    }

    if (terminalFilter.value === 'all') return logs;
    return logs.filter((l) => l.level === terminalFilter.value);
});

// The run's log and totals load when its tab is shown; while it runs they refresh on their own.
watch(
    [isActivityCenterOpen, activeTab],
    ([open, tab]) => {
        if (open && tab === 'segments') {
            void refreshSegmentJob();
        }
    },
    { immediate: true },
);

// Auto-scroll terminal when new logs arrive
watch(
    () => activeLogs.value.length,
    async () => {
        await nextTick();
        const term = document.getElementById('unified-terminal-feed');
        if (term) term.scrollTop = term.scrollHeight;
    },
);

// Copy logs to clipboard
const copyTerminalLogs = () => {
    const text = activeLogs.value
        .map((l) => `[${l.time}] [${l.level?.toUpperCase()}] ${l.message}`)
        .join('\n');
    navigator.clipboard.writeText(text);
    copiedLogs.value = true;
    setTimeout(() => {
        copiedLogs.value = false;
    }, 2000);
};

// Confirm Cancel Job
const handleCancelActiveJob = () => {
    const engineName =
        activeTab.value === 'scanner'
            ? t('jobs.virtual_scanner')
            : activeTab.value === 'organizer'
              ? t('jobs.disk_organizer')
              : t('jobs.subtitle_studio');

    confirmModal.value = {
        show: true,
        title: t('jobs.cancel_engine_operation', { engine: engineName }),
        message: t('jobs.cancel_engine_operation_confirm', {
            engine: engineName,
        }),
        confirmText: t('jobs.confirm_cancel'),
        type: 'danger',
        action: async () => {
            confirmModal.value.show = false;
            if (activeTab.value === 'scanner') {
                await cancelScan();
            } else if (activeTab.value === 'organizer') {
                await (showMove.value ? cancelMove() : cancelPlanJob());
            } else if (activeTab.value === 'subtitles') {
                await cancelHealthJob();
            }
        },
    };
};

const triggerConfirmAction = async () => {
    if (confirmModal.value.action) {
        await confirmModal.value.action();
    }
};

/**
 * Open an engine page from the Activity Center. When that page is already open (e.g. the
 * Organizer, which switches itself to the review step when a dry run completes), only close the
 * modal and switch the step: a full visit would re-create the page, re-fetch the plan and throw
 * away manual corrections made in the review step.
 */
const navigateToEnginePage = (path: string) => {
    closeActivityCenter();

    const target = new URL(path, window.location.origin);
    const step = Number(target.searchParams.get('step'));
    if (step) {
        window.dispatchEvent(
            new CustomEvent('cmh:navigate-step', { detail: { step } }),
        );
    }

    if (window.location.pathname === target.pathname) {
        return;
    }

    router.visit(path);
};
</script>

<template>
    <BaseModal
        :open="isActivityCenterOpen"
        :title="t('jobs.universal_job_and_activity_center')"
        size="2xl"
        body-class="relative flex min-h-0 flex-1 flex-col space-y-6 overflow-hidden px-5 py-4 sm:px-6"
        @close="closeActivityCenter"
    >
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div
                        class="border-primary/35 bg-primary/15 text-primary shadow-primary/10 flex h-10 w-10 items-center justify-center rounded-2xl border shadow-lg"
                    >
                        <Activity class="h-5 w-5 animate-pulse" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <DialogTitle
                                as="h2"
                                class="text-foreground text-base font-black tracking-wide sm:text-lg"
                            >
                                {{
                                    t('jobs.universal_job_and_activity_center')
                                }}
                            </DialogTitle>
                            <span
                                class="text-2xs flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 font-black tracking-wider whitespace-nowrap uppercase tabular-nums"
                                :class="
                                    isAnyRunning
                                        ? 'border-primary/40 bg-primary/20 text-primary animate-pulse border'
                                        : isAnyPaused
                                          ? 'border-warning-500/40 bg-warning-500/20 text-warning-300 border'
                                          : 'border-border bg-muted/50 text-muted-foreground border'
                                "
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="
                                        isAnyRunning
                                            ? 'bg-primary animate-ping'
                                            : isAnyPaused
                                              ? 'bg-warning-400'
                                              : 'bg-ink-muted'
                                    "
                                ></span>
                                {{
                                    isAnyRunning
                                        ? `${activeJobsCount} ${t('jobs.running')}`
                                        : isAnyPaused
                                          ? t('jobs.paused')
                                          : t('jobs.idle')
                                }}
                            </span>
                        </div>
                        <p class="text-muted-foreground mt-0.5 text-xs">
                            {{
                                t(
                                    'jobs.unified_live_streaming_pause_resume_controls',
                                )
                            }}
                        </p>
                    </div>
                </div>

                <!-- Header Actions -->
                <div class="flex items-center gap-2">
                    <button
                        v-if="isAnyJobRunning"
                        type="button"
                        @click="pauseAll"
                        class="border-warning-500/35 bg-warning-500/15 text-warning-300 hover:bg-warning-500/25 hidden cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition sm:flex"
                        :title="t('jobs.pause_all_active_jobs')"
                    >
                        <Pause class="h-3.5 w-3.5" />
                        <span>{{ t('jobs.pause_all') }}</span>
                    </button>
                    <button
                        v-else-if="isAnyPaused"
                        type="button"
                        @click="resumeAll"
                        class="border-primary/35 bg-primary/20 text-primary hover:bg-primary/30 hidden cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition sm:flex"
                        :title="t('jobs.resume_all_paused_jobs')"
                    >
                        <Play class="h-3.5 w-3.5 fill-current" />
                        <span>{{ t('jobs.resume_all') }}</span>
                    </button>
                </div>
            </div>
        </template>

        <!-- Background Ambient Glow -->
        <div
            class="ambient-glow bg-primary/15 pointer-events-none absolute -end-28 -top-28 h-96 w-96"
        ></div>
        <div
            class="ambient-glow bg-accent-500/10 pointer-events-none absolute -start-28 -bottom-28 h-96 w-96"
        ></div>

        <!-- Engine Selector Tabs -->
        <div
            class="relative z-10 grid shrink-0 grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3"
        >
            <!-- Tab 1: Virtual Scanner -->
            <button
                type="button"
                @click="activeTab = 'scanner'"
                class="group relative cursor-pointer overflow-hidden rounded-2xl border p-3 text-start transition sm:p-3.5"
                :class="
                    activeTab === 'scanner'
                        ? 'border-primary bg-primary/15 shadow-primary/10 ring-primary/30 shadow-lg ring-1'
                        : 'cf-glass border-border/70 hover:border-primary/35'
                "
            >
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <ScanLine
                            class="h-4 w-4 shrink-0 transition-transform group-hover:scale-110"
                            :class="
                                activeTab === 'scanner'
                                    ? 'text-primary'
                                    : 'text-muted-foreground'
                            "
                        />
                        <span
                            class="text-foreground truncate text-xs font-bold whitespace-nowrap lg:text-sm"
                        >
                            {{ t('jobs.virtual_scanner') }}
                        </span>
                    </div>
                    <span
                        class="h-2 w-2 shrink-0 rounded-full"
                        :class="
                            isScanning
                                ? 'bg-primary animate-ping'
                                : isScanPaused
                                  ? 'bg-warning-400'
                                  : 'bg-ink-faint'
                        "
                    ></span>
                </div>
                <div
                    class="flex items-center justify-between gap-2 font-mono text-xs whitespace-nowrap tabular-nums"
                >
                    <span
                        class="min-w-0 truncate"
                        :class="
                            isScanning
                                ? 'text-primary font-bold'
                                : isScanPaused
                                  ? 'text-warning-300 font-bold'
                                  : 'text-muted-foreground'
                        "
                    >
                        {{ scanStatus.status }}
                    </span>
                    <span class="text-foreground font-bold">
                        {{ scanStatus.progress_percent }}%
                    </span>
                </div>
            </button>

            <!-- Tab 2: Disk Organizer -->
            <button
                type="button"
                @click="activeTab = 'organizer'"
                class="group relative cursor-pointer overflow-hidden rounded-2xl border p-3 text-start transition sm:p-3.5"
                :class="
                    activeTab === 'organizer'
                        ? 'border-primary bg-primary/15 shadow-primary/10 ring-primary/30 shadow-lg ring-1'
                        : 'cf-glass border-border/70 hover:border-primary/35'
                "
            >
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <FolderSync
                            class="h-4 w-4 shrink-0 transition-transform group-hover:scale-110"
                            :class="
                                activeTab === 'organizer'
                                    ? 'text-primary'
                                    : 'text-muted-foreground'
                            "
                        />
                        <span
                            class="text-foreground truncate text-xs font-bold whitespace-nowrap lg:text-sm"
                        >
                            {{ t('jobs.disk_organizer') }}
                        </span>
                    </div>
                    <span
                        class="h-2 w-2 shrink-0 rounded-full"
                        :class="
                            isOrganizerTabRunning
                                ? 'bg-primary animate-ping'
                                : isOrganizerTabPaused
                                  ? 'bg-warning-400'
                                  : 'bg-ink-faint'
                        "
                    ></span>
                </div>
                <div
                    class="flex items-center justify-between gap-2 font-mono text-xs whitespace-nowrap tabular-nums"
                >
                    <span
                        class="min-w-0 truncate"
                        :class="
                            isOrganizerTabRunning
                                ? 'text-primary font-bold'
                                : isOrganizerTabPaused
                                  ? 'text-warning-300 font-bold'
                                  : 'text-muted-foreground'
                        "
                    >
                        <template v-if="showMove">
                            {{ t('jobs.moving_files') }} ·
                        </template>
                        {{ organizerTabStatus }}
                    </span>
                    <span class="text-foreground font-bold">
                        {{ organizerTabPercent }}%
                    </span>
                </div>
            </button>

            <!-- Tab 3: Subtitle Studio -->
            <button
                type="button"
                @click="activeTab = 'subtitles'"
                class="group relative cursor-pointer overflow-hidden rounded-2xl border p-3 text-start transition sm:p-3.5"
                :class="
                    activeTab === 'subtitles'
                        ? 'border-primary bg-primary/15 shadow-primary/10 ring-primary/30 shadow-lg ring-1'
                        : 'cf-glass border-border/70 hover:border-primary/35'
                "
            >
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <ShieldCheck
                            class="h-4 w-4 shrink-0 transition-transform group-hover:scale-110"
                            :class="
                                activeTab === 'subtitles'
                                    ? 'text-primary'
                                    : 'text-muted-foreground'
                            "
                        />
                        <span
                            class="text-foreground truncate text-xs font-bold whitespace-nowrap lg:text-sm"
                        >
                            {{ t('jobs.subtitle_studio') }}
                        </span>
                    </div>
                    <span
                        class="h-2 w-2 shrink-0 rounded-full"
                        :class="
                            isSubtitleRunning
                                ? 'bg-primary animate-ping'
                                : isSubtitlePaused
                                  ? 'bg-warning-400'
                                  : 'bg-ink-faint'
                        "
                    ></span>
                </div>
                <div
                    class="flex items-center justify-between gap-2 font-mono text-xs whitespace-nowrap tabular-nums"
                >
                    <span
                        class="min-w-0 truncate"
                        :class="
                            isSubtitleRunning
                                ? 'text-primary font-bold'
                                : isSubtitlePaused
                                  ? 'text-warning-300 font-bold'
                                  : 'text-muted-foreground'
                        "
                    >
                        {{ subtitleStatus.status }}
                    </span>
                    <span class="text-foreground font-bold">
                        {{ subtitleStatus.progress_percent }}%
                    </span>
                </div>
            </button>

            <!-- Tab 4: Intro & Credits detection -->
            <button
                type="button"
                @click="activeTab = 'segments'"
                class="group relative cursor-pointer overflow-hidden rounded-2xl border p-3 text-start transition sm:p-3.5"
                :class="
                    activeTab === 'segments'
                        ? 'border-primary bg-primary/15 shadow-primary/10 ring-primary/30 shadow-lg ring-1'
                        : 'cf-glass border-border/70 hover:border-primary/35'
                "
            >
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <SkipForward
                            class="h-4 w-4 shrink-0 transition-transform group-hover:scale-110"
                            :class="
                                activeTab === 'segments'
                                    ? 'text-primary'
                                    : 'text-muted-foreground'
                            "
                        />
                        <span
                            class="text-foreground truncate text-xs font-bold whitespace-nowrap lg:text-sm"
                        >
                            {{ t('jobs.intro_credits') }}
                        </span>
                    </div>
                    <span
                        class="h-2 w-2 shrink-0 rounded-full"
                        :class="
                            isSegmentRunning
                                ? 'bg-primary animate-ping'
                                : isSegmentPaused
                                  ? 'bg-warning-400'
                                  : 'bg-ink-faint'
                        "
                    ></span>
                </div>
                <div
                    class="flex items-center justify-between gap-2 font-mono text-xs whitespace-nowrap tabular-nums"
                >
                    <span
                        class="min-w-0 truncate"
                        :class="
                            isSegmentRunning
                                ? 'text-primary font-bold'
                                : isSegmentPaused
                                  ? 'text-warning-300 font-bold'
                                  : 'text-muted-foreground'
                        "
                    >
                        {{ segmentStateLabel }}
                    </span>
                    <span class="text-foreground font-bold">
                        {{ segmentPercent }}%
                    </span>
                </div>
            </button>
        </div>

        <!-- Active downloads (managed on the Downloader page) -->
        <button
            v-if="activeDownloadsCount > 0"
            type="button"
            @click="navigateToEnginePage(downloadsRoute.url())"
            class="cf-glass border-border/70 hover:border-primary/40 relative z-10 flex shrink-0 cursor-pointer items-center justify-between gap-3 rounded-2xl border px-4 py-2.5 text-start transition-colors"
        >
            <span class="flex items-center gap-2 text-xs font-bold">
                <Download class="text-primary h-4 w-4" />
                {{
                    t('jobs.active_downloads', {
                        count: activeDownloadsCount,
                    })
                }}
            </span>
            <span
                class="text-muted-foreground flex items-center gap-1 text-xs font-bold"
            >
                {{ t('jobs.downloader_page') }}
                <ArrowUpRight class="h-3 w-3" />
            </span>
        </button>

        <!-- Scrollable Content Area -->
        <div
            class="custom-scrollbar relative z-10 flex-1 space-y-4 overflow-y-auto pe-1"
        >
            <!-- ENGINE 1: VIRTUAL SCANNER PANEL -->
            <div v-if="activeTab === 'scanner'" class="space-y-4">
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.scan_state') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block text-xs font-black capitalize"
                            >{{ scanStatus.status }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.indexed_files') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ scanStatus.processed_files }} /
                            {{ scanStatus.total_files }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.completion') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ scanStatus.progress_percent }}%</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.current_stream') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block truncate font-mono text-xs font-bold"
                            :title="scanStatus.current_file || undefined"
                        >
                            {{
                                scanStatus.current_file
                                    ? scanStatus.current_file.split('/').pop()
                                    : '-'
                            }}
                        </span>
                    </div>
                </div>

                <div
                    class="border-border/70 bg-muted/50 h-2 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{
                            width: `${scanStatus.progress_percent || 0}%`,
                        }"
                    ></div>
                </div>
            </div>

            <!-- ENGINE 2a: ORGANIZER - MOVING FILES -->
            <div
                v-else-if="activeTab === 'organizer' && showMove"
                class="space-y-4"
            >
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.moving_files') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block text-xs font-black capitalize"
                            >{{ moveStatus }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.files_moved') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ moveProcessed }} / {{ moveTotal }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.completion') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ Math.round(moveProgressPercent) }}%</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.current_action') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block truncate font-mono text-xs font-bold"
                            :title="moveCurrentFile || undefined"
                        >
                            {{
                                moveCurrentFile
                                    ? fileName(moveCurrentFile)
                                    : moveCurrentAction || '-'
                            }}
                        </span>
                    </div>
                </div>

                <div
                    class="border-border/70 bg-muted/50 h-2 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary h-full transition-[width] duration-300"
                        :style="{ width: `${moveProgressPercent}%` }"
                    ></div>
                </div>
            </div>

            <!-- ENGINE 2: DISK ORGANIZER PANEL -->
            <div v-else-if="activeTab === 'organizer'" class="space-y-4">
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.plan_state') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block text-xs font-black capitalize"
                            >{{ planJobStatus.status }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.items_analyzed') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ planJobStatus.processed_count }} /
                            {{ planJobStatus.total_files }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.plan_progress') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ planJobStatus.progress_percent }}%</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.current_action') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block truncate font-mono text-xs font-bold"
                        >
                            {{
                                planJobStatus.current_action ||
                                (planJobStatus.current_file
                                    ? planJobStatus.current_file
                                          .split('/')
                                          .pop()
                                    : '-')
                            }}
                        </span>
                    </div>
                </div>

                <div
                    class="border-border/70 bg-muted/50 h-2 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{
                            width: `${planJobStatus.progress_percent || 0}%`,
                        }"
                    ></div>
                </div>
            </div>

            <!-- ENGINE 3: SUBTITLE STUDIO PANEL -->
            <div v-else-if="activeTab === 'subtitles'" class="space-y-4">
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('common.status') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block text-xs font-black capitalize"
                            >{{ subtitleStatus.status }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.scanned') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ subtitleStatus.processed_count }} /
                            {{ subtitleStatus.total_files }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.utf_8_fixed') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{
                                subtitleStatus.summary.encoding_fixed_count
                            }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.renamed') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ subtitleStatus.summary.renamed_count }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.deleted_bad') }}</span
                        >
                        <span
                            class="text-warning-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{
                                subtitleStatus.summary.deleted_count +
                                subtitleStatus.summary.invalid_count
                            }}</span
                        >
                    </div>
                </div>

                <div
                    class="border-border/70 bg-muted/50 h-2 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{
                            width: `${subtitleStatus.progress_percent || 0}%`,
                        }"
                    ></div>
                </div>
            </div>

            <div v-else-if="activeTab === 'segments'" class="space-y-4">
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('common.status') }}</span
                        >
                        <span
                            class="text-foreground mt-1 block text-xs font-black"
                            >{{ segmentStateLabel }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.segments_seasons_checked') }}</span
                        >
                        <span
                            class="text-primary mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ segmentDetection?.checked_seasons ?? 0 }} /
                            {{ segmentDetection?.total_seasons ?? 0 }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.segments_intros_found') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{ segmentDetection?.run.intros_found ?? 0 }}</span
                        >
                    </div>
                    <div
                        class="cf-glass border-border/70 rounded-2xl border p-3"
                    >
                        <span
                            class="text-muted-foreground text-2xs block font-bold uppercase"
                            >{{ t('jobs.segments_credits_found') }}</span
                        >
                        <span
                            class="text-success-400 mt-1 block font-mono text-xs font-black tabular-nums"
                            >{{
                                segmentDetection?.run.credits_found ?? 0
                            }}</span
                        >
                    </div>
                </div>

                <p
                    v-if="segmentCurrentStep"
                    class="text-foreground truncate text-xs font-bold"
                    dir="auto"
                >
                    {{ t('jobs.segments_now_checking') }}
                    <span class="text-primary">{{ segmentCurrentStep }}</span>
                </p>

                <div
                    class="border-border/70 bg-muted/50 h-2 w-full overflow-hidden rounded-full border"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{ width: `${segmentPercent}%` }"
                    ></div>
                </div>
            </div>

            <!-- Unified Live Terminal Output Feed -->
            <div
                class="border-border/70 space-y-2.5 rounded-2xl border bg-black/80 p-3.5 sm:p-4"
            >
                <div
                    class="border-border/60 flex items-center justify-between border-b pb-2"
                >
                    <div class="flex items-center gap-2">
                        <Terminal class="text-primary h-3.5 w-3.5" />
                        <span class="text-foreground text-xs font-bold">
                            {{
                                activeTab === 'scanner'
                                    ? t('jobs.live_virtual_scanner_stream')
                                    : activeTab === 'organizer'
                                      ? t('jobs.live_disk_organizer_stream')
                                      : activeTab === 'segments'
                                        ? t('jobs.live_segments_stream')
                                        : t('jobs.live_subtitle_audit_stream')
                            }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <!-- Copy Terminal Output -->
                        <button
                            type="button"
                            @click="copyTerminalLogs"
                            class="text-muted-foreground hover:text-foreground text-2xs flex cursor-pointer items-center gap-1 rounded-lg bg-white/5 px-2 py-0.5 font-bold transition hover:bg-white/10"
                            :title="t('jobs.copy_logs')"
                        >
                            <Check
                                v-if="copiedLogs"
                                class="text-success-400 h-3 w-3"
                            />
                            <Copy v-else class="h-3 w-3" />
                            <span>{{
                                copiedLogs ? t('jobs.copied') : t('jobs.copy')
                            }}</span>
                        </button>

                        <!-- Level Filters -->
                        <div class="text-2xs flex items-center gap-1">
                            <button
                                v-for="flt in [
                                    'all',
                                    'success',
                                    'info',
                                    'error',
                                ] as const"
                                :key="flt"
                                type="button"
                                @click="terminalFilter = flt"
                                class="cursor-pointer rounded-lg px-2 py-0.5 font-bold uppercase transition"
                                :class="
                                    terminalFilter === flt
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground bg-white/5'
                                "
                            >
                                {{ flt }}
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    id="unified-terminal-feed"
                    dir="ltr"
                    class="custom-scrollbar h-44 space-y-1.5 overflow-y-auto pe-2 font-mono text-xs tabular-nums sm:h-48"
                >
                    <div
                        v-for="(log, idx) in activeLogs"
                        :key="idx"
                        class="flex items-start gap-2 leading-relaxed"
                    >
                        <span class="text-ink-muted shrink-0 select-none"
                            >[{{ log.time }}]</span
                        >
                        <span
                            :class="{
                                'text-success-400': log.level === 'success',
                                'text-primary': log.level === 'info',
                                'text-warning-400': log.level === 'warning',
                                'text-destructive font-bold':
                                    log.level === 'error',
                            }"
                        >
                            {{ log.message }}
                        </span>
                    </div>
                    <div
                        v-if="activeLogs.length === 0"
                        class="text-muted-foreground py-8 text-center italic"
                    >
                        {{ t('jobs.waiting_for_telemetry_and_engine_stream') }}
                    </div>
                </div>
            </div>
        </div>

        <template #footer>
            <div
                class="flex w-full flex-wrap items-center justify-between gap-3"
            >
                <!-- Left Engine Actions (Pause/Resume/Cancel) -->
                <div class="flex items-center gap-2">
                    <!-- SCANNER CONTROLS -->
                    <template v-if="activeTab === 'scanner'">
                        <button
                            v-if="
                                scanStatus.status === 'idle' ||
                                scanStatus.status === 'completed' ||
                                scanStatus.status === 'cancelled'
                            "
                            type="button"
                            @click="() => startFullScan()"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold shadow-lg transition hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{ t('jobs.start_scan') }}</span>
                        </button>

                        <button
                            v-if="isScanning"
                            type="button"
                            @click="pauseScan"
                            class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition"
                        >
                            <Pause class="h-3.5 w-3.5" />
                            <span>{{ t('common.pause') }}</span>
                        </button>

                        <button
                            v-if="isScanPaused"
                            type="button"
                            @click="resumeScan"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{ t('common.resume') }}</span>
                        </button>
                    </template>

                    <!-- ORGANIZER CONTROLS: MOVING FILES -->
                    <template v-else-if="activeTab === 'organizer' && showMove">
                        <button
                            v-if="isMoving"
                            type="button"
                            @click="pauseMove"
                            class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition-colors"
                        >
                            <Pause class="h-3.5 w-3.5" />
                            <span>{{ t('common.pause') }}</span>
                        </button>

                        <button
                            v-if="isMovePaused"
                            type="button"
                            @click="resumeMove"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition-[filter] hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{ t('common.resume') }}</span>
                        </button>
                    </template>

                    <!-- ORGANIZER CONTROLS -->
                    <template v-else-if="activeTab === 'organizer'">
                        <button
                            v-if="isAnalyzing"
                            type="button"
                            @click="pausePlanJob"
                            class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition"
                        >
                            <Pause class="h-3.5 w-3.5" />
                            <span>{{ t('common.pause') }}</span>
                        </button>

                        <button
                            v-if="isOrgPaused"
                            type="button"
                            @click="resumePlanJob"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{ t('common.resume') }}</span>
                        </button>

                        <button
                            v-if="planJobStatus.status === 'completed'"
                            type="button"
                            @click="navigateToEnginePage('/organizer?step=2')"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-black shadow-lg transition hover:brightness-105"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            <span>{{ t('jobs.view_plan_in_organizer') }}</span>
                        </button>
                    </template>

                    <!-- SUBTITLES CONTROLS -->
                    <template v-else-if="activeTab === 'subtitles'">
                        <button
                            v-if="isSubtitleRunning"
                            type="button"
                            @click="pauseHealthJob"
                            class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition"
                        >
                            <Pause class="h-3.5 w-3.5" />
                            <span>{{ t('common.pause') }}</span>
                        </button>

                        <button
                            v-if="isSubtitlePaused"
                            type="button"
                            @click="resumeHealthJob"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{ t('common.resume') }}</span>
                        </button>
                    </template>

                    <!-- INTRO & CREDITS CONTROLS -->
                    <template v-else-if="activeTab === 'segments'">
                        <button
                            v-if="segmentRunState === 'running'"
                            type="button"
                            @click="pauseSegmentJob"
                            class="border-warning-500/35 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition"
                        >
                            <Pause class="h-3.5 w-3.5" />
                            <span>{{ t('common.pause') }}</span>
                        </button>

                        <button
                            v-else-if="
                                !isSegmentRunning && remainingSeasons > 0
                            "
                            type="button"
                            @click="startSegmentJob"
                            class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition hover:brightness-105"
                        >
                            <Play class="h-3.5 w-3.5 fill-current" />
                            <span>{{
                                isSegmentPaused
                                    ? t('common.resume')
                                    : t('jobs.segments_start')
                            }}</span>
                        </button>
                    </template>

                    <!-- Universal Cancel for active tab -->
                    <button
                        v-if="
                            (activeTab === 'scanner' &&
                                (isScanning || isScanPaused)) ||
                            (activeTab === 'organizer' &&
                                (isOrganizerTabRunning ||
                                    isOrganizerTabPaused)) ||
                            (activeTab === 'subtitles' &&
                                (isSubtitleRunning || isSubtitlePaused))
                        "
                        type="button"
                        @click="handleCancelActiveJob"
                        class="border-destructive/35 bg-destructive/15 text-destructive hover:bg-destructive/25 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition"
                    >
                        <XCircle class="h-3.5 w-3.5" />
                        <span>{{ t('common.cancel') }}</span>
                    </button>
                </div>

                <!-- Right Destination Navigation & Close -->
                <div class="flex items-center gap-2">
                    <button
                        v-if="activeTab === 'scanner'"
                        type="button"
                        @click="navigateToEnginePage('/scanner')"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition"
                    >
                        <span>{{ t('jobs.scanner_page') }}</span>
                        <ArrowUpRight class="h-3 w-3" />
                    </button>

                    <button
                        v-else-if="activeTab === 'organizer'"
                        type="button"
                        @click="navigateToEnginePage('/organizer')"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition"
                    >
                        <span>{{ t('jobs.organizer_page') }}</span>
                        <ArrowUpRight class="h-3 w-3" />
                    </button>

                    <button
                        v-else-if="activeTab === 'subtitles'"
                        type="button"
                        @click="navigateToEnginePage('/subtitles')"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition"
                    >
                        <span>{{ t('jobs.subtitle_studio') }}</span>
                        <ArrowUpRight class="h-3 w-3" />
                    </button>

                    <button
                        v-else-if="activeTab === 'segments'"
                        type="button"
                        @click="navigateToEnginePage(segmentsRoute.url())"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-bold whitespace-nowrap transition"
                    >
                        <span>{{ t('jobs.segments_page') }}</span>
                        <ArrowUpRight class="h-3 w-3" />
                    </button>

                    <button
                        type="button"
                        @click="closeActivityCenter"
                        class="cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground cursor-pointer rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition"
                    >
                        {{ t('jobs.minimize') }}
                    </button>
                </div>
            </div>
        </template>

        <!-- Global Action Confirmation Dialog -->
        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            :confirm-text="confirmModal.confirmText"
            :type="confirmModal.type"
            @confirm="triggerConfirmAction"
            @close="confirmModal.show = false"
        />
    </BaseModal>
</template>
