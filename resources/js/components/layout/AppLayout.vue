<script setup lang="ts">
import {
    ref,
    computed,
    onMounted,
    onUnmounted,
    defineAsyncComponent,
} from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import Navbar from './Navbar.vue';
import Sidebar from './Sidebar.vue';
import MobileBottomNav from './MobileBottomNav.vue';
import MobileMenuDrawer from './MobileMenuDrawer.vue';
import AppAmbientBackground from '@/components/common/AppAmbientBackground.vue';
import PageTransitionLoader from '@/components/common/PageTransitionLoader.vue';
import GlobalToaster from '@/components/common/GlobalToaster.vue';
import MotionPage from '@/components/motion/MotionPage.vue';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useScanner } from '@/composables/useScanner';
import { useDownloader } from '@/composables/useDownloader';
import { useActivityCenter } from '@/composables/useActivityCenter';
import { useOrganizerExecution } from '@/composables/useOrganizerExecution';
import { usePlayer } from '@/composables/usePlayer';
import { useSegmentDetectionJob } from '@/composables/useSegmentDetectionJob';

const BandersnatchPlayer = defineAsyncComponent(
    () => import('@/components/player/BandersnatchPlayer.vue'),
);
const UnifiedJobCenterModal = defineAsyncComponent(
    () => import('@/components/activity/UnifiedJobCenterModal.vue'),
);

const page = usePage();
const { t, isRTL } = useI18n();
const { fetchStatus } = useScanner();
const { startBackgroundWorker } = useDownloader();
const { isActivityCenterOpen } = useActivityCenter();
const { resumeIfActive: resumeOrganizerRun } = useOrganizerExecution();

const {
    activeBandersnatchEpisode,
    play: handlePlay,
    playBandersnatch: handlePlayBandersnatch,
    closeBandersnatch,
} = usePlayer();

const { refreshSegmentJob } = useSegmentDetectionJob();

// Persisted Sidebar collapsed state
const isSidebarCollapsed = ref(
    typeof window !== 'undefined'
        ? localStorage.getItem('cmh_sidebar_collapsed') === 'true'
        : false,
);

const isMobileMenuOpen = ref(false);

const toggleSidebar = () => {
    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    if (typeof window !== 'undefined') {
        localStorage.setItem(
            'cmh_sidebar_collapsed',
            String(isSidebarCollapsed.value),
        );
    }
};

// Poster grids use the extra width of big screens / TVs; tool pages keep a readable width.
const CATALOG_PAGES = [
    'Dashboard/Index',
    'Movies/Index',
    'Series/Index',
    'Collections/Index',
    'WatchHistory/Index',
];
const isCatalogPage = computed(() => CATALOG_PAGES.includes(page.component));

const pageTransitionKey = computed(
    () => `${page.component}:${page.url.split('?')[0]}`,
);

const onPlayBandersnatchEvent = (event: any) => {
    if (event.detail) {
        handlePlayBandersnatch(event.detail);
    }
};

onMounted(() => {
    // Lock application to Pure Cinema Dark Mode
    document.documentElement.classList.add('dark');
    document.documentElement.classList.remove('light');

    // Listen for global custom event to trigger Bandersnatch Interactive Experience
    window.addEventListener('play-bandersnatch', onPlayBandersnatchEvent);

    // Initialize global background scanner worker
    fetchStatus();

    // Pick up an organizer run (moving files) still active on the server
    void resumeOrganizerRun();

    // Initialize global background downloader worker
    startBackgroundWorker();

    // Pick up an intro / credits run still going on the server (admins only can see it)
    const user = (
        page.props as {
            auth?: { user?: { is_admin?: boolean; role?: string } };
        }
    ).auth?.user;
    if (user?.is_admin || user?.role === 'admin') {
        void refreshSegmentJob();
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener(
            'play-bandersnatch',
            onPlayBandersnatchEvent,
        );
    }
});
</script>

<template>
    <TooltipProvider :delay-duration="220" :skip-delay-duration="300">
        <div
            class="bg-background text-foreground selection:bg-primary/30 selection:text-primary relative flex min-h-screen w-full overflow-x-clip font-sans transition-colors duration-300"
            :dir="isRTL ? 'rtl' : 'ltr'"
        >
            <!-- Cinema Ambient Lighting & Crosshair Grid -->
            <AppAmbientBackground />

            <!-- Direct Child 1: Full-Height Sticky Sidebar Column (Desktop) -->
            <Sidebar
                :is-collapsed="isSidebarCollapsed"
                @toggle-collapse="toggleSidebar"
            />

            <!-- Direct Child 2: Content Column Beside Sidebar -->
            <div class="relative z-10 flex min-w-0 flex-1 flex-col">
                <!-- Sticky Floating Header Navbar inside Content Column -->
                <Navbar
                    :is-sidebar-collapsed="isSidebarCollapsed"
                    @toggle-sidebar="toggleSidebar"
                    @open-menu="isMobileMenuOpen = true"
                />

                <!-- Main Content Area -->
                <main
                    class="mx-auto w-full max-w-7xl flex-1 p-4 pb-24 lg:p-6 lg:pb-8"
                    :class="{
                        '3xl:max-w-[1840px] 4xl:max-w-[2240px] 2xl:max-w-[1680px]':
                            isCatalogPage,
                    }"
                >
                    <MotionPage :motion-key="pageTransitionKey">
                        <slot
                            :play="handlePlay"
                            :play-bandersnatch="handlePlayBandersnatch"
                        />
                    </MotionPage>
                </main>

                <!-- Global Cinema Footer (Aligned beside sidebar) -->
                <footer
                    class="border-border/80 bg-background/85 relative z-10 mt-auto border-t px-4 py-6 backdrop-blur-md lg:px-8"
                >
                    <div
                        class="text-muted-foreground mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 text-xs sm:flex-row"
                    >
                        <div class="flex items-center gap-3">
                            <img
                                src="/favicon.svg"
                                alt="Creative Media Hub"
                                class="size-6 shrink-0"
                            />
                            <span
                                class="text-foreground font-bold tracking-wide"
                            >
                                Creative Media Hub
                            </span>
                        </div>
                        <div
                            class="flex items-center gap-2 text-center sm:text-end"
                        >
                            <span class="text-muted-foreground font-medium">
                                {{ t('created_by') }}
                            </span>
                            <span
                                class="bg-primary inline-block size-1.5 animate-pulse rounded-full"
                            ></span>
                        </div>
                    </div>
                </footer>

                <!--
                    Mobile Bottom Dock (floating pill). Lives in the content column on purpose: the
                    column is its own stacking context (z-10), so page modals (z-50) inside it must
                    share that context with the dock (z-40) to cover it.
                -->
                <MobileBottomNav
                    :is-menu-open="isMobileMenuOpen"
                    @open-menu="isMobileMenuOpen = true"
                />
            </div>

            <!-- Mobile Menu Drawer (Slide-in) -->
            <MobileMenuDrawer
                :open="isMobileMenuOpen"
                @update:open="(val) => (isMobileMenuOpen = val)"
            />

            <!-- Black Mirror: Bandersnatch Interactive Experience Player -->
            <BandersnatchPlayer
                v-if="activeBandersnatchEpisode"
                :episode="activeBandersnatchEpisode"
                @close="closeBandersnatch"
            />

            <!-- Global Unified Activity Center Modal -->
            <UnifiedJobCenterModal v-if="isActivityCenterOpen" />

            <!-- Global Cinema Page Transition Island Loader -->
            <PageTransitionLoader />

            <!-- Centralized High-Z-Index Global HUD Toaster -->
            <GlobalToaster />
        </div>
    </TooltipProvider>
</template>
