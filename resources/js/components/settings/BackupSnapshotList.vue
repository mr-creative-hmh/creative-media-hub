<script setup lang="ts">
import {
    RefreshCw,
    Trash2,
    DownloadCloud,
    RotateCcw,
    Clock,
    Shield,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/i18n/useI18n';
import { download as downloadBackup } from '@/routes/api/database/backups';
import type { BackupSnapshot } from '@/components/settings/types';

defineProps<{
    backups: BackupSnapshot[];
    isRestoring: boolean;
    selectedSections: string[];
}>();

const emit = defineEmits<{
    (e: 'refresh'): void;
    (e: 'restore', backup: BackupSnapshot): void;
    (e: 'delete', backup: BackupSnapshot): void;
}>();

const { t } = useI18n();

/** Download URL for a stored snapshot (binary response, so a plain link). */
const backupDownloadUrl = (filename: string): string =>
    downloadBackup.url(encodeURIComponent(filename));
</script>

<template>
    <div
        class="border-border/80 bg-card/40 flex flex-col justify-between space-y-3 rounded-2xl border p-5"
    >
        <div class="space-y-2.5">
            <div class="flex items-center justify-between">
                <div
                    class="text-foreground flex items-center gap-2 text-sm font-bold"
                >
                    <Clock class="text-success-400 size-4" />
                    <span>{{ t('settings_view.snapshots_title') }}</span>
                </div>
                <button
                    type="button"
                    @click="emit('refresh')"
                    class="tap-area-y text-primary flex cursor-pointer items-center gap-1 text-xs font-bold hover:underline"
                >
                    <RefreshCw class="size-3" />
                    <span>{{ t('settings_view.refresh_list') }}</span>
                </button>
            </div>

            <p class="text-muted-foreground text-xs leading-relaxed">
                {{ t('settings_view.snapshots_description') }}
            </p>

            <!-- Backups Table / Scrollable List -->
            <div
                class="custom-scrollbar max-h-56 space-y-2 overflow-y-auto pe-1"
            >
                <div
                    v-for="backup in backups"
                    :key="backup.filename"
                    class="border-border/70 bg-card/60 hover:border-primary/40 flex items-center justify-between gap-3 rounded-xl border p-3 transition"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span
                                class="text-2xs rounded px-1.5 font-black uppercase"
                                :class="
                                    backup.extension === 'json'
                                        ? 'border-primary/30 bg-primary/15 text-primary border'
                                        : 'border-accent-500/30 bg-accent-500/20 text-accent-300 border'
                                "
                            >
                                {{ backup.extension }}
                            </span>
                            <span
                                class="text-foreground block truncate font-mono text-xs font-bold"
                                :title="backup.filename"
                            >
                                {{ backup.filename }}
                            </span>
                        </div>
                        <div
                            class="text-muted-foreground text-2xs mt-1 flex items-center gap-2 font-mono tabular-nums"
                        >
                            <span>{{ backup.size_formatted }}</span>
                            <span>•</span>
                            <span>{{ backup.created_at }}</span>
                            <span
                                v-if="backup.summary?.media_items"
                                class="text-primary hidden font-bold sm:inline"
                            >
                                ({{
                                    t('settings_view.restored_movies', {
                                        count: backup.summary.media_items,
                                    })
                                }})
                            </span>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <!-- Restore Button -->
                        <Button
                            variant="outline"
                            size="icon-sm"
                            class="text-primary hover:bg-primary/25 hover:text-primary"
                            :disabled="
                                isRestoring || selectedSections.length === 0
                            "
                            @click="emit('restore', backup)"
                            :title="
                                t('settings_view.restore_snapshot_hint', {
                                    count: selectedSections.length,
                                })
                            "
                            :aria-label="
                                t('settings_view.restore_snapshot_hint', {
                                    count: selectedSections.length,
                                })
                            "
                        >
                            <RotateCcw class="size-3.5" />
                        </Button>

                        <!-- Download Button -->
                        <Button
                            as-child
                            variant="outline"
                            size="icon-sm"
                            class="text-foreground/85"
                        >
                            <a
                                :href="backupDownloadUrl(backup.filename)"
                                :title="t('settings_view.download_snapshot')"
                                :aria-label="
                                    t('settings_view.download_snapshot')
                                "
                                download
                            >
                                <DownloadCloud class="size-3.5" />
                            </a>
                        </Button>

                        <!-- Delete Button -->
                        <Button
                            variant="outline"
                            size="icon-sm"
                            class="text-destructive hover:bg-destructive/25 hover:text-destructive"
                            :title="t('settings_view.delete_snapshot')"
                            :aria-label="t('settings_view.delete_snapshot')"
                            @click="emit('delete', backup)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                </div>

                <div
                    v-if="backups.length === 0"
                    class="text-muted-foreground py-8 text-center text-xs italic"
                >
                    {{ t('settings_view.snapshots_empty') }}
                </div>
            </div>
        </div>

        <!-- Footer Tip -->
        <div
            class="border-primary/20 bg-primary/5 text-primary/90 flex items-center gap-2 rounded-xl border p-2.5 text-xs"
        >
            <Shield class="text-primary size-3.5 shrink-0" />
            <span>{{ t('settings_view.snapshots_footer') }}</span>
        </div>
    </div>
</template>
