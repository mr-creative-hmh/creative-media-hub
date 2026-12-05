<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
    type Component,
} from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useDownloader } from '@/composables/useDownloader';
import { useActivityCenter } from '@/composables/useActivityCenter';
import AppLogo from '@/components/common/AppLogo.vue';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { home } from '@/routes';
import { index as moviesRoute } from '@/routes/movies';
import { index as collectionsRoute } from '@/routes/collections';
import { index as seriesRoute } from '@/routes/series';
import { index as watchHistoryRoute } from '@/routes/watch-history';
import { index as metadataRoute } from '@/routes/metadata';
import { index as segmentsRoute } from '@/routes/segments';
import { index as scannerRoute } from '@/routes/scanner';
import { index as organizerRoute } from '@/routes/organizer';
import { index as scoutRoute } from '@/routes/scout';
import { index as subtitlesRoute } from '@/routes/subtitles';
import { index as analyticsRoute } from '@/routes/analytics';
import { index as downloadsRoute } from '@/routes/downloads';
import { index as docsRoute } from '@/routes/docs';
import { index as settingsRoute } from '@/routes/settings';
import { index as usersRoute } from '@/routes/users';
import { logout } from '@/actions/App/Http/Controllers/AuthController';
import {
    LayoutDashboard,
    Film,
    Tv,
    Layers,
    History,
    Compass,
    ScanLine,
    FolderSync,
    Subtitles,
    Sparkles,
    SkipForward,
    DownloadCloud,
    Users,
    BarChart3,
    BookOpen,
    Settings,
    Activity,
    LogOut,
    ChevronDown,
    PanelLeftClose,
    PanelLeftOpen,
} from '@lucide/vue';

withDefaults(
    defineProps<{
        isCollapsed?: boolean;
    }>(),
    {
        isCollapsed: false,
    },
);

const emit = defineEmits<{
    (e: 'toggle-collapse'): void;
}>();

const page = usePage();
const { t, isRTL } = useI18n();
const { activeDownloads } = useDownloader();
const { isAnyRunning, isAnyPaused, activeJobsCount, openActivityCenter } =
    useActivityCenter();

const user = computed(() => page.props.auth?.user);
const isAdmin = computed(() =>
    Boolean(user.value?.is_admin || user.value?.role === 'admin'),
);
const activeDownloadsCount = computed(() => activeDownloads.value.length);

/** True for a moment after the downloads count changes, to pulse the badge once. */
const isDownloadsBadgeBumping = ref(false);
let downloadsBadgeBumpTimer: ReturnType<typeof setTimeout> | null = null;

watch(activeDownloadsCount, (count, previousCount) => {
    if (count === previousCount || count === 0) {
        return;
    }

    isDownloadsBadgeBumping.value = true;
    if (downloadsBadgeBumpTimer) {
        clearTimeout(downloadsBadgeBumpTimer);
    }
    downloadsBadgeBumpTimer = setTimeout(() => {
        isDownloadsBadgeBumping.value = false;
        downloadsBadgeBumpTimer = null;
    }, 1000);
});

onBeforeUnmount(() => {
    if (downloadsBadgeBumpTimer) {
        clearTimeout(downloadsBadgeBumpTimer);
    }
});

interface NavSection {
    id: string;
    labelKey: string;
    defaultOpen?: boolean;
    adminOnly?: boolean;
    items: {
        nameKey: string;
        href: string;
        icon: Component;
        pattern: string;
        adminOnly?: boolean;
    }[];
}

const navSections = computed<NavSection[]>(() => [
    {
        id: 'cinema',
        labelKey: 'nav.section_cinema',
        defaultOpen: true,
        items: [
            {
                nameKey: 'nav.dashboard',
                href: home.url(),
                icon: LayoutDashboard,
                pattern: '^/$|^/dashboard',
            },
            {
                nameKey: 'nav.movies',
                href: moviesRoute.url(),
                icon: Film,
                pattern: '^/movies',
            },
            {
                nameKey: 'nav.series',
                href: seriesRoute.url(),
                icon: Tv,
                pattern: '^/series',
            },
            {
                nameKey: 'nav.collections',
                href: collectionsRoute.url(),
                icon: Layers,
                pattern: '^/collections',
            },
            {
                nameKey: 'nav.watch_history',
                href: watchHistoryRoute.url(),
                icon: History,
                pattern: '^/watch-history',
            },
        ],
    },
    {
        id: 'discovery',
        labelKey: 'nav.section_discovery',
        defaultOpen: true,
        adminOnly: true,
        items: [
            {
                nameKey: 'nav.scout',
                href: scoutRoute.url(),
                icon: Compass,
                pattern: '^/scout',
                adminOnly: true,
            },
        ],
    },
    {
        id: 'studio',
        labelKey: 'nav.section_studio',
        defaultOpen: true,
        adminOnly: true,
        items: [
            {
                nameKey: 'nav.scanner',
                href: scannerRoute.url(),
                icon: ScanLine,
                pattern: '^/scanner',
            },
            {
                nameKey: 'nav.organizer',
                href: organizerRoute.url(),
                icon: FolderSync,
                pattern: '^/organizer',
            },
            {
                nameKey: 'nav.subtitles',
                href: subtitlesRoute.url(),
                icon: Subtitles,
                pattern: '^/subtitles',
            },
            {
                nameKey: 'nav.metadata',
                href: metadataRoute.url(),
                icon: Sparkles,
                pattern: '^/metadata',
            },
            {
                nameKey: 'nav.intro_credits',
                href: segmentsRoute.url(),
                icon: SkipForward,
                pattern: '^/intro-credits',
                adminOnly: true,
            },
            {
                nameKey: 'nav.downloads',
                href: downloadsRoute.url(),
                icon: DownloadCloud,
                pattern: '^/downloads',
            },
            {
                nameKey: 'nav.manage_profiles',
                href: usersRoute.url(),
                icon: Users,
                pattern: '^/users',
            },
        ],
    },
    {
        id: 'system',
        labelKey: 'nav.section_system',
        defaultOpen: false,
        items: [
            {
                nameKey: 'nav.analytics',
                href: analyticsRoute.url(),
                icon: BarChart3,
                pattern: '^/analytics',
                adminOnly: true,
            },
            {
                nameKey: 'nav.docs',
                href: docsRoute.url(),
                icon: BookOpen,
                pattern: '^/docs|^/guide',
            },
            {
                nameKey: 'nav.settings',
                href: settingsRoute.url(),
                icon: Settings,
                pattern: '^/settings',
                adminOnly: true,
            },
        ],
    },
]);

const openMap = reactive<Record<string, boolean>>({});

function isSectionOpen(section: NavSection): boolean {
    if (section.id in openMap) {
        return openMap[section.id];
    }
    return section.defaultOpen ?? true;
}

function toggleSection(section: NavSection): void {
    openMap[section.id] = !isSectionOpen(section);
}

const isCurrentUrl = (pattern: string) => {
    const pathname = page.url.split('?')[0];
    return new RegExp(pattern).test(pathname);
};

const handleLogout = () => {
    router.post(logout.url());
};
</script>

<template>
    <aside
        class="sticky top-0 z-30 hidden h-screen shrink-0 p-3 pe-0 transition-[width] duration-200 ease-[cubic-bezier(0.16,1,0.3,1)] lg:flex"
        :class="isCollapsed ? 'w-[5.25rem]' : 'w-[17rem]'"
    >
        <div
            class="cf-glass-elevated border-border/80 flex h-full w-full flex-col overflow-hidden rounded-3xl border shadow-2xl backdrop-blur-2xl"
        >
            <!-- Top Anchored Brand Header in Sidebar -->
            <div
                class="border-border/60 flex shrink-0 items-center border-b px-3.5 py-3.5"
                :class="isCollapsed ? 'justify-center' : 'justify-start'"
            >
                <Link
                    :aria-label="t('common.home')"
                    :href="home.url()"
                    prefetch
                    class="flex max-w-full min-w-0 items-center overflow-hidden"
                >
                    <AppLogo size="md" :show-text="!isCollapsed" />
                </Link>
            </div>

            <!-- Grouped Navigation Links (Middle Scroll Area) -->
            <div
                class="custom-scrollbar min-h-0 flex-1 space-y-3 overflow-x-hidden overflow-y-auto px-3 py-3 pe-1"
            >
                <div
                    v-for="(section, sIdx) in navSections"
                    :key="section.id"
                    v-show="!section.adminOnly || isAdmin"
                    :class="
                        sIdx > 0 && !isCollapsed
                            ? 'border-border/60 border-t pt-2.5'
                            : ''
                    "
                >
                    <!-- Section Header (Expanded Mode) -->
                    <button
                        v-if="!isCollapsed"
                        type="button"
                        class="text-muted-foreground/80 hover:text-foreground text-2xs mb-1 flex w-full cursor-pointer items-center justify-between rounded-lg px-2 py-1 text-start font-black tracking-wider uppercase transition-colors"
                        :aria-expanded="isSectionOpen(section)"
                        @click="toggleSection(section)"
                    >
                        <span>{{ t(section.labelKey) }}</span>
                        <ChevronDown
                            class="size-3.5 transition-transform duration-150"
                            :class="
                                isSectionOpen(section)
                                    ? 'rotate-0'
                                    : '-rotate-90 rtl:rotate-90'
                            "
                            aria-hidden="true"
                        />
                    </button>

                    <!-- Section Links -->
                    <nav
                        v-show="isCollapsed || isSectionOpen(section)"
                        class="space-y-1"
                    >
                        <template
                            v-for="item in section.items"
                            :key="item.nameKey"
                        >
                            <template v-if="!item.adminOnly || isAdmin">
                                <!-- Collapsed Icon Rail Link with Tooltip -->
                                <Tooltip v-if="isCollapsed">
                                    <TooltipTrigger as-child>
                                        <Link
                                            :href="item.href"
                                            prefetch
                                            class="group relative flex size-11 w-full cursor-pointer items-center justify-center rounded-2xl transition"
                                            :class="
                                                isCurrentUrl(item.pattern)
                                                    ? 'bg-primary/15 text-primary border-primary/30 border font-bold shadow-xs'
                                                    : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground border border-transparent'
                                            "
                                        >
                                            <component
                                                :is="item.icon"
                                                class="size-5 transition-transform group-hover:scale-110"
                                                :class="
                                                    isCurrentUrl(item.pattern)
                                                        ? 'text-primary'
                                                        : 'text-muted-foreground'
                                                "
                                            />
                                            <span
                                                v-if="
                                                    item.href ===
                                                        downloadsRoute.url() &&
                                                    activeDownloadsCount > 0
                                                "
                                                :key="activeDownloadsCount"
                                                class="bg-primary text-primary-foreground text-2xs absolute -end-1 -top-1 flex size-4 items-center justify-center rounded-full font-mono font-bold"
                                                :class="{
                                                    'sidebar-badge-bump':
                                                        isDownloadsBadgeBumping,
                                                }"
                                            >
                                                {{ activeDownloadsCount }}
                                            </span>
                                        </Link>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        :side="isRTL ? 'left' : 'right'"
                                    >
                                        <span>{{ t(item.nameKey) }}</span>
                                    </TooltipContent>
                                </Tooltip>

                                <!-- Expanded Nav Link -->
                                <Link
                                    v-else
                                    :href="item.href"
                                    prefetch
                                    class="group flex cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        isCurrentUrl(item.pattern)
                                            ? 'border-primary/35 bg-primary/15 text-primary border font-bold shadow-xs'
                                            : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground border border-transparent'
                                    "
                                >
                                    <div class="flex items-center gap-3">
                                        <component
                                            :is="item.icon"
                                            class="size-4.5 transition-transform group-hover:scale-110"
                                            :class="
                                                isCurrentUrl(item.pattern)
                                                    ? 'text-primary'
                                                    : 'text-muted-foreground group-hover:text-foreground'
                                            "
                                        />
                                        <span class="truncate">{{
                                            t(item.nameKey)
                                        }}</span>
                                    </div>

                                    <span
                                        v-if="
                                            item.href ===
                                                downloadsRoute.url() &&
                                            activeDownloadsCount > 0
                                        "
                                        :key="activeDownloadsCount"
                                        class="bg-primary text-primary-foreground text-2xs rounded-full px-2 py-0.5 font-mono font-black"
                                        :class="{
                                            'sidebar-badge-bump':
                                                isDownloadsBadgeBumping,
                                        }"
                                    >
                                        {{ activeDownloadsCount }}
                                    </span>
                                </Link>
                            </template>
                        </template>
                    </nav>
                </div>
            </div>

            <!-- Sidebar Footer: Pinned Bottom User Profile Badge & Activity Trigger -->
            <div
                class="border-border/60 bg-card/45 shrink-0 space-y-2 border-t p-3 backdrop-blur-xl"
            >
                <!-- Universal Job Center Card (Admin Only) -->
                <div v-if="isAdmin && !isCollapsed">
                    <button
                        type="button"
                        @click="openActivityCenter()"
                        class="border-primary/25 bg-primary/5 hover:bg-primary/10 flex w-full cursor-pointer items-center justify-between rounded-xl border p-2 text-xs transition-colors"
                    >
                        <div
                            class="text-primary flex items-center gap-2 font-bold"
                        >
                            <Activity class="size-3.5" />
                            <span>{{ t('jobs.universal_job_center') }}</span>
                        </div>
                        <span
                            class="bg-primary/20 text-primary text-2xs rounded-md px-1.5 font-mono font-bold"
                        >
                            {{ activeJobsCount }}
                        </span>
                    </button>
                </div>

                <!-- Active User Profile Bento Card -->
                <div v-if="user">
                    <!-- Collapsed Profile Button -->
                    <Tooltip v-if="isCollapsed">
                        <TooltipTrigger as-child>
                            <Button
                                variant="outline"
                                size="icon"
                                class="mx-auto flex rounded-2xl text-xl"
                                :aria-label="`${user.name}: ${t('auth.switch_profile')}`"
                                @click="handleLogout"
                            >
                                <span>
                                    {{
                                        user.avatar === 'director'
                                            ? '🎬'
                                            : user.avatar === 'robot'
                                              ? '🤖'
                                              : user.avatar === 'clapper'
                                                ? '🎞️'
                                                : user.avatar === 'star'
                                                  ? '⭐'
                                                  : user.avatar === 'reel'
                                                    ? '🎥'
                                                    : '🍿'
                                    }}
                                </span>
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent :side="isRTL ? 'left' : 'right'">
                            <div>
                                <p class="font-bold">{{ user.name }}</p>
                                <p class="text-muted-foreground text-2xs">
                                    {{ t('auth.switch_profile') }}
                                </p>
                            </div>
                        </TooltipContent>
                    </Tooltip>

                    <!-- Expanded Profile Card -->
                    <div
                        v-else
                        class="cf-glass border-border/80 flex items-center gap-2.5 rounded-2xl border p-2.5"
                    >
                        <div
                            class="from-primary/25 to-card border-primary/30 relative flex size-10 shrink-0 items-center justify-center rounded-xl border bg-gradient-to-br text-xl shadow-xs"
                        >
                            <span>
                                {{
                                    user.avatar === 'director'
                                        ? '🎬'
                                        : user.avatar === 'robot'
                                          ? '🤖'
                                          : user.avatar === 'clapper'
                                            ? '🎞️'
                                            : user.avatar === 'star'
                                              ? '⭐'
                                              : user.avatar === 'reel'
                                                ? '🎥'
                                                : '🍿'
                                }}
                            </span>
                        </div>
                        <div class="min-w-0 flex-1 leading-tight">
                            <div
                                class="text-foreground truncate text-xs font-bold"
                            >
                                {{ user.name }}
                            </div>
                            <div class="mt-0.5 flex items-center gap-1.5">
                                <span
                                    class="border-primary/25 bg-primary/15 text-primary text-2xs rounded-full border px-1.5 font-mono font-extrabold uppercase"
                                >
                                    {{
                                        isAdmin
                                            ? t('auth.admin_badge')
                                            : t('users.viewer')
                                    }}
                                </span>
                                <span
                                    v-if="user.is_kids"
                                    class="border-warning-500/25 bg-warning-500/15 text-warning-400 text-2xs rounded-full border px-1.5 font-mono font-extrabold uppercase"
                                >
                                    {{ t('auth.kids_badge') }}
                                </span>
                            </div>
                        </div>
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    class="text-muted-foreground hover:bg-destructive/10 hover:text-destructive dark:hover:bg-destructive/10"
                                    :aria-label="t('auth.switch_profile')"
                                    @click="handleLogout"
                                >
                                    <LogOut class="size-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent :side="isRTL ? 'left' : 'right'">
                                <span>{{ t('auth.switch_profile') }}</span>
                            </TooltipContent>
                        </Tooltip>
                    </div>
                </div>

                <!-- Collapse Toggle Button at bottom of sidebar -->
                <Button
                    variant="ghost"
                    size="sm"
                    class="text-muted-foreground hidden w-full lg:flex"
                    :title="
                        isCollapsed
                            ? t('nav.expand_sidebar')
                            : t('nav.collapse_sidebar')
                    "
                    :aria-label="
                        isCollapsed ? t('nav.expand_sidebar') : undefined
                    "
                    @click="emit('toggle-collapse')"
                >
                    <component
                        :is="isCollapsed ? PanelLeftOpen : PanelLeftClose"
                        class="size-4 rtl:rotate-180"
                    />
                    <span v-if="!isCollapsed" class="text-xs">
                        {{ t('nav.collapse_sidebar') }}
                    </span>
                </Button>
            </div>
        </div>
    </aside>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .sidebar-badge-bump {
        animation: sidebar-badge-bump 700ms cubic-bezier(0.22, 1, 0.36, 1);
    }
}

@keyframes sidebar-badge-bump {
    0% {
        transform: scale(1);
        box-shadow: 0 0 0 0 color-mix(in srgb, var(--primary) 55%, transparent);
    }
    35% {
        transform: scale(1.25);
    }
    100% {
        transform: scale(1);
        box-shadow: 0 0 0 6px transparent;
    }
}
</style>
