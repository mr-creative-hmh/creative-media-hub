<script setup lang="ts">
import {
    Settings as SettingsIcon,
    Check,
    X,
    FileText,
    Clock,
    Shield,
    CheckCheck,
    Film,
    Tv,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { availableSections } from '@/components/settings/backupSections';
import type { DatabaseStats, RestoreMode } from '@/components/settings/types';

defineProps<{
    databaseStats?: DatabaseStats;
}>();

const selectedSections = defineModel<string[]>('selectedSections', {
    required: true,
});
const restoreMode = defineModel<RestoreMode>('restoreMode', {
    required: true,
});

const { t, isRTL } = useI18n();

const toggleSection = (id: string) => {
    if (selectedSections.value.includes(id)) {
        selectedSections.value = selectedSections.value.filter((s) => s !== id);
    } else {
        selectedSections.value = [...selectedSections.value, id];
    }
};

const selectAllSections = () => {
    selectedSections.value = availableSections.map((s) => s.id);
};

const clearAllSections = () => {
    selectedSections.value = [];
};
</script>

<template>
    <div class="border-border/80 bg-card/40 space-y-4 rounded-2xl border p-5">
        <div
            class="border-border/70 flex flex-wrap items-center justify-between gap-3 border-b pb-3"
        >
            <div>
                <h4
                    class="text-foreground flex items-center gap-2 text-sm font-black"
                >
                    <span>{{ t('settings_view.sections_title') }}</span>
                    <span
                        class="rounded-full border px-2 py-0.5 text-[10px] font-black tabular-nums"
                        :class="
                            selectedSections.length > 0
                                ? 'border-primary/30 bg-primary/15 text-primary'
                                : 'border-destructive/30 bg-destructive/15 text-destructive'
                        "
                    >
                        {{ selectedSections.length }} /
                        {{ availableSections.length }}
                        {{ t('settings_view.selected') }}
                    </span>
                </h4>
                <p class="text-muted-foreground mt-0.5 text-xs">
                    {{ t('settings_view.sections_description') }}
                </p>
            </div>

            <!-- Quick Select / Deselect All -->
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="selectAllSections"
                    class="tap-area-y bg-card/70 text-foreground/85 hover:bg-muted flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition"
                >
                    <CheckCheck class="text-primary size-3.5" />
                    <span>{{ t('settings_view.select_all') }}</span>
                </button>
                <button
                    type="button"
                    @click="clearAllSections"
                    class="tap-area-y bg-card/70 text-muted-foreground hover:bg-muted hover:text-foreground flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition"
                >
                    <X class="size-3.5" />
                    <span>{{ t('settings_view.clear_all') }}</span>
                </button>
            </div>
        </div>

        <!-- Section Cards Grid -->
        <div
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5"
        >
            <div
                v-for="section in availableSections"
                :key="section.id"
                @click="toggleSection(section.id)"
                class="group relative flex cursor-pointer flex-col justify-between rounded-xl border p-3.5 transition select-none"
                :class="
                    selectedSections.includes(section.id)
                        ? 'border-primary/45 bg-primary/12 text-foreground ring-primary/30 shadow-sm ring-1'
                        : 'border-border/60 bg-card/30 text-muted-foreground hover:border-border hover:text-foreground'
                "
            >
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <div
                            class="flex size-7 items-center justify-center rounded-lg"
                            :class="
                                selectedSections.includes(section.id)
                                    ? 'bg-primary/20 text-primary'
                                    : 'bg-muted/60 text-muted-foreground'
                            "
                        >
                            <Film
                                v-if="section.id === 'movies'"
                                class="size-4"
                            />
                            <Tv
                                v-else-if="section.id === 'series'"
                                class="size-4"
                            />
                            <FileText
                                v-else-if="section.id === 'subtitles'"
                                class="size-4"
                            />
                            <SettingsIcon
                                v-else-if="section.id === 'settings'"
                                class="size-4"
                            />
                            <Clock v-else class="size-4" />
                        </div>

                        <div
                            class="flex size-5 items-center justify-center rounded-md transition"
                            :class="
                                selectedSections.includes(section.id)
                                    ? 'bg-primary text-primary-foreground font-black'
                                    : 'border-border border'
                            "
                        >
                            <Check
                                v-if="selectedSections.includes(section.id)"
                                class="size-3.5"
                            />
                        </div>
                    </div>

                    <h5
                        class="text-xs font-black"
                        :class="
                            selectedSections.includes(section.id)
                                ? 'text-foreground'
                                : 'text-foreground/80'
                        "
                    >
                        {{ isRTL ? section.labelAr : section.labelEn }}
                    </h5>
                    <p
                        class="text-muted-foreground mt-1 text-[10px] leading-snug"
                    >
                        {{ isRTL ? section.descAr : section.descEn }}
                    </p>
                </div>

                <div
                    v-if="section.countKey && databaseStats"
                    class="text-accent-400/80 mt-2 border-t border-white/5 pt-2 font-mono text-[10px] font-bold"
                >
                    {{
                        databaseStats[
                            section.countKey as keyof typeof databaseStats
                        ] ?? 0
                    }}
                    {{ t('settings_view.items') }}
                </div>
            </div>
        </div>

        <!-- Mode Selector & Safety Guarantee Banner -->
        <div
            class="flex flex-col items-stretch justify-between gap-4 pt-2 md:flex-row md:items-center"
        >
            <!-- Mode Switcher -->
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-foreground/85 shrink-0 text-xs font-bold">
                    {{ t('settings_view.sections_mode_label') }}
                </span>
                <div
                    class="border-border/80 bg-card/70 inline-flex rounded-xl border p-1"
                >
                    <button
                        type="button"
                        @click="restoreMode = 'overwrite'"
                        class="tap-area-y cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition"
                        :class="
                            restoreMode === 'overwrite'
                                ? 'bg-primary text-primary-foreground font-black shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('settings_view.sections_mode_overwrite') }}
                    </button>
                    <button
                        type="button"
                        @click="restoreMode = 'merge'"
                        class="tap-area-y cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition"
                        :class="
                            restoreMode === 'merge'
                                ? 'bg-primary text-primary-foreground font-black shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('settings_view.sections_mode_merge') }}
                    </button>
                </div>
            </div>

            <!-- Safety Notice -->
            <div
                class="text-muted-foreground flex items-center gap-2 text-[11px]"
            >
                <Shield class="text-success-400 size-4 shrink-0" />
                <span>{{ t('settings_view.safety_snapshot_hint') }}</span>
            </div>
        </div>
    </div>
</template>
