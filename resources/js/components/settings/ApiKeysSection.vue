<script setup lang="ts">
import { Key } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    testingProviderId: string | null;
}>();

const emit = defineEmits<{
    (e: 'test', providerId: string, customKey: string): void;
}>();

const tmdbApiKey = defineModel<string>('tmdbApiKey', { required: true });
const omdbApiKey = defineModel<string>('omdbApiKey', { required: true });
const opensubtitlesApiKey = defineModel<string>('opensubtitlesApiKey', {
    required: true,
});

const { t } = useI18n();
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div class="border-border/70 flex items-center gap-2.5 border-b pb-4">
            <Key class="text-warning-400 size-5" />
            <div>
                <h3 class="text-foreground text-base font-bold">
                    {{ t('settings_view.api_keys_title') }}
                </h3>
                <p class="text-muted-foreground text-xs">
                    {{ t('settings_view.api_keys_description') }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <label
                        for="settings-tmdb-api-key"
                        class="text-foreground/85 text-xs font-bold"
                        >TMDb API Key</label
                    >
                    <button
                        type="button"
                        @click="emit('test', 'tmdb', tmdbApiKey)"
                        :disabled="testingProviderId === 'tmdb'"
                        class="tap-area-y text-primary cursor-pointer text-[10px] font-bold hover:underline"
                    >
                        {{ t('settings_view.test_key') }}
                    </button>
                </div>
                <input
                    id="settings-tmdb-api-key"
                    v-model="tmdbApiKey"
                    type="password"
                    :placeholder="t('settings_view.tmdb_key_placeholder')"
                    class="cf-field w-full rounded-xl px-4 py-2.5 text-xs"
                />
            </div>

            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <label
                        for="settings-omdb-api-key"
                        class="text-foreground/85 text-xs font-bold"
                        >OMDb API Key</label
                    >
                    <button
                        type="button"
                        @click="emit('test', 'omdb', omdbApiKey)"
                        :disabled="testingProviderId === 'omdb'"
                        class="tap-area-y text-primary cursor-pointer text-[10px] font-bold hover:underline"
                    >
                        {{ t('settings_view.test_key') }}
                    </button>
                </div>
                <input
                    id="settings-omdb-api-key"
                    v-model="omdbApiKey"
                    type="password"
                    :placeholder="t('settings_view.omdb_key_placeholder')"
                    class="cf-field w-full rounded-xl px-4 py-2.5 text-xs"
                />
            </div>

            <div class="space-y-1.5 md:col-span-2">
                <div class="flex items-center justify-between">
                    <label
                        for="settings-opensubtitles-api-key"
                        class="text-foreground/85 text-xs font-bold"
                        >{{ t('settings_view.opensubtitles_key') }}</label
                    >
                    <button
                        type="button"
                        @click="
                            emit('test', 'opensubtitles', opensubtitlesApiKey)
                        "
                        :disabled="testingProviderId === 'opensubtitles'"
                        class="tap-area-y text-primary cursor-pointer text-[10px] font-bold hover:underline"
                    >
                        {{ t('settings_view.test_service') }}
                    </button>
                </div>
                <input
                    id="settings-opensubtitles-api-key"
                    v-model="opensubtitlesApiKey"
                    type="password"
                    :placeholder="
                        t('settings_view.opensubtitles_key_placeholder')
                    "
                    class="cf-field w-full rounded-xl px-4 py-2.5 text-xs"
                />
            </div>
        </div>
    </div>
</template>
