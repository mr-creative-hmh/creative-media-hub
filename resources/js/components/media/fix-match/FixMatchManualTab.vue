<script setup lang="ts">
import { computed } from 'vue';
import type { WritableComputedRef } from 'vue';
import { Layers, Save } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import type { ManualMetadataForm } from './types';

defineProps<{
    isSaving: boolean;
}>();

/** The form values live in the modal so edits survive switching tabs. */
const form = defineModel<ManualMetadataForm>('form', { required: true });

const emit = defineEmits<{
    (e: 'open-collection'): void;
    (e: 'save'): void;
}>();

const { t } = useI18n();

/** Two-way binding for one form field that replaces the model object instead of mutating it. */
const formField = <K extends keyof ManualMetadataForm>(
    key: K,
): WritableComputedRef<ManualMetadataForm[K]> =>
    computed({
        get: () => form.value[key],
        set: (value) => {
            form.value = { ...form.value, [key]: value };
        },
    });

const title = formField('title');
const titleAr = formField('title_ar');
const releaseYear = formField('release_year');
const rating = formField('rating');
const collectionName = formField('collection_name');
const overview = formField('overview');
const overviewAr = formField('overview_ar');
const posterPath = formField('poster_path');
const backdropPath = formField('backdrop_path');
</script>

<template>
    <div class="flex-1 space-y-4 overflow-y-auto pe-1">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <div>
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.title_en') }}</label
                >
                <input
                    v-model="title"
                    type="text"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                />
            </div>
            <div>
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.title_ar') }}</label
                >
                <input
                    v-model="titleAr"
                    type="text"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                    dir="rtl"
                />
            </div>
            <div>
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.release_year') }}</label
                >
                <input
                    v-model="releaseYear"
                    type="number"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                />
            </div>
            <div>
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.rating') }}</label
                >
                <input
                    v-model="rating"
                    type="text"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                />
            </div>
            <div class="md:col-span-2">
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.collection_name') }}</label
                >
                <input
                    v-model="collectionName"
                    type="text"
                    placeholder="e.g. The Dark Knight Collection"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                />
                <div
                    class="text-muted-foreground mt-1.5 flex items-center justify-between text-[11px]"
                >
                    <span>{{
                        t('media_detail.fix_match.collection_tab_hint')
                    }}</span>
                    <button
                        type="button"
                        @click="emit('open-collection')"
                        class="text-accent-400 hover:text-accent-300 flex cursor-pointer items-center gap-1 font-semibold"
                    >
                        <Layers class="h-3 w-3" />
                        <span
                            >{{
                                t('media_detail.fix_match.open_collection_tab')
                            }}
                            &rarr;</span
                        >
                    </button>
                </div>
            </div>
            <div class="md:col-span-2">
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.poster_url') }}</label
                >
                <input
                    v-model="posterPath"
                    type="text"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 font-mono text-sm text-xs text-white focus:outline-none"
                />
            </div>
            <div class="md:col-span-2">
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.backdrop_url') }}</label
                >
                <input
                    v-model="backdropPath"
                    type="text"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 font-mono text-sm text-xs text-white focus:outline-none"
                />
            </div>
            <div class="md:col-span-2">
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.overview_en') }}</label
                >
                <textarea
                    v-model="overview"
                    rows="2"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                ></textarea>
            </div>
            <div class="md:col-span-2">
                <label
                    class="text-muted-foreground mb-1 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.overview_ar') }}</label
                >
                <textarea
                    v-model="overviewAr"
                    rows="2"
                    class="focus:border-accent-500 w-full rounded-xl border border-white/10 bg-surface-raised/90 px-3 py-2 text-sm text-white focus:outline-none"
                    dir="rtl"
                ></textarea>
            </div>
        </div>

        <div class="flex justify-end pt-2">
            <button
                type="button"
                @click="emit('save')"
                :disabled="isSaving"
                class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold shadow-lg transition hover:brightness-105 disabled:opacity-50"
            >
                <Save class="size-4" />
                <span>{{ t('common.save') }}</span>
            </button>
        </div>
    </div>
</template>
