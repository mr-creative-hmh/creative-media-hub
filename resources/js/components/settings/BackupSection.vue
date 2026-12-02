<script setup lang="ts">
import { ref } from 'vue';
import {
    Save,
    CheckCircle2,
    Database,
    RefreshCw,
    DownloadCloud,
    AlertTriangle,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import BackupSectionPicker from '@/components/settings/BackupSectionPicker.vue';
import BackupRestoreUploadCard from '@/components/settings/BackupRestoreUploadCard.vue';
import BackupSnapshotList from '@/components/settings/BackupSnapshotList.vue';
import { availableSections } from '@/components/settings/backupSections';
import type {
    BackupSnapshot,
    DatabaseStats,
    RestoreMode,
} from '@/components/settings/types';
import { api, isHttpError } from '@/lib/http';
import { exportMethod as exportBackup } from '@/routes/api/database/backup';
import {
    list as listBackups,
    create as createBackup,
    deleteMethod as deleteBackup,
} from '@/routes/api/database/backups';
import {
    upload as restoreUpload,
    local as restoreLocal,
} from '@/routes/api/database/restore';

interface RestoredCounts {
    media_items?: number;
    series?: number;
    subtitles?: number;
}

interface RestoreResponse {
    success: boolean;
    message?: string;
    restored_counts?: RestoredCounts;
}

const props = defineProps<{
    initialBackups?: BackupSnapshot[];
    databaseStats?: DatabaseStats;
}>();

const { t, isRTL } = useI18n();

// ==========================================
// Database Backup & Disaster Recovery State
// ==========================================
const localBackups = ref<BackupSnapshot[]>(props.initialBackups || []);
const isCreatingBackup = ref(false);
const isRestoring = ref(false);
const backupSuccessMessage = ref<string | null>(null);
const backupErrorMessage = ref<string | null>(null);
const restoreMode = ref<RestoreMode>('overwrite');
const selectedFile = ref<File | null>(null);

const selectedSections = ref<string[]>([
    'movies',
    'series',
    'subtitles',
    'settings',
    'watch_history',
]);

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

const triggerConfirmAction = async () => {
    if (confirmModal.value.action) {
        await confirmModal.value.action();
    }
};

const fetchBackupsList = async () => {
    try {
        const data = await api.get<{ backups?: BackupSnapshot[] }>(
            listBackups(),
        );
        localBackups.value = data.backups || [];
    } catch (e) {
        console.error('Failed to fetch backups:', e);
    }
};

const downloadDatabaseBackup = () => {
    window.location.href = exportBackup.url();
};

const createServerSnapshot = async () => {
    isCreatingBackup.value = true;
    backupSuccessMessage.value = null;
    backupErrorMessage.value = null;

    try {
        const data = await api.post<{
            success: boolean;
            name?: string;
            message?: string;
        }>(createBackup(), { format: 'both' });

        if (data.success) {
            backupSuccessMessage.value = t('settings_view.snapshot_created', {
                name: data.name ?? '',
            });
            await fetchBackupsList();
            setTimeout(() => {
                backupSuccessMessage.value = null;
            }, 6000);
        } else {
            backupErrorMessage.value =
                data.message || t('settings_view.backup_failed');
        }
    } catch (e) {
        backupErrorMessage.value = isHttpError(e)
            ? (e.data?.message ?? t('settings_view.backup_failed'))
            : (e as Error)?.message || t('settings_view.backup_error');
    } finally {
        isCreatingBackup.value = false;
    }
};

/** Localised, comma-separated labels of the currently selected restore sections. */
const selectedSectionLabels = (): string =>
    selectedSections.value
        .map((id) => {
            const s = availableSections.find((sec) => sec.id === id);
            return isRTL.value ? s?.labelAr : s?.labelEn;
        })
        .join(', ');

/** Summary such as " (12 movies, 3 series)" built from the restore response counts. */
const restoredDetails = (counts?: RestoredCounts): string => {
    if (!counts) {
        return '';
    }
    const parts: string[] = [];
    if (counts.media_items !== undefined) {
        parts.push(
            t('settings_view.restored_movies', { count: counts.media_items }),
        );
    }
    if (counts.series !== undefined) {
        parts.push(
            t('settings_view.restored_series', { count: counts.series }),
        );
    }
    if (counts.subtitles !== undefined) {
        parts.push(
            t('settings_view.restored_subtitles', { count: counts.subtitles }),
        );
    }

    return parts.length > 0 ? ` (${parts.join(', ')})` : '';
};

const promptRestoreUpload = () => {
    if (!selectedFile.value) {
        return;
    }
    if (selectedSections.value.length === 0) {
        backupErrorMessage.value = t('settings_view.select_section_required');
        return;
    }

    const sectionLabels = selectedSectionLabels();

    confirmModal.value = {
        show: true,
        title: t('settings_view.restore_upload_title'),
        message: t('settings_view.restore_upload_message', {
            sections: sectionLabels,
            file: selectedFile.value.name,
            mode:
                restoreMode.value === 'overwrite'
                    ? t('settings_view.restore_upload_mode_overwrite')
                    : t('settings_view.restore_upload_mode_merge'),
        }),
        confirmText: t('settings_view.restore_upload_confirm'),
        type: 'warning',
        action: async () => {
            confirmModal.value.show = false;
            await executeRestoreUpload();
        },
    };
};

const executeRestoreUpload = async () => {
    if (!selectedFile.value || selectedSections.value.length === 0) {
        return;
    }
    isRestoring.value = true;
    backupSuccessMessage.value = null;
    backupErrorMessage.value = null;

    try {
        const formData = new FormData();
        formData.append('backup_file', selectedFile.value);
        formData.append('mode', restoreMode.value);
        selectedSections.value.forEach((sec) =>
            formData.append('sections[]', sec),
        );

        const data = await api.post<RestoreResponse>(restoreUpload(), formData);

        if (data.success) {
            backupSuccessMessage.value =
                t('settings_view.restore_upload_success') +
                restoredDetails(data.restored_counts);
            selectedFile.value = null;
            await fetchBackupsList();
            setTimeout(() => {
                backupSuccessMessage.value = null;
            }, 10000);
        } else {
            backupErrorMessage.value =
                data.message || t('settings_view.restore_failed');
        }
    } catch (e) {
        backupErrorMessage.value = isHttpError(e)
            ? (e.data?.message ?? t('settings_view.restore_failed'))
            : (e as Error)?.message || t('settings_view.restore_db_error');
    } finally {
        isRestoring.value = false;
    }
};

const promptRestoreLocal = (backup: BackupSnapshot) => {
    if (selectedSections.value.length === 0) {
        backupErrorMessage.value = t('settings_view.select_section_required');
        return;
    }

    const sectionLabels = selectedSectionLabels();

    confirmModal.value = {
        show: true,
        title: t('settings_view.restore_local_title'),
        message: t('settings_view.restore_local_message', {
            sections: sectionLabels,
            file: backup.filename,
            mode:
                restoreMode.value === 'overwrite'
                    ? t('settings_view.restore_local_mode_overwrite')
                    : t('settings_view.restore_local_mode_merge'),
        }),
        confirmText: t('settings_view.restore_local_confirm'),
        type: 'warning',
        action: async () => {
            confirmModal.value.show = false;
            await executeRestoreLocal(backup.filename);
        },
    };
};

const executeRestoreLocal = async (filename: string) => {
    if (selectedSections.value.length === 0) {
        return;
    }
    isRestoring.value = true;
    backupSuccessMessage.value = null;
    backupErrorMessage.value = null;

    try {
        const data = await api.post<RestoreResponse>(restoreLocal(), {
            filename,
            mode: restoreMode.value,
            sections: selectedSections.value,
        });

        if (data.success) {
            backupSuccessMessage.value =
                t('settings_view.restore_local_success', { file: filename }) +
                restoredDetails(data.restored_counts);
            await fetchBackupsList();
            setTimeout(() => {
                backupSuccessMessage.value = null;
            }, 10000);
        } else {
            backupErrorMessage.value =
                data.message || t('settings_view.restore_failed');
        }
    } catch (e) {
        backupErrorMessage.value = isHttpError(e)
            ? (e.data?.message ?? t('settings_view.restore_failed'))
            : (e as Error)?.message ||
              t('settings_view.restore_snapshot_error');
    } finally {
        isRestoring.value = false;
    }
};

const promptDeleteBackup = (backup: BackupSnapshot) => {
    confirmModal.value = {
        show: true,
        title: t('settings_view.delete_backup_title'),
        message: t('settings_view.delete_backup_message', {
            file: backup.filename,
        }),
        confirmText: t('settings_view.delete_backup_confirm'),
        type: 'danger',
        action: async () => {
            confirmModal.value.show = false;
            try {
                await api.delete(
                    deleteBackup(encodeURIComponent(backup.filename)),
                );
                await fetchBackupsList();
            } catch (e) {
                console.error('Delete backup error:', e);
            }
        },
    };
};
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div
            class="border-border/70 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
        >
            <div class="flex items-center gap-3">
                <div
                    class="border-primary/30 bg-primary/10 text-primary flex size-10 items-center justify-center rounded-2xl border"
                >
                    <Database class="size-5" />
                </div>
                <div>
                    <h3
                        class="text-foreground flex items-center gap-2 text-base font-bold"
                    >
                        <span>{{ t('settings_view.backup_title') }}</span>
                        <span
                            class="border-primary/30 bg-primary/15 text-primary rounded-full border px-2 py-0.5 text-[11px] font-black uppercase"
                        >
                            {{ t('settings_view.backup_badge') }}
                        </span>
                    </h3>
                    <p class="text-muted-foreground mt-0.5 text-xs">
                        {{ t('settings_view.backup_description') }}
                    </p>
                </div>
            </div>

            <!-- Quick Top Actions -->
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="downloadDatabaseBackup"
                    class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-black shadow-lg transition hover:brightness-105"
                    :title="t('settings_view.download_backup_hint')"
                >
                    <DownloadCloud class="size-4" />
                    <span>{{ t('settings_view.download_backup') }}</span>
                </button>

                <button
                    type="button"
                    @click="createServerSnapshot"
                    :disabled="isCreatingBackup"
                    class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold transition disabled:opacity-50"
                    :title="t('settings_view.save_snapshot_hint')"
                >
                    <RefreshCw
                        v-if="isCreatingBackup"
                        class="text-primary size-4 animate-spin"
                    />
                    <Save v-else class="text-primary size-4" />
                    <span>{{
                        isCreatingBackup
                            ? t('settings_view.saving')
                            : t('settings_view.save_snapshot')
                    }}</span>
                </button>
            </div>
        </div>

        <!-- Database Metrics Bar -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-3.5 tabular-nums"
            >
                <span
                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >{{ t('settings_view.stat_movies') }}</span
                >
                <div class="text-foreground mt-1 font-mono text-xl font-black">
                    {{ databaseStats?.media_items || 0 }}
                </div>
            </div>
            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-3.5 tabular-nums"
            >
                <span
                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >{{ t('settings_view.stat_series') }}</span
                >
                <div class="text-primary mt-1 font-mono text-xl font-black">
                    {{ databaseStats?.series || 0 }}
                    <span class="text-muted-foreground text-xs font-normal"
                        >({{ databaseStats?.episodes || 0 }} ep)</span
                    >
                </div>
            </div>
            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-3.5 tabular-nums"
            >
                <span
                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >{{ t('settings_view.stat_subtitles') }}</span
                >
                <div class="text-foreground mt-1 font-mono text-xl font-black">
                    {{ databaseStats?.subtitles || 0 }}
                </div>
            </div>
            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-3.5 tabular-nums"
            >
                <span
                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >{{ t('settings_view.stat_snapshots') }}</span
                >
                <div class="text-success-400 mt-1 font-mono text-xl font-black">
                    {{ localBackups.length }}
                </div>
            </div>
        </div>

        <!-- Alerts -->
        <div
            v-if="backupSuccessMessage"
            class="border-success-500/30 bg-success-500/15 text-success-300 flex items-center justify-between rounded-2xl border p-3.5 text-xs font-bold"
        >
            <div class="flex items-center gap-2">
                <CheckCircle2 class="text-success-400 size-4 shrink-0" />
                <span>{{ backupSuccessMessage }}</span>
            </div>
            <button
                type="button"
                @click="backupSuccessMessage = null"
                class="text-success-400 hover:text-success-200 cursor-pointer"
            >
                ✕
            </button>
        </div>

        <div
            v-if="backupErrorMessage"
            class="border-destructive/30 bg-destructive/15 text-destructive flex items-center justify-between rounded-2xl border p-3.5 text-xs font-bold"
        >
            <div class="flex items-center gap-2">
                <AlertTriangle class="size-4 shrink-0" />
                <span>{{ backupErrorMessage }}</span>
            </div>
            <button
                type="button"
                @click="backupErrorMessage = null"
                class="cursor-pointer opacity-80 hover:opacity-100"
            >
                ✕
            </button>
        </div>

        <!-- Selective Restore Configuration Panel -->
        <BackupSectionPicker
            v-model:selected-sections="selectedSections"
            v-model:restore-mode="restoreMode"
            :database-stats="databaseStats"
        />

        <!-- 2 Main Cards: Upload Restore & Snapshots List -->
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <!-- Card 1: Restore from File -->
            <BackupRestoreUploadCard
                v-model:selected-file="selectedFile"
                v-model:restore-mode="restoreMode"
                :is-restoring="isRestoring"
                :selected-sections="selectedSections"
                @restore="promptRestoreUpload"
            />

            <!-- Card 2: Local Server Snapshots List -->
            <BackupSnapshotList
                :backups="localBackups"
                :is-restoring="isRestoring"
                :selected-sections="selectedSections"
                @refresh="fetchBackupsList"
                @restore="promptRestoreLocal"
                @delete="promptDeleteBackup"
            />
        </div>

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
    </div>
</template>
