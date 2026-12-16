<script setup lang="ts">
import { computed, ref } from 'vue';
import BaseModal from '@/components/common/BaseModal.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import DataTableCard from '@/components/common/DataTableCard.vue';
import SubtitleHealthAction from '@/components/subtitles/SubtitleHealthAction.vue';
import SubtitleHealthStatusBadge from '@/components/subtitles/SubtitleHealthStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useSubtitleJob } from '@/composables/useSubtitleJob';
import { useToast } from '@/composables/useToast';
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';
import { api, isHttpError } from '@/lib/http';
import { browseDirectory } from '@/actions/App/Http/Controllers/DiskOrganizerController';
import {
    reprobeEmbedded as reprobeEmbeddedRoute,
    verifyEngine as verifyEngineRoute,
} from '@/routes/api/subtitles';
import {
    ArrowUp,
    Folder,
    HardDrive,
    Loader2,
    Pause,
    Play,
    Search,
    ShieldCheck,
    Wrench,
    X,
} from '@lucide/vue';

interface HealthItemRow {
    original_path: string;
    file_name: string;
    is_valid: boolean;
    cue_count: number;
    file_size: number;
    issues: string[];
    detected_language: string;
    language_name: string;
    language_name_ar?: string;
    flag: string;
    confidence?: number;
    action: string;
    target_filename: string | null;
}

interface DirectoryEntry {
    name: string;
    path: string;
    is_drive?: boolean;
}

interface BrowseDirectoryResponse {
    current_path: string | null;
    parent_path: string | null;
    drives: DirectoryEntry[];
    shortcuts: DirectoryEntry[];
    directories: DirectoryEntry[];
}

const emit = defineEmits<{
    (e: 'repaired'): void;
}>();

const { t } = useI18n();
const toast = useToast();
const {
    subtitleStatus,
    isSubtitleRunning,
    isSubtitlePaused,
    startHealthJob,
    pauseHealthJob,
    resumeHealthJob,
    cancelHealthJob,
} = useSubtitleJob();

const dryRun = ref(true);
const deleteInvalid = ref(true);
const autoRename = ref(true);
const deduplicate = ref(true);
const pruneOrphans = ref(true);
const repairEmbedded = ref(true);
const targetPath = ref('');

const filterQuery = ref('');
const statusFilter = ref<'all' | 'issues' | 'invalid' | 'renamed' | 'standard'>(
    'issues',
);
const currentPage = ref(1);
const perPage = ref(20);

const isVerifying = ref(false);
const isRunningQuickRepair = ref(false);
const isBrowserOpen = ref(false);
const isLoadingDir = ref(false);
const dirListing = ref<BrowseDirectoryResponse | null>(null);

const openFolderBrowser = async (path?: string | null) => {
    isBrowserOpen.value = true;
    isLoadingDir.value = true;
    try {
        dirListing.value = await api.get<BrowseDirectoryResponse>(
            browseDirectory(),
            { query: path ? { path } : undefined },
        );
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        isLoadingDir.value = false;
    }
};

const selectBrowsedFolder = () => {
    if (dirListing.value?.current_path) {
        targetPath.value = dirListing.value.current_path;
    }
    isBrowserOpen.value = false;
};

const runHealthCheck = async (simulateDryRun?: boolean) => {
    const isDry = simulateDryRun !== undefined ? simulateDryRun : dryRun.value;
    dryRun.value = isDry;
    await startHealthJob({
        dry_run: isDry,
        delete_invalid: deleteInvalid.value,
        auto_rename: autoRename.value,
        deduplicate: deduplicate.value,
        prune_orphans: pruneOrphans.value,
        repair_embedded: repairEmbedded.value,
        target_path: targetPath.value.trim() || null,
    });
};

const runQuickDbRepair = async () => {
    isRunningQuickRepair.value = true;
    try {
        const res = await api.post<{
            report: {
                orphans_pruned: number;
                db_codes_normalized: number;
                embedded_tracks_updated: number;
            };
        }>(reprobeEmbeddedRoute(), {
            dry_run: false,
            prune_orphans: true,
        });
        toast.success(
            t('subtitles_view.quick_repair_done', {
                orphans: res.report.orphans_pruned,
                codes: res.report.db_codes_normalized,
                embedded: res.report.embedded_tracks_updated,
            }),
        );
        emit('repaired');
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isRunningQuickRepair.value = false;
    }
};

const verifyProviders = async () => {
    isVerifying.value = true;
    try {
        await api.post(verifyEngineRoute());
        toast.success(t('subtitles.providers_live_active'));
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        isVerifying.value = false;
    }
};

const filteredItems = computed(() => {
    const raw = (subtitleStatus.value.items || []) as HealthItemRow[];
    const q = filterQuery.value.trim().toLowerCase();

    return raw.filter((item) => {
        if (
            statusFilter.value === 'issues' &&
            item.action === 'already_standard'
        ) {
            return false;
        }
        if (statusFilter.value === 'invalid' && item.is_valid) {
            return false;
        }
        if (
            statusFilter.value === 'renamed' &&
            ![
                'renamed',
                'would_rename',
                'deduplicated',
                'deduplicated_replaced',
            ].includes(item.action)
        ) {
            return false;
        }
        if (
            statusFilter.value === 'standard' &&
            item.action !== 'already_standard'
        ) {
            return false;
        }

        if (q !== '') {
            return (
                item.file_name.toLowerCase().includes(q) ||
                item.language_name.toLowerCase().includes(q) ||
                item.detected_language.toLowerCase().includes(q)
            );
        }

        return true;
    });
});

const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredItems.value.slice(start, start + perPage.value);
});
</script>

<template>
    <div class="space-y-5">
        <!-- Controls & Options -->
        <div class="cf-glass border-border/70 space-y-4 rounded-3xl border p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1">
                    <h2 class="text-base font-extrabold">
                        {{
                            t(
                                'subtitles.automated_subtitle_health_and_normalizer',
                            )
                        }}
                    </h2>
                    <p class="text-muted-foreground max-w-2xl text-xs">
                        {{
                            t(
                                'subtitles.inspects_all_subtitle_files_across_film',
                            )
                        }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="isVerifying"
                        @click="verifyProviders"
                    >
                        <ShieldCheck class="me-1.5 h-3.5 w-3.5" />
                        {{ t('settings_view.test_connection') }}
                    </Button>
                    <Button
                        size="sm"
                        variant="secondary"
                        :disabled="isRunningQuickRepair"
                        @click="runQuickDbRepair"
                    >
                        <Loader2
                            v-if="isRunningQuickRepair"
                            class="me-1.5 h-3.5 w-3.5 animate-spin"
                        />
                        <Wrench v-else class="me-1.5 h-3.5 w-3.5" />
                        {{ t('subtitles_view.quick_db_repair') }}
                    </Button>
                </div>
            </div>

            <!-- Repair Checkboxes -->
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="dryRun" type="checkbox" />
                    <span>{{ t('subtitles.dry_run_preview_only') }}</span>
                </label>
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="deleteInvalid" type="checkbox" />
                    <span>{{
                        t('subtitles.delete_corrupt_and_stub_files')
                    }}</span>
                </label>
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="autoRename" type="checkbox" />
                    <span>{{
                        t('subtitles.standardize_language_extension')
                    }}</span>
                </label>
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="deduplicate" type="checkbox" />
                    <span>{{ t('subtitles_view.option_deduplicate') }}</span>
                </label>
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="pruneOrphans" type="checkbox" />
                    <span>{{ t('subtitles_view.option_prune_orphans') }}</span>
                </label>
                <label
                    class="border-border/60 bg-card/50 flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold"
                >
                    <input v-model="repairEmbedded" type="checkbox" />
                    <span>{{
                        t('subtitles_view.option_repair_embedded')
                    }}</span>
                </label>
            </div>

            <!-- Folder Input + Browse + Start Actions -->
            <div class="flex flex-wrap items-end gap-2.5">
                <div class="min-w-60 flex-1 space-y-1">
                    <label
                        class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >
                        {{
                            t(
                                'subtitles.specific_target_folder_optional_leave_blank',
                            )
                        }}
                    </label>
                    <div class="flex gap-2">
                        <input
                            v-model="targetPath"
                            type="text"
                            :placeholder="
                                t('subtitles.target_folder_placeholder')
                            "
                            class="border-border/70 bg-background/80 flex-1 rounded-xl border px-3 py-2 font-mono text-xs"
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            @click="openFolderBrowser(targetPath || null)"
                        >
                            <Folder class="me-1.5 h-3.5 w-3.5" />
                            {{ t('subtitles_view.browse_folder') }}
                        </Button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        :disabled="isSubtitleRunning"
                        @click="runHealthCheck(true)"
                    >
                        <Search class="me-1.5 h-4 w-4" />
                        {{ t('subtitles.run_preview_scan_dry_run') }}
                    </Button>
                    <Button
                        :disabled="isSubtitleRunning"
                        @click="runHealthCheck(false)"
                    >
                        <Play class="me-1.5 h-4 w-4" />
                        {{ t('subtitles.execute_health_clean_and_rename') }}
                    </Button>
                </div>
            </div>

            <!-- Live Progress Bar when running -->
            <div
                v-if="isSubtitleRunning || isSubtitlePaused"
                class="border-primary/30 bg-primary/10 space-y-2 rounded-2xl border p-3.5"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs font-bold">
                        {{ subtitleStatus.current_action }} ({{
                            subtitleStatus.processed_count
                        }}/{{ subtitleStatus.total_files }})
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            v-if="!isSubtitlePaused"
                            size="sm"
                            variant="outline"
                            @click="pauseHealthJob"
                        >
                            <Pause class="me-1 h-3.5 w-3.5" />
                            {{ t('subtitles_view.pause') }}
                        </Button>
                        <Button
                            v-else
                            size="sm"
                            variant="secondary"
                            @click="resumeHealthJob"
                        >
                            <Play class="me-1 h-3.5 w-3.5" />
                            {{ t('subtitles_view.resume') }}
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            @click="cancelHealthJob"
                        >
                            <X class="me-1 h-3.5 w-3.5" />
                            {{ t('common.cancel') }}
                        </Button>
                    </div>
                </div>
                <div class="bg-background/60 h-2 overflow-hidden rounded-full">
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{
                            width: `${subtitleStatus.progress_percent}%`,
                        }"
                    />
                </div>
            </div>
        </div>

        <!-- Summary KPI Strip -->
        <div
            v-if="subtitleStatus.total_files > 0"
            class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6"
        >
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles.valid_subtitles') }}
                </div>
                <div class="text-success-400 text-xl font-black">
                    {{ subtitleStatus.summary.valid_count }}
                </div>
            </div>
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles.corrupt_stubs') }}
                </div>
                <div class="text-destructive text-xl font-black">
                    {{ subtitleStatus.summary.invalid_count }}
                </div>
            </div>
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles.renamed_standard_2') }}
                </div>
                <div class="text-primary text-xl font-black">
                    {{ subtitleStatus.summary.renamed_count }}
                </div>
            </div>
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles_view.deduplicated_label') }}
                </div>
                <div class="text-warning-400 text-xl font-black">
                    {{ subtitleStatus.summary.deduplicated_count ?? 0 }}
                </div>
            </div>
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles_view.orphans_pruned_label') }}
                </div>
                <div class="text-xl font-black">
                    {{ subtitleStatus.summary.orphans_pruned ?? 0 }}
                </div>
            </div>
            <div class="cf-glass border-border/70 rounded-2xl border p-3.5">
                <div class="text-muted-foreground text-[11px] font-bold">
                    {{ t('subtitles_view.embedded_repaired_label') }}
                </div>
                <div class="text-accent-400 text-xl font-black">
                    {{ subtitleStatus.summary.embedded_repaired ?? 0 }}
                </div>
            </div>
        </div>

        <!-- Audit Items Filter + Table -->
        <div v-if="subtitleStatus.items.length > 0" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <Button
                        v-for="f in [
                            'issues',
                            'all',
                            'invalid',
                            'renamed',
                            'standard',
                        ] as const"
                        :key="f"
                        size="sm"
                        :variant="statusFilter === f ? 'default' : 'outline'"
                        @click="
                            statusFilter = f;
                            currentPage = 1;
                        "
                    >
                        {{
                            f === 'issues'
                                ? t('subtitles_view.filter_issues_first')
                                : f === 'all'
                                  ? t('subtitles.checker_filter_all')
                                  : f === 'invalid'
                                    ? t('subtitles.checker_filter_invalid')
                                    : f === 'renamed'
                                      ? t('subtitles.checker_filter_renamed')
                                      : t('subtitles.checker_filter_standard')
                        }}
                    </Button>
                </div>

                <input
                    v-model="filterQuery"
                    type="text"
                    :placeholder="t('subtitles.filter_files_or_language')"
                    class="border-border/70 bg-background/80 w-60 rounded-xl border px-3 py-1.5 text-xs"
                />
            </div>

            <DataTableCard view-mode="table">
                <template #table>
                    <div
                        class="cf-glass border-border/70 overflow-x-auto rounded-2xl border"
                    >
                        <table class="w-full text-start text-xs">
                            <thead class="border-border/70 border-b">
                                <tr class="text-muted-foreground">
                                    <th class="px-4 py-3 text-start">
                                        {{ t('subtitles.file_name') }}
                                    </th>
                                    <th class="px-4 py-3 text-start">
                                        {{ t('subtitles.detected_language') }}
                                    </th>
                                    <th class="px-4 py-3 text-start">
                                        {{ t('subtitles.cues') }}
                                    </th>
                                    <th class="px-4 py-3 text-start">
                                        {{ t('subtitles.all_status') }}
                                    </th>
                                    <th class="px-4 py-3 text-start">
                                        {{ t('subtitles.action_target_name') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in paginatedItems"
                                    :key="item.original_path"
                                    class="border-border/50 border-b last:border-b-0"
                                >
                                    <td class="max-w-72 px-4 py-2.5">
                                        <div class="truncate font-semibold">
                                            {{ item.file_name }}
                                        </div>
                                        <div
                                            class="text-muted-foreground text-[11px]"
                                        >
                                            {{ formatBytes(item.file_size) }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span>{{ item.flag }}</span>
                                        <span class="ms-1.5 font-semibold">{{
                                            item.language_name
                                        }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 font-mono">
                                        {{ item.cue_count }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <SubtitleHealthStatusBadge
                                            :is-valid="item.is_valid"
                                        />
                                    </td>
                                    <td class="max-w-72 px-4 py-2.5">
                                        <SubtitleHealthAction
                                            :action="item.action"
                                            :target-filename="
                                                item.target_filename
                                            "
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <template #cards>
                    <div
                        v-for="item in paginatedItems"
                        :key="item.original_path"
                        class="cf-glass border-border/70 space-y-2 rounded-2xl border p-3.5 text-xs"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-bold">{{
                                item.file_name
                            }}</span>
                            <SubtitleHealthStatusBadge
                                :is-valid="item.is_valid"
                            />
                        </div>
                        <div class="text-muted-foreground flex justify-between">
                            <span
                                >{{ item.flag }} {{ item.language_name }}</span
                            >
                            <span>{{
                                t('subtitles.cue_count', {
                                    count: item.cue_count,
                                })
                            }}</span>
                        </div>
                        <SubtitleHealthAction
                            :action="item.action"
                            :target-filename="item.target_filename"
                        />
                    </div>
                </template>
            </DataTableCard>

            <ClientPagination
                v-model:current-page="currentPage"
                v-model:per-page="perPage"
                :total-items="filteredItems.length"
                :per-page-options="[15, 20, 50]"
            />
        </div>

        <!-- Server Folder Browser Modal -->
        <BaseModal
            :open="isBrowserOpen"
            :title="t('subtitles_view.browse_folder')"
            :icon="Folder"
            max-width="xl"
            @close="isBrowserOpen = false"
        >
            <div class="space-y-4">
                <div
                    v-if="isLoadingDir"
                    class="flex items-center justify-center py-8 text-xs"
                >
                    <Loader2 class="me-2 h-4 w-4 animate-spin" />
                    {{ t('common.loading') }}
                </div>

                <template v-else-if="dirListing">
                    <div class="flex items-center justify-between gap-2">
                        <div
                            class="border-border/70 bg-background/70 flex-1 truncate rounded-xl border px-3 py-2 font-mono text-xs"
                        >
                            {{
                                dirListing.current_path ||
                                t('subtitles_view.root_drives')
                            }}
                        </div>
                        <Button
                            v-if="dirListing.parent_path !== null"
                            size="sm"
                            variant="outline"
                            @click="openFolderBrowser(dirListing.parent_path)"
                        >
                            <ArrowUp class="me-1 h-3.5 w-3.5" />
                            {{ t('subtitles_view.parent_dir') }}
                        </Button>
                    </div>

                    <div
                        v-if="!dirListing.current_path"
                        class="grid grid-cols-1 gap-2 sm:grid-cols-2"
                    >
                        <button
                            v-for="drive in [
                                ...dirListing.drives,
                                ...dirListing.shortcuts,
                            ]"
                            :key="drive.path"
                            type="button"
                            class="border-border/60 bg-card/50 hover:border-primary/50 flex items-center gap-2 rounded-xl border px-3 py-2.5 text-start text-xs font-semibold transition"
                            @click="openFolderBrowser(drive.path)"
                        >
                            <HardDrive
                                v-if="drive.is_drive"
                                class="text-primary h-4 w-4 shrink-0"
                            />
                            <Folder
                                v-else
                                class="text-primary h-4 w-4 shrink-0"
                            />
                            <span class="truncate">{{ drive.name }}</span>
                        </button>
                    </div>

                    <div
                        v-else
                        class="border-border/60 max-h-72 space-y-1 overflow-y-auto rounded-xl border p-2"
                    >
                        <button
                            v-for="subDir in dirListing.directories"
                            :key="subDir.path"
                            type="button"
                            class="hover:bg-primary/10 flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start text-xs transition"
                            @click="openFolderBrowser(subDir.path)"
                        >
                            <Folder class="text-primary h-4 w-4 shrink-0" />
                            <span class="truncate font-medium">{{
                                subDir.name
                            }}</span>
                        </button>
                    </div>

                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            @click="isBrowserOpen = false"
                        >
                            {{ t('common.cancel') }}
                        </Button>
                        <Button
                            size="sm"
                            :disabled="!dirListing.current_path"
                            @click="selectBrowsedFolder"
                        >
                            {{ t('subtitles_view.select_current_folder') }}
                        </Button>
                    </div>
                </template>
            </div>
        </BaseModal>
    </div>
</template>
