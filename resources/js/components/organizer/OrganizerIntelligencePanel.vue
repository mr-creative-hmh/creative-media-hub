<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/common/ActionButton.vue';
import { api, isHttpError } from '@/lib/http';
import type { PlanItem } from '@/components/organizer/OrganizerItemCorrectionModal.vue';
import {
    status as offlineCatalogStatusRoute,
    sync as offlineCatalogSyncRoute,
} from '@/routes/api/organizer/offline-catalog';
import {
    get as preferencesGetRoute,
    update as preferencesUpdateRoute,
} from '@/routes/api/organizer/preferences';
import { auditLibrary as auditLibraryRoute } from '@/routes/api/organizer';
import { mergeSeries as mergeSplitSeriesRoute } from '@/routes/api/organizer/audit-library';
import {
    Database,
    RefreshCw,
    Sliders,
    ScanSearch,
    FolderSync,
    CheckCircle2,
    AlertTriangle,
} from '@lucide/vue';

interface CatalogStats {
    exists: boolean;
    file_size_bytes: number;
    movies_count: number;
    series_count: number;
    total_count: number;
    pinned_count: number;
    collections_count: number;
    aliases_count: number;
    last_imdb_sync: string | null;
    last_tmdb_sync: string | null;
    last_omdb_sync: string | null;
    last_local_sync: string | null;
}

interface CatalogProviders {
    tmdb_configured: boolean;
    omdb_configured: boolean;
}

interface ClassificationPrefs {
    default_fallback_genre: string;
    priority_arabic: boolean;
    priority_indian: boolean;
    priority_animation: boolean;
    online_enrichment: boolean;
}

interface AuditReport {
    misclassified_movies: Array<{
        media_item_id: number;
        title: string;
        current_folder_genre: string;
        recommended_genre: string;
    }>;
    misclassified_plan_items: PlanItem[];
    split_series_folders: Array<{
        base_title: string;
        target_folder: string;
        target_label: string;
        target_end_year?: number | null;
        series_id?: number | null;
        legacy_folders: Array<{
            path: string;
            label: string;
            episodes_count: number;
        }>;
    }>;
    summary: {
        movies_scanned: number;
        misclassified_movies_count: number;
        split_series_count: number;
    };
}

const props = defineProps<{
    targetRoot: string;
}>();

const emit = defineEmits<{
    (e: 'load-audit-plan', planItems: PlanItem[]): void;
}>();

const { t } = useI18n();
const toast = useToast();

const catalogStats = ref<CatalogStats | null>(null);
const providers = ref<CatalogProviders>({
    tmdb_configured: false,
    omdb_configured: false,
});
const syncingSource = ref<string | null>(null);

const prefs = ref<ClassificationPrefs>({
    default_fallback_genre: 'Uncategorized',
    priority_arabic: true,
    priority_indian: true,
    priority_animation: true,
    online_enrichment: true,
});
const savingPrefs = ref(false);

const auditLoading = ref(false);
const mergingSeries = ref(false);
const auditReport = ref<AuditReport | null>(null);

const formatSizeMb = (bytes: number): string => {
    if (!bytes) return '0.0 MB';
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
};

const loadStatusAndPrefs = async () => {
    try {
        const [catRes, prefRes] = await Promise.all([
            api.get<{
                success: boolean;
                stats: CatalogStats;
                providers: CatalogProviders;
            }>(offlineCatalogStatusRoute()),
            api.get<{ success: boolean; preferences: ClassificationPrefs }>(
                preferencesGetRoute(),
            ),
        ]);
        if (catRes.stats) catalogStats.value = catRes.stats;
        if (catRes.providers) providers.value = catRes.providers;
        if (prefRes.preferences) prefs.value = prefRes.preferences;
    } catch {}
};

onMounted(() => {
    void loadStatusAndPrefs();
});

const triggerCatalogSync = async (
    source: 'local' | 'tmdb' | 'imdb' | 'all',
) => {
    syncingSource.value = source;
    try {
        const res = await api.post<{
            success: boolean;
            stats: CatalogStats;
            providers: CatalogProviders;
        }>(offlineCatalogSyncRoute(), {
            source,
            backfill_db: source === 'local' || source === 'all',
        });
        catalogStats.value = res.stats;
        providers.value = res.providers;
        toast.success(t('organizer.catalog_sync_done'));
    } catch (e) {
        toast.error(
            isHttpError(e) ? e.message : t('organizer.catalog_sync_failed'),
        );
    } finally {
        syncingSource.value = null;
    }
};

const savePreferences = async (patch: Partial<ClassificationPrefs>) => {
    prefs.value = { ...prefs.value, ...patch };
    savingPrefs.value = true;
    try {
        const res = await api.post<{
            success: boolean;
            preferences: ClassificationPrefs;
        }>(preferencesUpdateRoute(), prefs.value);
        if (res.preferences) prefs.value = res.preferences;
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('organizer.prefs_failed'));
    } finally {
        savingPrefs.value = false;
    }
};

const runLibraryAudit = async () => {
    auditLoading.value = true;
    try {
        const res = await api.get<AuditReport & { success: boolean }>(
            auditLibraryRoute.url({
                query: { library_root: props.targetRoot },
            }),
        );
        auditReport.value = res;
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('organizer.audit_failed'));
    } finally {
        auditLoading.value = false;
    }
};

const mergeAllSplitSeries = async () => {
    if (
        !auditReport.value ||
        auditReport.value.split_series_folders.length === 0
    )
        return;
    mergingSeries.value = true;
    try {
        const res = await api.post<{ success: boolean; merged_count: number }>(
            mergeSplitSeriesRoute(),
            {
                library_root: props.targetRoot,
                groups: auditReport.value.split_series_folders,
            },
        );
        toast.success(
            t('organizer.split_series_merged_toast', {
                count: res.merged_count,
            }),
        );
        await runLibraryAudit();
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('organizer.audit_failed'));
    } finally {
        mergingSeries.value = false;
    }
};
</script>

<template>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Offline Reference Catalog Card -->
        <div
            class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 backdrop-blur-xl"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div
                        class="bg-primary/15 text-primary flex h-10 w-10 items-center justify-center rounded-2xl"
                    >
                        <Database class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-foreground text-base font-extrabold">
                            {{ t('organizer.offline_catalog_title') }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{ t('organizer.offline_catalog_desc') }}
                        </p>
                    </div>
                </div>
                <span
                    class="border-border/80 bg-muted/40 text-foreground rounded-lg border px-2.5 py-1 font-mono text-xs font-bold tabular-nums"
                >
                    {{ formatSizeMb(catalogStats?.file_size_bytes ?? 0) }}
                </span>
            </div>

            <div class="grid grid-cols-3 gap-2.5 text-center">
                <div class="cf-glass border-border/60 rounded-2xl border p-3">
                    <div class="text-muted-foreground text-2xs uppercase">
                        {{ t('organizer.movies') }}
                    </div>
                    <div
                        class="text-foreground mt-0.5 text-lg font-black tabular-nums"
                    >
                        {{ catalogStats?.movies_count ?? 0 }}
                    </div>
                </div>
                <div class="cf-glass border-border/60 rounded-2xl border p-3">
                    <div class="text-muted-foreground text-2xs uppercase">
                        {{ t('organizer.tv_shows') }}
                    </div>
                    <div
                        class="text-foreground mt-0.5 text-lg font-black tabular-nums"
                    >
                        {{ catalogStats?.series_count ?? 0 }}
                    </div>
                </div>
                <div
                    class="border-primary/25 bg-primary/10 rounded-2xl border p-3"
                >
                    <div class="text-primary text-2xs uppercase">
                        {{ t('organizer.pinned_manual') }}
                    </div>
                    <div
                        class="text-primary mt-0.5 text-lg font-black tabular-nums"
                    >
                        {{ catalogStats?.pinned_count ?? 0 }}
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span
                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-semibold"
                    :class="
                        providers.tmdb_configured
                            ? 'border-success-500/30 bg-success-500/15 text-success-300'
                            : 'border-border text-muted-foreground'
                    "
                >
                    <CheckCircle2
                        v-if="providers.tmdb_configured"
                        class="size-3"
                    />
                    TMDb API
                </span>
                <span
                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-semibold"
                    :class="
                        providers.omdb_configured
                            ? 'border-success-500/30 bg-success-500/15 text-success-300'
                            : 'border-border text-muted-foreground'
                    "
                >
                    <CheckCircle2
                        v-if="providers.omdb_configured"
                        class="size-3"
                    />
                    OMDb / IMDb API
                </span>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="syncingSource !== null"
                    @click="triggerCatalogSync('local')"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="{ 'animate-spin': syncingSource === 'local' }"
                    />
                    {{ t('organizer.sync_local_library') }}
                </Button>
                <Button
                    v-if="providers.tmdb_configured"
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="syncingSource !== null"
                    @click="triggerCatalogSync('tmdb')"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="{ 'animate-spin': syncingSource === 'tmdb' }"
                    />
                    {{ t('organizer.sync_tmdb_pack') }}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="default"
                    :disabled="syncingSource !== null"
                    @click="triggerCatalogSync('all')"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="{ 'animate-spin': syncingSource === 'all' }"
                    />
                    {{ t('organizer.sync_full_catalog') }}
                </Button>
            </div>
        </div>

        <!-- Classification Preferences & Unified Library Audit -->
        <div
            class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 backdrop-blur-xl"
        >
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div
                        class="bg-primary/15 text-primary flex h-10 w-10 items-center justify-center rounded-2xl"
                    >
                        <Sliders class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-foreground text-base font-extrabold">
                            {{ t('organizer.classification_prefs_title') }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{ t('organizer.classification_prefs_desc') }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="text-foreground text-xs font-bold">
                    {{ t('organizer.default_fallback_genre') }}
                </label>
                <select
                    :aria-label="t('organizer.default_fallback_genre')"
                    :value="prefs.default_fallback_genre"
                    :disabled="savingPrefs"
                    @change="
                        savePreferences({
                            default_fallback_genre: (
                                $event.target as HTMLSelectElement
                            ).value,
                        })
                    "
                    class="cf-field h-8 rounded-xl px-3 text-xs font-bold"
                >
                    <option value="Uncategorized">Uncategorized</option>
                    <option value="Drama">Drama</option>
                    <option value="Action">Action</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-2 text-xs">
                <label
                    class="border-border/60 flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 font-semibold"
                >
                    <input
                        type="checkbox"
                        :checked="prefs.priority_arabic"
                        @change="
                            savePreferences({
                                priority_arabic: (
                                    $event.target as HTMLInputElement
                                ).checked,
                            })
                        "
                        class="accent-primary size-4"
                    />
                    {{ t('organizer.priority_arabic') }}
                </label>
                <label
                    class="border-border/60 flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 font-semibold"
                >
                    <input
                        type="checkbox"
                        :checked="prefs.priority_indian"
                        @change="
                            savePreferences({
                                priority_indian: (
                                    $event.target as HTMLInputElement
                                ).checked,
                            })
                        "
                        class="accent-primary size-4"
                    />
                    {{ t('organizer.priority_indian') }}
                </label>
                <label
                    class="border-border/60 flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 font-semibold"
                >
                    <input
                        type="checkbox"
                        :checked="prefs.priority_animation"
                        @change="
                            savePreferences({
                                priority_animation: (
                                    $event.target as HTMLInputElement
                                ).checked,
                            })
                        "
                        class="accent-primary size-4"
                    />
                    {{ t('organizer.priority_animation') }}
                </label>
                <label
                    class="border-border/60 flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 font-semibold"
                >
                    <input
                        type="checkbox"
                        :checked="prefs.online_enrichment"
                        @change="
                            savePreferences({
                                online_enrichment: (
                                    $event.target as HTMLInputElement
                                ).checked,
                            })
                        "
                        class="accent-primary size-4"
                    />
                    {{ t('organizer.online_enrichment') }}
                </label>
            </div>

            <div class="border-border/70 border-t pt-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <ActionButton
                        size="sm"
                        variant="outline"
                        :loading="auditLoading"
                        :label="t('organizer.audit_library_btn')"
                        @click="runLibraryAudit"
                    >
                        <template #icon>
                            <ScanSearch class="size-3.5" />
                        </template>
                    </ActionButton>

                    <div
                        v-if="auditReport"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <Button
                            v-if="
                                auditReport.misclassified_plan_items.length > 0
                            "
                            type="button"
                            size="sm"
                            variant="default"
                            @click="
                                emit(
                                    'load-audit-plan',
                                    auditReport.misclassified_plan_items,
                                )
                            "
                        >
                            <AlertTriangle class="size-3.5" />
                            {{
                                t('organizer.review_misclassified_count', {
                                    count: auditReport.summary
                                        .misclassified_movies_count,
                                })
                            }}
                        </Button>
                        <Button
                            v-if="auditReport.split_series_folders.length > 0"
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="mergingSeries"
                            @click="mergeAllSplitSeries"
                        >
                            <FolderSync class="size-3.5" />
                            {{
                                t('organizer.merge_split_series_count', {
                                    count: auditReport.summary
                                        .split_series_count,
                                })
                            }}
                        </Button>
                        <span
                            v-if="
                                auditReport.misclassified_plan_items.length ===
                                    0 &&
                                auditReport.split_series_folders.length === 0
                            "
                            class="text-success-400 text-xs font-bold"
                        >
                            {{ t('organizer.audit_all_clean') }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
