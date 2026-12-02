<script setup lang="ts">
import { Cpu } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

const ffmpegPath = defineModel<string>('ffmpegPath', { required: true });
const defaultLanguage = defineModel<string>('defaultLanguage', {
    required: true,
});

const { t } = useI18n();
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div class="border-border/70 flex items-center gap-2.5 border-b pb-4">
            <Cpu class="text-primary size-5" />
            <div>
                <h3 class="text-foreground text-base font-bold">
                    {{ t('settings_view.audio_engine_title') }}
                </h3>
                <p class="text-muted-foreground text-xs">
                    {{ t('settings_view.audio_engine_description') }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="space-y-1.5">
                <label
                    for="settings-ffmpeg-path"
                    class="text-foreground/85 text-xs font-bold"
                    >{{ t('settings_view.ffmpeg_path') }}</label
                >
                <input
                    id="settings-ffmpeg-path"
                    v-model="ffmpegPath"
                    type="text"
                    placeholder="ffmpeg or C:\ffmpeg\bin\ffmpeg.exe"
                    class="cf-field w-full rounded-xl px-4 py-2.5 text-xs"
                />
            </div>

            <div class="space-y-1.5">
                <label
                    for="settings-default-language"
                    class="text-foreground/85 text-xs font-bold"
                    >{{ t('settings_view.default_language') }}</label
                >
                <select
                    id="settings-default-language"
                    v-model="defaultLanguage"
                    class="cf-field bg-card w-full rounded-xl px-4 py-2.5 text-xs font-bold"
                >
                    <option value="ar">العربية (Arabic) - Default</option>
                    <option value="en">English</option>
                </select>
            </div>
        </div>
    </div>
</template>
