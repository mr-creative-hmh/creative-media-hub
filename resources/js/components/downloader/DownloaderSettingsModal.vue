<script setup lang="ts">
import { ref, computed, WritableComputedRef } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { useDownloader, DownloaderSettings } from '@/composables/useDownloader';
import { Settings } from '@lucide/vue';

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
    <transition name="fade">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
            @click.self="emit('close')"
        >
            <div
                class="cf-glass-elevated border-border/80 w-full max-w-lg space-y-5 rounded-3xl border p-6 shadow-2xl sm:p-8"
            >
                <div
                    class="flex items-center justify-between border-b border-white/10 pb-3"
                >
                    <h3
                        class="flex items-center gap-2 text-base font-extrabold text-white"
                    >
                        <Settings class="text-accent-400 h-5 w-5" />
                        <span>{{
                            t('downloader.downloader_and_destination_folders')
                        }}</span>
                    </h3>
                </div>

                <div class="space-y-3.5 text-xs">
                    <div>
                        <label class="mb-1 block font-bold text-slate-300">{{
                            t('downloader.default_movies_destination')
                        }}</label>
                        <input
                            type="text"
                            v-model="moviesDownloadPath"
                            class="text-accent-300 focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs outline-none"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block font-bold text-slate-300">{{
                            t('downloader.default_series_destination')
                        }}</label>
                        <input
                            type="text"
                            v-model="seriesDownloadPath"
                            class="h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-indigo-300 outline-none focus:border-indigo-500"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block font-bold text-slate-300">{{
                            t('downloader.default_download_staging_directory')
                        }}</label>
                        <input
                            type="text"
                            v-model="defaultDownloadPath"
                            class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-slate-300 outline-none"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-1">
                        <div>
                            <label
                                class="mb-1 block font-bold text-slate-300"
                                >{{ t('downloader.max_concurrent') }}</label
                            >
                            <input
                                type="number"
                                min="1"
                                max="10"
                                v-model.number="maxConcurrentDownloads"
                                class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                            />
                        </div>
                        <div>
                            <label
                                class="mb-1 block font-bold text-slate-300"
                                >{{ t('downloader.speed_limit_kb_s') }}</label
                            >
                            <input
                                type="number"
                                min="0"
                                v-model.number="downloadSpeedLimitKb"
                                class="focus:border-accent-500 h-10 w-full rounded-xl border border-white/15 bg-white/5 px-3 font-mono text-xs text-white outline-none"
                            />
                        </div>
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-white/10 pt-3"
                >
                    <button
                        type="button"
                        @click="emit('close')"
                        class="cursor-pointer rounded-xl bg-white/5 px-4 py-2 text-xs font-bold text-slate-300 hover:bg-white/10"
                    >
                        {{ t('common.close') }}
                    </button>
                    <button
                        type="button"
                        @click="handleSaveSettings"
                        :disabled="isSavingSettings"
                        class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 cursor-pointer rounded-xl px-5 py-2.5 text-xs font-black text-slate-950 shadow-lg"
                    >
                        {{
                            isSavingSettings
                                ? t('downloader.saving')
                                : t('downloader.save_settings')
                        }}
                    </button>
                </div>
            </div>
        </div>
    </transition>
</template>
