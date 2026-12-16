<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { api, isHttpError } from '@/lib/http';
import { history as organizerHistoryRoute } from '@/routes/api/organizer';
import { undo as undoRunRoute } from '@/routes/api/organizer/runs';
import {
    Play,
    Pause,
    StopCircle,
    RefreshCw,
    LibraryBig,
    RotateCcw,
    History,
} from '@lucide/vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { Button } from '@/components/ui/button';
import OrganizerLogViewer, {
    type OrganizerLogItem,
} from '@/components/organizer/OrganizerLogViewer.vue';

interface RunHistorySummary {
    run_id: string;
    created_at: string;
    mode: string;
    conflict_strategy: string;
    status: string;
    undone_at: string | null;
    items_count: number;
    folder_migrations_count: number;
    sample_titles: string[];
}

const props = defineProps<{
    status: 'idle' | 'running' | 'paused' | 'completed' | 'cancelled' | 'error';
    progressPercent: number;
    totalFiles: number;
    processedCount: number;
    currentFile: string | null;
    currentAction: string | null;
    logs: OrganizerLogItem[];
    /** State of the "add organized files to the library" scan for this run. */
    libraryScan: 'idle' | 'starting' | 'started' | 'failed';
}>();

/** Scan the organized files automatically when the run completes (remembered per browser). */
const autoScan = defineModel<boolean>('autoScan', { default: true });

const emit = defineEmits<{
    (e: 'pause'): void;
    (e: 'resume'): void;
    (e: 'cancel'): void;
    (e: 'reset'): void;
    (e: 'scan-library'): void;
}>();

const { t } = useI18n();
const toast = useToast();

const isCompleted = computed(() => props.status === 'completed');
const isPaused = computed(() => props.status === 'paused');
const isRunning = computed(() => props.status === 'running');

const runHistory = ref<RunHistorySummary[]>([]);
const undoingRunId = ref<string | null>(null);

const loadRunHistory = async () => {
    try {
        const res = await api.get<{
            success: boolean;
            runs: RunHistorySummary[];
        }>(organizerHistoryRoute());
        runHistory.value = res.runs ?? [];
    } catch {}
};

onMounted(() => {
    void loadRunHistory();
});

watch(isCompleted, (done) => {
    if (done) {
        void loadRunHistory();
    }
});

const handleUndoRun = async (runId: string) => {
    undoingRunId.value = runId;
    try {
        const res = await api.post<{
            success: boolean;
            restored_files: number;
            restored_subtitles: number;
            restored_folders: number;
        }>(undoRunRoute(runId));
        toast.success(
            t('organizer.undo_success_toast', {
                files: res.restored_files,
                folders: res.restored_folders,
            }),
        );
        await loadRunHistory();
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('organizer.undo_failed'));
    } finally {
        undoingRunId.value = null;
    }
};
</script>

<template>
    <div class="mx-auto max-w-4xl space-y-6">
        <!-- Progress Overview Card -->
        <div
            class="cf-glass-elevated border-border/80 space-y-6 rounded-3xl border p-8 shadow-2xl backdrop-blur-2xl"
        >
            <!-- Header & Status Badge -->
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-foreground text-xl font-extrabold">
                        {{
                            isCompleted
                                ? t(
                                      'organizer.organization_completed_successfully',
                                  )
                                : t('organizer.executing_file_operations')
                        }}
                    </h2>
                    <p class="text-muted-foreground mt-1 text-xs">
                        {{
                            isCompleted
                                ? t(
                                      'organizer.all_approved_items_have_been_placed',
                                  )
                                : t(
                                      'organizer.applying_disk_changes_and_updating',
                                  )
                        }}
                    </p>
                </div>

                <!-- Status Pill -->
                <div
                    class="flex items-center gap-1.5 rounded-xl border px-3.5 py-1.5 text-xs font-bold tracking-wider uppercase"
                    :class="{
                        'border-primary/40 bg-primary/20 text-primary':
                            isRunning,
                        'border-warning-500/40 bg-warning-500/20 text-warning-300':
                            isPaused,
                        'border-success-500/40 bg-success-500/20 text-success-300':
                            isCompleted,
                        'border-destructive/40 bg-destructive/20 text-destructive':
                            props.status === 'error' ||
                            props.status === 'cancelled',
                    }"
                >
                    <span
                        class="h-2 w-2 animate-pulse rounded-full bg-current"
                    />
                    {{ props.status }}
                </div>
            </div>

            <!-- Big Progress Bar -->
            <div class="space-y-2">
                <div
                    class="flex items-center justify-between font-mono text-xs font-bold tabular-nums"
                >
                    <span class="text-muted-foreground">
                        {{ processedCount }} / {{ totalFiles }}
                        {{ t('common.files') }}
                    </span>
                    <span class="text-primary text-sm font-black"
                        >{{ Math.round(progressPercent) }}%</span
                    >
                </div>
                <div
                    class="bg-muted/50 relative h-3 w-full overflow-hidden rounded-full"
                >
                    <div
                        class="h-full rounded-full transition-all duration-300 ease-out"
                        :class="isCompleted ? 'bg-success-400' : 'bg-primary'"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
            </div>

            <!-- Current File Activity -->
            <div
                v-if="currentFile && !isCompleted"
                class="cf-glass border-border/70 space-y-1 rounded-2xl border p-3.5 font-mono text-xs"
            >
                <div
                    class="text-muted-foreground text-2xs tracking-wider uppercase"
                >
                    {{ currentAction || 'Processing' }}
                </div>
                <div
                    class="text-foreground truncate font-semibold"
                    :title="currentFile"
                >
                    {{ currentFile }}
                </div>
            </div>

            <!-- Add organized files to the library -->
            <div
                class="border-border/70 flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-3.5"
            >
                <label
                    class="text-muted-foreground flex cursor-pointer items-center gap-2 text-xs font-semibold"
                >
                    <input
                        v-model="autoScan"
                        type="checkbox"
                        class="accent-primary size-4"
                    />
                    {{ t('organizer.auto_scan_when_done') }}
                </label>

                <ActionButton
                    v-if="isCompleted"
                    variant="outline"
                    class="text-primary hover:text-primary"
                    :icon="LibraryBig"
                    :loading="libraryScan === 'starting'"
                    :disabled="libraryScan === 'started'"
                    :label="
                        libraryScan === 'started'
                            ? t('organizer.library_scan_started')
                            : t('organizer.add_organized_files_to_library')
                    "
                    @click="emit('scan-library')"
                />
            </div>

            <!-- Control Buttons -->
            <div class="flex items-center justify-between pt-2">
                <Button
                    v-if="isCompleted"
                    variant="gradient"
                    size="lg"
                    @click="emit('reset')"
                >
                    <RefreshCw />
                    {{ t('organizer.start_new_organizer_task') }}
                </Button>

                <div v-else class="flex items-center gap-3">
                    <Button
                        v-if="isRunning"
                        variant="outline"
                        @click="emit('pause')"
                    >
                        <Pause />
                        {{ t('common.pause') }}
                    </Button>
                    <Button v-else-if="isPaused" @click="emit('resume')">
                        <Play />
                        {{ t('common.resume') }}
                    </Button>
                    <Button variant="destructive" @click="emit('cancel')">
                        <StopCircle />
                        {{ t('organizer.cancel') }}
                    </Button>
                </div>
            </div>
        </div>

        <!-- Real-Time Log Viewer -->
        <OrganizerLogViewer :logs="logs" />

        <!-- Recent Runs & 1-Click Undo Journal -->
        <div
            v-if="runHistory.length > 0"
            class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 backdrop-blur-xl"
        >
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <History class="text-primary size-4" />
                    <h3 class="text-foreground text-sm font-extrabold">
                        {{ t('organizer.recent_runs_title') }}
                    </h3>
                </div>
                <span class="text-muted-foreground text-xs">
                    {{ t('organizer.recent_runs_desc') }}
                </span>
            </div>

            <div class="divide-border/50 divide-y">
                <div
                    v-for="run in runHistory"
                    :key="run.run_id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3 text-xs"
                >
                    <div class="min-w-0 space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-foreground font-mono font-bold">
                                {{ run.run_id }}
                            </span>
                            <span
                                class="border-border/70 bg-muted/40 text-muted-foreground text-2xs rounded border px-1.5 py-0.5 font-bold uppercase"
                            >
                                {{ run.mode }} / {{ run.conflict_strategy }}
                            </span>
                            <span
                                class="text-2xs rounded border px-1.5 py-0.5 font-bold"
                                :class="
                                    run.status === 'undone'
                                        ? 'border-warning-500/30 bg-warning-500/15 text-warning-300'
                                        : 'border-success-500/30 bg-success-500/15 text-success-300'
                                "
                            >
                                {{
                                    run.status === 'undone'
                                        ? t('organizer.run_undone')
                                        : t('organizer.run_completed')
                                }}
                            </span>
                        </div>
                        <div class="text-muted-foreground truncate">
                            {{ run.items_count }} {{ t('common.files') }}
                            <span v-if="run.folder_migrations_count > 0">
                                &bull; {{ run.folder_migrations_count }}
                                {{ t('organizer.folder_evolutions_label') }}
                            </span>
                            <span v-if="run.sample_titles.length > 0">
                                &mdash; {{ run.sample_titles.join(', ') }}
                            </span>
                        </div>
                    </div>

                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="
                            run.status === 'undone' ||
                            undoingRunId === run.run_id
                        "
                        @click="handleUndoRun(run.run_id)"
                    >
                        <RotateCcw class="size-3.5" />
                        {{
                            run.status === 'undone'
                                ? t('organizer.run_undone')
                                : t('organizer.undo_run_btn')
                        }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
