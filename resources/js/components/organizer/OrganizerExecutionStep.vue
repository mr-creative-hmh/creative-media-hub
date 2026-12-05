<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { Play, Pause, StopCircle, RefreshCw, LibraryBig } from '@lucide/vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { Button } from '@/components/ui/button';
import OrganizerLogViewer, {
    type OrganizerLogItem,
} from '@/components/organizer/OrganizerLogViewer.vue';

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

const isCompleted = computed(() => props.status === 'completed');
const isPaused = computed(() => props.status === 'paused');
const isRunning = computed(() => props.status === 'running');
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
    </div>
</template>
