<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

/** A page target: a server link (`href`), a page to emit (`page`), or neither (disabled / gap). */
export interface PaginationTarget {
    href?: string | null;
    page?: number | null;
}

export interface PaginationPage extends PaginationTarget {
    label: string;
    active?: boolean;
}

defineProps<{
    summary?: string;
    previous: PaginationTarget;
    next: PaginationTarget;
    pages: PaginationPage[];
}>();

const emit = defineEmits<{
    (e: 'select', page: number): void;
}>();

const { t, isRTL } = useI18n();

const isEnabled = (target: PaginationTarget): boolean =>
    Boolean(target.href) || typeof target.page === 'number';

const stepClass =
    'flex min-h-10 items-center gap-1 rounded-xl border px-3 py-2 text-xs font-bold transition';
const stepEnabledClass =
    'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground focus-ring cursor-pointer shadow-sm active:scale-95';
const stepDisabledClass =
    'border-border/40 bg-muted/20 text-muted-foreground/40 cursor-not-allowed opacity-50 select-none';
const pageClass =
    'focus-ring flex size-10 min-w-10 cursor-pointer items-center justify-center rounded-xl text-xs tabular-nums transition active:scale-95';
const pageIdleClass =
    'cf-glass border-border/80 text-muted-foreground hover:border-primary/40 hover:text-foreground border';
const pageActiveClass =
    'bg-primary text-primary-foreground shadow-primary/25 font-bold shadow-sm';
</script>

<template>
    <nav
        :aria-label="t('common.pagination')"
        class="border-border/70 flex flex-col items-center justify-between gap-4 border-t pt-6 pb-2 sm:flex-row"
    >
        <div class="flex flex-wrap items-center gap-3">
            <span
                v-if="summary"
                class="text-muted-foreground text-xs font-medium tabular-nums"
                >{{ summary }}</span
            >
            <slot name="extra" />
        </div>

        <div class="flex flex-wrap items-center justify-center gap-1.5">
            <component
                :is="previous.href ? Link : 'button'"
                v-bind="
                    previous.href
                        ? {
                              href: previous.href,
                              preserveScroll: true,
                              preserveState: true,
                          }
                        : { type: 'button', disabled: !isEnabled(previous) }
                "
                :aria-label="t('common.previous')"
                :title="t('common.previous')"
                :class="[
                    stepClass,
                    isEnabled(previous) ? stepEnabledClass : stepDisabledClass,
                ]"
                @click="
                    typeof previous.page === 'number' &&
                    emit('select', previous.page)
                "
            >
                <component
                    :is="isRTL ? ChevronRight : ChevronLeft"
                    class="size-4"
                />
                <span class="hidden sm:inline">{{ t('common.previous') }}</span>
            </component>

            <template
                v-for="(item, index) in pages"
                :key="`${item.label}-${index}`"
            >
                <Link
                    v-if="item.href"
                    :href="item.href"
                    preserve-scroll
                    preserve-state
                    :aria-current="item.active ? 'page' : undefined"
                    :class="[
                        pageClass,
                        item.active ? pageActiveClass : pageIdleClass,
                    ]"
                    >{{ item.label }}</Link
                >
                <button
                    v-else-if="typeof item.page === 'number'"
                    type="button"
                    :aria-current="item.active ? 'page' : undefined"
                    :class="[
                        pageClass,
                        item.active ? pageActiveClass : pageIdleClass,
                    ]"
                    @click="emit('select', item.page)"
                >
                    {{ item.label }}
                </button>
                <span
                    v-else
                    class="text-muted-foreground/40 flex size-10 min-w-8 items-center justify-center text-xs font-bold tabular-nums select-none"
                    >{{ item.label }}</span
                >
            </template>

            <component
                :is="next.href ? Link : 'button'"
                v-bind="
                    next.href
                        ? {
                              href: next.href,
                              preserveScroll: true,
                              preserveState: true,
                          }
                        : { type: 'button', disabled: !isEnabled(next) }
                "
                :aria-label="t('common.next')"
                :title="t('common.next')"
                :class="[
                    stepClass,
                    isEnabled(next) ? stepEnabledClass : stepDisabledClass,
                ]"
                @click="
                    typeof next.page === 'number' && emit('select', next.page)
                "
            >
                <span class="hidden sm:inline">{{ t('common.next') }}</span>
                <component
                    :is="isRTL ? ChevronLeft : ChevronRight"
                    class="size-4"
                />
            </component>
        </div>
    </nav>
</template>
