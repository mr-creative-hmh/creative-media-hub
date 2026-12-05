<script setup lang="ts">
import ActionButton from '@/components/common/ActionButton.vue';
import { ref, computed, WritableComputedRef } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { useDownloader, DownloaderSettings } from '@/composables/useDownloader';
import { Settings } from '@lucide/vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const settingsForm = defineModel<DownloaderSettings>('settingsForm', {
    required: true,
});

const { t } = useI18n();
const toast = useToast();
const { saveSettings } = useDownloader();

const isSavingSettings = ref(false);

/**
 * Two-way binding for one settings field that emits an updated copy instead of mutating the model.
 */
function settingsField<K extends keyof DownloaderSettings>(
    key: K,
): WritableComputedRef<DownloaderSettings[K]> {
    return computed({
        get: () => settingsForm.value[key],
        set: (value) => {
            settingsForm.value = { ...settingsForm.value, [key]: value };
        },
    });
}

const moviesDownloadPath = settingsField('movies_download_path');
const seriesDownloadPath = settingsField('series_download_path');
const defaultDownloadPath = settingsField('default_download_path');
const maxConcurrentDownloads = settingsField('max_concurrent_downloads');
const downloadSpeedLimitKb = settingsField('download_speed_limit_kb');

const handleSaveSettings = async () => {
    isSavingSettings.value = true;
    try {
        const ok = await saveSettings(settingsForm.value);
        if (ok) {
            toast.success(
                t('downloader.downloader_settings_saved_successfully'),
                t('downloader.saved'),
            );
            emit('close');
        }
    } finally {
        isSavingSettings.value = false;
    }
};
</script>

<template>
    <BaseModal
        :open="open"
        :title="t('downloader.downloader_and_destination_folders')"
        :icon="Settings"
        size="md"
        @close="emit('close')"
    >
        <div class="space-y-3.5 text-xs">
            <div>
                <label class="text-ink-soft mb-1 block font-bold">{{
                    t('downloader.default_movies_destination')
                }}</label>
                <input
                    type="text"
                    v-model="moviesDownloadPath"
                    class="text-accent-300 focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs outline-none"
                />
            </div>

            <div>
                <label class="text-ink-soft mb-1 block font-bold">{{
                    t('downloader.default_series_destination')
                }}</label>
                <input
                    type="text"
                    v-model="seriesDownloadPath"
                    class="text-accent-300 focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs outline-none"
                />
            </div>

            <div>
                <label class="text-ink-soft mb-1 block font-bold">{{
                    t('downloader.default_download_staging_directory')
                }}</label>
                <input
                    type="text"
                    v-model="defaultDownloadPath"
                    class="focus:border-accent-500 text-ink-soft h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs outline-none"
                />
            </div>

            <div class="grid grid-cols-2 gap-3 pt-1">
                <div>
                    <label class="text-ink-soft mb-1 block font-bold">{{
                        t('downloader.max_concurrent')
                    }}</label>
                    <input
                        type="number"
                        min="1"
                        max="10"
                        v-model.number="maxConcurrentDownloads"
                        class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                    />
                </div>
                <div>
                    <label class="text-ink-soft mb-1 block font-bold">{{
                        t('downloader.speed_limit_kb_s')
                    }}</label>
                    <input
                        type="number"
                        min="0"
                        v-model.number="downloadSpeedLimitKb"
                        class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                    />
                </div>
            </div>
        </div>

        <template #footer>
            <Button variant="outline" @click="emit('close')">
                {{ t('common.close') }}
            </Button>
            <ActionButton
                action="save"
                :loading="isSavingSettings"
                :loading-text="t('downloader.saving')"
                :label="t('downloader.save_settings')"
                @click="handleSaveSettings"
            />
        </template>
    </BaseModal>
</template>
