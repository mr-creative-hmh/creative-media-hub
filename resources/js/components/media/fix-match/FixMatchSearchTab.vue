<script setup lang="ts">
import { Check, Film, Search, Star } from '@lucide/vue';
import ActionButton from '@/components/common/ActionButton.vue';
import { useI18n } from '@/i18n/useI18n';
import type { MetadataSearchResult } from './types';

defineProps<{
    searchResults: MetadataSearchResult[];
    isSearching: boolean;
    isSaving: boolean;
    /** The result being applied; only its button shows the spinner. */
    applyingResultId?: string | number | null;
}>();

const searchQuery = defineModel<string>('searchQuery', { required: true });
const searchYear = defineModel<string>('searchYear', { required: true });

const emit = defineEmits<{
    (e: 'search'): void;
    (e: 'apply', result: MetadataSearchResult): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="flex-1 space-y-4 overflow-y-auto pe-1">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
            <div class="md:col-span-3">
                <label
                    class="text-muted-foreground mb-1.5 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.query_label') }}</label
                >
                <input
                    v-model="searchQuery"
                    @keyup.enter="emit('search')"
                    type="text"
                    placeholder="e.g. The Dark Knight, Fast and Furious, Inception..."
                    class="cf-field w-full px-3.5 text-sm"
                />
            </div>
            <div>
                <label
                    class="text-muted-foreground mb-1.5 block text-xs font-medium"
                    >{{ t('media_detail.fix_match.year_optional') }}</label
                >
                <input
                    v-model="searchYear"
                    @keyup.enter="emit('search')"
                    type="text"
                    placeholder="2024"
                    class="cf-field w-full px-3.5 text-center text-sm tabular-nums"
                />
            </div>
        </div>

        <ActionButton
            class="w-full"
            :icon="Search"
            :label="t('media_detail.fix_match.search_providers')"
            :loading="isSearching"
            @click="emit('search')"
        />

        <!-- Search Results List -->
        <div v-if="searchResults.length > 0" class="mt-4 space-y-2.5">
            <h4
                class="text-muted-foreground text-xs font-semibold tracking-wider uppercase tabular-nums"
            >
                {{ t('media_detail.fix_match.candidates') }}
                ({{ searchResults.length }})
            </h4>
            <div class="grid max-h-60 grid-cols-1 gap-2.5 overflow-y-auto pe-1">
                <div
                    v-for="res in searchResults"
                    :key="res.id"
                    class="cf-glass border-border/80 hover:border-primary/50 group flex items-center justify-between gap-3 rounded-2xl border p-3 transition"
                >
                    <div class="flex items-center gap-3 overflow-hidden">
                        <img
                            v-if="res.poster_path"
                            :src="res.poster_path"
                            class="border-border/80 h-16 w-12 shrink-0 rounded-lg border object-cover shadow-md"
                            alt="Poster"
                        />
                        <div
                            v-else
                            class="border-border/80 bg-muted text-muted-foreground flex h-16 w-12 shrink-0 items-center justify-center rounded-lg border"
                        >
                            <Film class="size-5" />
                        </div>
                        <div class="truncate">
                            <div class="flex items-center gap-2">
                                <h5
                                    class="text-foreground group-hover:text-primary truncate text-sm font-bold transition-colors"
                                >
                                    {{ res.title || res.name }}
                                </h5>
                                <span
                                    v-if="
                                        res.release_year || res.first_air_year
                                    "
                                    class="text-muted-foreground text-xs tabular-nums"
                                >
                                    ({{
                                        res.release_year || res.first_air_year
                                    }})
                                </span>
                            </div>
                            <p
                                v-if="res.title_ar"
                                class="text-primary mt-0.5 truncate text-xs font-medium"
                            >
                                {{ res.title_ar }}
                            </p>
                            <p
                                class="text-muted-foreground mt-0.5 max-w-md truncate text-xs"
                            >
                                {{ res.overview || 'No overview available.' }}
                            </p>
                            <div
                                class="text-muted-foreground mt-1 flex items-center gap-3 text-xs tabular-nums"
                            >
                                <span
                                    class="text-warning-400 flex items-center gap-1 font-bold"
                                >
                                    <Star class="fill-warning-400 size-3" />
                                    {{
                                        res.rating
                                            ? Number(res.rating).toFixed(1)
                                            : 'N/A'
                                    }}
                                </span>
                                <span class="text-primary font-bold">{{
                                    res.provider || 'TMDb'
                                }}</span>
                            </div>
                        </div>
                    </div>
                    <ActionButton
                        size="sm"
                        :icon="Check"
                        :label="t('media_detail.fix_match.apply')"
                        :loading="
                            isSaving &&
                            applyingResultId === (res.id ?? res.tmdb_id)
                        "
                        :disabled="isSaving"
                        @click="emit('apply', res)"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
