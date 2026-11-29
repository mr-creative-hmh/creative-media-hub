<script setup lang="ts">
import { Palette } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { useThemeAccent } from '@/composables/useThemeAccent';

const { t } = useI18n();
const { currentAccent, activePalette, setAccent, ACCENT_PALETTES } =
    useThemeAccent();
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div
            class="border-border/70 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
        >
            <div class="flex items-center gap-2.5">
                <div
                    class="border-primary/30 bg-primary/10 text-primary flex size-9 items-center justify-center rounded-xl border"
                >
                    <Palette class="size-5" />
                </div>
                <div>
                    <h3 class="text-foreground text-base font-bold">
                        {{ t('accent_theme.title') }}
                    </h3>
                    <p class="text-muted-foreground text-xs">
                        {{ t('accent_theme.subtitle') }}
                    </p>
                </div>
            </div>

            <div
                class="border-border/80 bg-card/60 flex items-center gap-2 rounded-xl border px-3 py-1.5"
            >
                <span
                    class="size-3 rounded-full transition-transform duration-300"
                    :style="{
                        backgroundColor: activePalette.color,
                        boxShadow: '0 0 12px ' + activePalette.color,
                    }"
                ></span>
                <span class="text-foreground text-xs font-bold">
                    {{ t(activePalette.nameKey) }}
                </span>
            </div>
        </div>

        <!-- 8 Palette Selection Grid -->
        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
            <button
                v-for="palette in ACCENT_PALETTES"
                :key="palette.key"
                type="button"
                @click="setAccent(palette.key)"
                class="group relative flex cursor-pointer flex-col justify-between gap-3 overflow-hidden rounded-2xl border p-4 text-start transition"
                :class="[
                    currentAccent === palette.key
                        ? 'bg-card/85 shadow-xl ring-2 shadow-black/60'
                        : 'border-border/80 bg-card/40 hover:border-primary/40 hover:bg-card/70',
                ]"
                :style="{
                    borderColor:
                        currentAccent === palette.key
                            ? palette.color
                            : undefined,
                    boxShadow:
                        currentAccent === palette.key
                            ? `0 0 20px ${palette.glowColor}`
                            : undefined,
                }"
            >
                <!-- Top Row: Swatch & Active Pill -->
                <div class="flex w-full items-center justify-between">
                    <div
                        class="flex size-8 items-center justify-center rounded-xl shadow-md transition-transform group-hover:scale-110"
                        :style="{
                            background: `linear-gradient(135deg, ${palette.color} 0%, ${palette.secondaryColor} 100%)`,
                            boxShadow: `0 0 16px ${palette.glowColor}`,
                        }"
                    >
                        <span
                            v-if="currentAccent === palette.key"
                            class="size-2 rounded-full bg-white shadow-xs"
                        ></span>
                    </div>

                    <span
                        v-if="currentAccent === palette.key"
                        class="rounded-full px-2 py-0.5 text-[10px] font-black tracking-wider uppercase"
                        :style="{
                            backgroundColor: palette.color + '25',
                            color: palette.color,
                            border: `1px solid ${palette.color}60`,
                        }"
                    >
                        {{ t('accent_theme.active') }}
                    </span>
                </div>

                <!-- Bottom Row: Title & Tone -->
                <div class="w-full">
                    <div
                        class="text-foreground text-sm font-bold transition-colors"
                    >
                        {{ t(palette.nameKey) }}
                    </div>
                    <div
                        class="text-muted-foreground mt-0.5 line-clamp-1 text-[11px]"
                    >
                        {{ t(palette.descKey) }}
                    </div>
                </div>
            </button>
        </div>
    </div>
</template>
