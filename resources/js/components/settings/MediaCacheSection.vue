<script setup lang="ts">
import { ref } from 'vue';
import {
    HardDrive,
    RefreshCw,
    Trash2,
    CheckCircle2,
    Sparkles,
    Database,
    Film,
    Subtitles,
    FileText,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import ActionButton from '@/components/common/ActionButton.vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import { api } from '@/lib/http';
import {
    mediaCacheStats as mediaCacheStatsRoute,
    clearMediaCache as clearMediaCacheRoute,
    optimizeStorage as optimizeStorageRoute,
} from '@/routes/api/settings';
import type {
    MediaCacheStats,
    StorageHealthSummary,
} from '@/components/settings/types';

interface ClearCacheResponse {
    success: boolean;
    message?: string;
    freed_formatted: string;
    stats: MediaCacheStats;
}

interface MediaCacheStatsResponse extends MediaCacheStats {
    storage_health?: StorageHealthSummary;
}

interface OptimizeStorageResponse {
    success: boolean;
    freed_bytes: number;
    freed_formatted: string;
    expired_cache_deleted: number;
    expired_sessions_deleted: number;
    legacy_folders_deleted: number;
    storage_health: StorageHealthSummary;
    stats: MediaCacheStats;
}

const props = defineProps<{
    initialStats?: MediaCacheStats;
    initialHealth?: StorageHealthSummary;
}>();

const { t } = useI18n();

// Media Stream & Unified Storage Management
const mediaCacheStats = ref<MediaCacheStats>(
    props.initialStats || {
        size_bytes: 0,
        formatted_size: '0 B',
        file_count: 0,
    },
);
const storageHealth = ref<StorageHealthSummary | null>(
    props.initialHealth || null,
);
const isClearingCache = ref(false);
const isOptimizingStorage = ref(false);
const cacheSuccessMessage = ref<string | null>(null);
const isClearConfirmOpen = ref(false);
const isOptimizeConfirmOpen = ref(false);

const confirmClearMediaCache = async () => {
    await clearMediaCache();
    isClearConfirmOpen.value = false;
};

const confirmOptimizeStorage = async () => {
    await optimizeStorage();
    isOptimizeConfirmOpen.value = false;
};

const clearMediaCache = async () => {
    isClearingCache.value = true;
    cacheSuccessMessage.value = null;
    try {
        const data = await api.post<ClearCacheResponse>(clearMediaCacheRoute());
        if (data.success) {
            mediaCacheStats.value = data.stats;
            await refreshCacheStats();
            cacheSuccessMessage.value = t('settings_view.cache_cleared', {
                freed: data.freed_formatted,
                count: data.stats.file_count,
            });
            setTimeout(() => {
                cacheSuccessMessage.value = null;
            }, 6000);
        }
    } catch (e) {
        console.error('Failed to clear media cache:', e);
    } finally {
        isClearingCache.value = false;
    }
};

const optimizeStorage = async () => {
    isOptimizingStorage.value = true;
    cacheSuccessMessage.value = null;
    try {
        const data = await api.post<OptimizeStorageResponse>(
            optimizeStorageRoute(),
            {
                clean_legacy_previews: true,
                vacuum_full: false,
                prune_logs: true,
            },
        );
        if (data.success) {
            mediaCacheStats.value = data.stats;
            storageHealth.value = data.storage_health;
            cacheSuccessMessage.value = t('settings_view.storage_optimized', {
                freed: data.freed_formatted,
                legacy: data.legacy_folders_deleted,
                expired:
                    data.expired_cache_deleted + data.expired_sessions_deleted,
            });
            setTimeout(() => {
                cacheSuccessMessage.value = null;
            }, 8000);
        }
    } catch (e) {
        console.error('Failed to optimize storage:', e);
    } finally {
        isOptimizingStorage.value = false;
    }
};

const refreshCacheStats = async () => {
    try {
        const data = await api.get<MediaCacheStatsResponse>(
            mediaCacheStatsRoute(),
        );
        mediaCacheStats.value = {
            size_bytes: data.size_bytes,
            formatted_size: data.formatted_size,
            file_count: data.file_count,
        };
        if (data.storage_health) {
            storageHealth.value = data.storage_health;
        }
    } catch (e) {
        console.error('Failed to refresh cache stats:', e);
    }
};
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div
            class="border-border/70 flex items-center justify-between border-b pb-4"
        >
            <div class="flex items-center gap-2.5">
                <HardDrive class="text-primary size-5" />
                <div>
                    <h3 class="text-foreground text-base font-bold">
                        {{ t('settings_view.cache_title') }}
                    </h3>
                    <p class="text-muted-foreground text-xs">
                        {{ t('settings_view.cache_description') }}
                    </p>
                </div>
            </div>
            <ActionButton
                variant="outline"
                size="icon-sm"
                class="text-muted-foreground"
                :icon="RefreshCw"
                :label="t('settings_view.refresh_cache_stats')"
                @click="refreshCacheStats"
            />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <!-- Stat: Cache Size -->
            <div
                class="border-border/80 bg-card/50 flex flex-col justify-between rounded-2xl border p-4 tabular-nums"
            >
                <span class="text-muted-foreground text-xs font-semibold">{{
                    t('settings_view.cache_size')
                }}</span>
                <div class="text-primary mt-2 font-mono text-2xl font-black">
                    {{ mediaCacheStats.formatted_size }}
                </div>
            </div>

            <!-- Stat: Cached Items Count -->
            <div
                class="border-border/80 bg-card/50 flex flex-col justify-between rounded-2xl border p-4 tabular-nums"
            >
                <span class="text-muted-foreground text-xs font-semibold">{{
                    t('settings_view.cache_files')
                }}</span>
                <div class="text-foreground mt-2 font-mono text-2xl font-black">
                    {{ mediaCacheStats.file_count }}
                </div>
            </div>

            <!-- Action: Clean Cache Button -->
            <div
                class="border-border/80 bg-card/50 flex flex-col justify-between rounded-2xl border p-4"
            >
                <span class="text-muted-foreground text-xs font-semibold">{{
                    t('settings_view.storage_cleanup')
                }}</span>
                <ActionButton
                    variant="destructive"
                    class="mt-2 w-full"
                    :icon="Trash2"
                    :loading="isClearingCache"
                    :disabled="mediaCacheStats.file_count === 0"
                    :loading-text="t('settings_view.clearing')"
                    :label="t('settings_view.clean_cache')"
                    @click="isClearConfirmOpen = true"
                />
            </div>
        </div>

        <div
            v-if="cacheSuccessMessage"
            class="border-success-500/30 bg-success-500/15 text-success-300 flex items-center gap-2 rounded-xl border p-3 text-xs font-bold"
        >
            <CheckCircle2 class="text-success-400 size-4 shrink-0" />
            <span>{{ cacheSuccessMessage }}</span>
        </div>

        <div
            v-if="storageHealth"
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-4 tabular-nums"
            >
                <div
                    class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                >
                    <Database class="text-primary size-3.5" />
                    <span>{{ t('settings_view.health_primary_db') }}</span>
                </div>
                <div class="text-foreground mt-2 font-mono text-xl font-black">
                    {{ storageHealth.database_formatted }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        t('settings_view.health_freelist_pages', {
                            count: storageHealth.database_freelist_pages,
                        })
                    }}
                </div>
            </div>

            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-4 tabular-nums"
            >
                <div
                    class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                >
                    <Database class="size-3.5 text-emerald-400" />
                    <span>{{ t('settings_view.health_cache_db') }}</span>
                </div>
                <div class="text-foreground mt-2 font-mono text-xl font-black">
                    {{ storageHealth.cache_db_formatted }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        t('settings_view.health_expired_rows', {
                            count: storageHealth.cache_expired_rows,
                        })
                    }}
                </div>
            </div>

            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-4 tabular-nums"
            >
                <div
                    class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                >
                    <Film class="size-3.5 text-amber-400" />
                    <span>{{ t('settings_view.health_seek_sprites') }}</span>
                </div>
                <div class="text-foreground mt-2 font-mono text-xl font-black">
                    {{ storageHealth.seek_sprites_formatted }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        storageHealth.legacy_previews_folders > 0
                            ? t('settings_view.health_legacy_previews', {
                                  folders:
                                      storageHealth.legacy_previews_folders,
                                  size: storageHealth.legacy_previews_formatted,
                              })
                            : t('settings_view.health_sprites_count', {
                                  count: storageHealth.seek_sprites_count,
                              })
                    }}
                </div>
            </div>

            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-4 tabular-nums"
            >
                <div
                    class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                >
                    <Subtitles class="size-3.5 text-sky-400" />
                    <span>{{ t('settings_view.health_subtitle_cache') }}</span>
                </div>
                <div class="text-foreground mt-2 font-mono text-xl font-black">
                    {{ storageHealth.subtitles_cache_formatted }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        t('settings_view.health_files_count', {
                            count: storageHealth.subtitles_cache_count,
                        })
                    }}
                </div>
            </div>

            <div
                class="border-border/80 bg-card/50 rounded-2xl border p-4 tabular-nums"
            >
                <div
                    class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold"
                >
                    <FileText class="size-3.5 text-violet-400" />
                    <span>{{ t('settings_view.health_logs') }}</span>
                </div>
                <div class="text-foreground mt-2 font-mono text-xl font-black">
                    {{ storageHealth.logs_formatted }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        t('settings_view.health_files_count', {
                            count: storageHealth.logs_count,
                        })
                    }}
                </div>
            </div>

            <div
                class="border-border/80 bg-card/50 flex flex-col justify-between rounded-2xl border p-4"
            >
                <span class="text-muted-foreground text-xs font-semibold">{{
                    t('settings_view.optimize_storage_title')
                }}</span>
                <ActionButton
                    variant="secondary"
                    class="mt-2 w-full"
                    :icon="Sparkles"
                    :loading="isOptimizingStorage"
                    :loading-text="t('settings_view.optimizing_storage')"
                    :label="t('settings_view.optimize_storage')"
                    @click="isOptimizeConfirmOpen = true"
                />
            </div>
        </div>

        <ConfirmModal
            :show="isClearConfirmOpen"
            type="danger"
            :loading="isClearingCache"
            :title="t('settings_view.confirm_clear_cache_title')"
            :message="
                t('settings_view.confirm_clear_cache_desc', {
                    size: mediaCacheStats.formatted_size,
                    count: mediaCacheStats.file_count,
                })
            "
            :confirm-text="t('settings_view.clean_cache')"
            :cancel-text="t('common.cancel')"
            @confirm="confirmClearMediaCache"
            @close="isClearConfirmOpen = false"
        />

        <ConfirmModal
            :show="isOptimizeConfirmOpen"
            type="warning"
            :loading="isOptimizingStorage"
            :title="t('settings_view.confirm_optimize_title')"
            :message="t('settings_view.confirm_optimize_desc')"
            :confirm-text="t('settings_view.optimize_storage')"
            :cancel-text="t('common.cancel')"
            @confirm="confirmOptimizeStorage"
            @close="isOptimizeConfirmOpen = false"
        />
    </div>
</template>
