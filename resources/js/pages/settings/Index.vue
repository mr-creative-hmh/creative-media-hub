<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import PageBanner from '@/components/common/PageBanner.vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { Settings as SettingsIcon, Save } from '@lucide/vue';
import AccentThemeSection from '@/components/settings/AccentThemeSection.vue';
import ProviderPrioritySection from '@/components/settings/ProviderPrioritySection.vue';
import ApiKeysSection from '@/components/settings/ApiKeysSection.vue';
import TranscoderSection from '@/components/settings/TranscoderSection.vue';
import MediaCacheSection from '@/components/settings/MediaCacheSection.vue';
import BackupSection from '@/components/settings/BackupSection.vue';
import type {
    BackupSnapshot,
    DatabaseStats,
    MediaCacheStats,
    ProviderTestResult,
    StorageHealthSummary,
} from '@/components/settings/types';
import { api, isHttpError } from '@/lib/http';
import { update as updateSettings, testProvider } from '@/routes/api/settings';

interface TestProviderResponse {
    success: boolean;
    message: string;
    latency_ms?: number;
}

const props = defineProps<{
    settings: {
        tmdb_api_key: string;
        omdb_api_key: string;
        opensubtitles_api_key: string;
        ffmpeg_path: string;
        default_language: string;
        auto_fetch_metadata: boolean;
        auto_fetch_subtitles: boolean;
        preferred_providers: string[];
    };
    media_cache?: MediaCacheStats;
    storage_health?: StorageHealthSummary;
    initial_backups?: BackupSnapshot[];
    database_stats?: DatabaseStats;
}>();

const { t, setLocale } = useI18n();

const form = ref({
    tmdb_api_key: props.settings.tmdb_api_key || '',
    omdb_api_key: props.settings.omdb_api_key || '',
    opensubtitles_api_key: props.settings.opensubtitles_api_key || '',
    ffmpeg_path: props.settings.ffmpeg_path || 'ffmpeg',
    default_language: props.settings.default_language || 'ar',
    auto_fetch_metadata: props.settings.auto_fetch_metadata ?? true,
    auto_fetch_subtitles: props.settings.auto_fetch_subtitles ?? true,
});

// Provider priority order (reordered by ProviderPrioritySection, saved with the form)
const preferredOrder = ref<string[]>(
    props.settings.preferred_providers?.length
        ? props.settings.preferred_providers
        : ['tvmaze', 'anilist', 'wikipedia', 'local_nfo', 'tmdb', 'omdb'],
);

const isSaving = ref(false);
const toast = useToast();

// Test status per provider
const testingProviderId = ref<string | null>(null);
const testResults = ref<Record<string, ProviderTestResult>>({});

const testSingleProvider = async (providerId: string, customKey?: string) => {
    testingProviderId.value = providerId;
    try {
        const data = await api.post<TestProviderResponse>(testProvider(), {
            provider: providerId,
            key:
                customKey ||
                (form.value as Record<string, unknown>)[
                    `${providerId}_api_key`
                ] ||
                undefined,
        });

        testResults.value[providerId] = {
            success: !!data.success,
            message: data.message,
            latency_ms: data.latency_ms,
        };
    } catch (e) {
        testResults.value[providerId] = isHttpError(e)
            ? {
                  success: false,
                  message: e.data?.message ?? e.message,
                  latency_ms: e.data?.latency_ms,
              }
            : {
                  success: false,
                  message:
                      (e as Error)?.message ||
                      t('settings_view.connection_failed'),
              };
    } finally {
        testingProviderId.value = null;
    }
};

const saveSettings = async () => {
    isSaving.value = true;

    try {
        await api.post(updateSettings(), {
            ...form.value,
            preferred_providers: preferredOrder.value,
        });

        setLocale(form.value.default_language);
        toast.success(
            t('settings_view.saved_message'),
            t('settings_view.saved_title'),
        );
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? (e.firstError ?? e.message)
                : t('settings_view.save_failed'),
        );
    } finally {
        isSaving.value = false;
    }
};
</script>

<template>
    <div>
        <Head :title="t('settings_view.title')" />
        <!-- Header -->
        <PageBanner
            :icon="SettingsIcon"
            :title="t('settings_view.title')"
            :description="t('settings_view.subtitle')"
            class="mb-8"
        >
            <template #actions>
                <ActionButton
                    action="save"
                    :icon="Save"
                    :loading="isSaving"
                    :label="t('settings_view.save')"
                    @click="saveSettings"
                />
            </template>
        </PageBanner>

        <div class="space-y-8">
            <!-- 0. Virtual Cinema Theme & Dynamic Accent Color System -->
            <AccentThemeSection />

            <!-- 1. Metadata Providers Customization, Priority Ordering & Live Testing -->
            <ProviderPrioritySection
                v-model:preferred-order="preferredOrder"
                :test-results="testResults"
                :testing-provider-id="testingProviderId"
                @test="testSingleProvider"
            />

            <!-- 2. API Keys (For Keyed Providers) -->
            <ApiKeysSection
                v-model:tmdb-api-key="form.tmdb_api_key"
                v-model:omdb-api-key="form.omdb_api_key"
                v-model:opensubtitles-api-key="form.opensubtitles_api_key"
                :testing-provider-id="testingProviderId"
                @test="testSingleProvider"
            />

            <!-- 3. Cinema Streaming & Transcoder Configuration -->
            <TranscoderSection
                v-model:ffmpeg-path="form.ffmpeg_path"
                v-model:default-language="form.default_language"
            />

            <!-- 4. Media Cache & Storage Management -->
            <MediaCacheSection
                :initial-stats="media_cache"
                :initial-health="storage_health"
            />

            <!-- 5. Database Backup & Disaster Recovery -->
            <BackupSection
                :initial-backups="initial_backups"
                :database-stats="database_stats"
            />
        </div>
    </div>
</template>
