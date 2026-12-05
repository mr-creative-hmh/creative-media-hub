<script setup lang="ts">
import { ref } from 'vue';
import { HardDrive, RefreshCw, Trash2, CheckCircle2 } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import ActionButton from '@/components/common/ActionButton.vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import { api } from '@/lib/http';
import {
    mediaCacheStats as mediaCacheStatsRoute,
    clearMediaCache as clearMediaCacheRoute,
} from '@/routes/api/settings';
import type { MediaCacheStats } from '@/components/settings/types';

interface ClearCacheResponse {
    success: boolean;
    message?: string;
    freed_formatted: string;
    stats: MediaCacheStats;
}

const props = defineProps<{
    initialStats?: MediaCacheStats;
}>();

const { t } = useI18n();

// Media Stream Cache Management
const mediaCacheStats = ref<MediaCacheStats>(
    props.initialStats || {
        size_bytes: 0,
        formatted_size: '0 B',
        file_count: 0,
    },
);
const isClearingCache = ref(false);
const cacheSuccessMessage = ref<string | null>(null);
const isClearConfirmOpen = ref(false);

const confirmClearMediaCache = async () => {
    await clearMediaCache();
    isClearConfirmOpen.value = false;
};

const clearMediaCache = async () => {
    isClearingCache.value = true;
    cacheSuccessMessage.value = null;
    try {
        const data = await api.post<ClearCacheResponse>(clearMediaCacheRoute());
        if (data.success) {
            mediaCacheStats.value = data.stats;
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

const refreshCacheStats = async () => {
    try {
        mediaCacheStats.value = await api.get<MediaCacheStats>(
            mediaCacheStatsRoute(),
        );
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
    </div>
</template>
