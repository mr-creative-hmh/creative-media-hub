<script setup lang="ts">
import { ref, computed, type Component } from 'vue';

const { play } = usePlayer();
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { usePlayer } from '@/composables/usePlayer';
import PageBanner from '@/components/common/PageBanner.vue';
import {
    BookOpen,
    Search,
    Sparkles,
    Film,
    Tv,
    FolderSync,
    ScanLine,
    Subtitles,
    Play,
    ShieldCheck,
    Database,
    Layers,
    Sliders,
    Cpu,
    HelpCircle,
    ArrowRight,
    ArrowLeft,
    CheckCircle2,
    Terminal,
    Info,
    ExternalLink,
    Activity,
    HardDrive,
    Network,
    GitBranch,
    RefreshCw,
    Wand2,
    Eye,
    Clock,
    MonitorPlay,
    AlertTriangle,
    FileText,
    Code2,
    Globe,
} from '@lucide/vue';

const { t } = useI18n();

type DocsTab =
    | 'getting_started'
    | 'system_architecture'
    | 'core_processes'
    | 'scanner_vs_organizer'
    | 'metadata_providers'
    | 'player_streaming'
    | 'naming_rules'
    | 'faq';

const activeTab = ref<DocsTab>('system_architecture');
const searchQuery = ref('');

const tabs: { key: DocsTab; icon: Component; nameKey: string }[] = [
    {
        key: 'system_architecture',
        icon: Cpu,
        nameKey: 'docs.tabs.system_architecture',
    },
    {
        key: 'core_processes',
        icon: Activity,
        nameKey: 'docs.tabs.core_processes',
    },
    {
        key: 'getting_started',
        icon: Sparkles,
        nameKey: 'docs.tabs.getting_started',
    },
    {
        key: 'scanner_vs_organizer',
        icon: FolderSync,
        nameKey: 'docs.tabs.scanner_vs_organizer',
    },
    {
        key: 'metadata_providers',
        icon: Database,
        nameKey: 'docs.tabs.metadata_providers',
    },
    {
        key: 'player_streaming',
        icon: Play,
        nameKey: 'docs.tabs.player_streaming',
    },
    {
        key: 'naming_rules',
        icon: Layers,
        nameKey: 'docs.tabs.naming_rules',
    },
    {
        key: 'faq',
        icon: HelpCircle,
        nameKey: 'docs.tabs.faq',
    },
];
const filteredTabs = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return tabs;
    return tabs.filter(
        (tab) =>
            t(tab.nameKey).toLowerCase().includes(q) ||
            tab.key.toLowerCase().includes(q),
    );
});
</script>

<template>
    <div>
        <Head :title="t('docs.architecture_technical_documentation')" />
        <!-- Header PageBanner -->
        <PageBanner
            class="mb-8"
            :icon="BookOpen"
            :title="t('docs.system_architecture_technical_guide')"
            :description="
                t('docs.depth_architectural_specifications_layered_system')
            "
            :badge="t('docs.technical_documentation_v2_0')"
        />

        <!-- Documentation Layout -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
            <!-- Navigation Sidebar -->
            <div class="space-y-2 lg:col-span-1">
                <div
                    class="cf-glass border-border/80 sticky top-24 space-y-2 rounded-3xl border p-4"
                >
                    <div
                        class="border-border/70 text-muted-foreground mb-2 border-b px-3 py-2 text-[10px] font-black tracking-wider uppercase"
                    >
                        {{ t('docs.architectural_chapters') }}
                    </div>

                    <div class="relative mb-2">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            :placeholder="t('docs.filter_chapters')"
                            class="cf-field w-full rounded-xl py-2 ps-9 pe-3 text-xs"
                        />
                    </div>

                    <button
                        v-for="tab in filteredTabs"
                        :key="tab.key"
                        type="button"
                        @click="activeTab = tab.key"
                        class="flex min-h-10 w-full cursor-pointer items-center gap-3 rounded-2xl px-3.5 py-2.5 text-start text-xs font-bold transition"
                        :class="
                            activeTab === tab.key
                                ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                                : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                        "
                    >
                        <component :is="tab.icon" class="h-4 w-4 shrink-0" />
                        <span class="truncate">{{ t(tab.nameKey) }}</span>
                    </button>

                    <div
                        v-if="filteredTabs.length === 0"
                        class="text-muted-foreground px-3 py-4 text-center text-xs"
                    >
                        {{ t('docs.no_matching_chapters') }}
                    </div>

                    <!-- Quick Metadata Studio Link -->
                    <div class="border-border/70 mt-2 border-t pt-4">
                        <Link
                            href="/metadata"
                            class="border-primary/30 bg-primary/10 text-primary hover:bg-primary/20 flex min-h-10 items-center justify-between rounded-2xl border p-3 text-xs font-bold transition"
                        >
                            <span class="flex items-center gap-2">
                                <Wand2 class="h-3.5 w-3.5" />
                                <span>{{ t('docs.fix_match_studio') }}</span>
                            </span>
                            <ExternalLink class="h-3.5 w-3.5" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Content Body Area -->
            <div class="space-y-8 lg:col-span-3">
                <!-- 1. SYSTEM ARCHITECTURE & STRUCTURE TAB -->
                <section
                    v-if="activeTab === 'system_architecture'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Cpu class="text-accent-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t(
                                            'docs.deep_system_architecture_layered_structure',
                                        )
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Clean Layered Architecture • Separation of
                                    Concerns • Service-Oriented Backend
                                </p>
                            </div>
                        </div>

                        <p
                            class="text-foreground/85 text-xs leading-relaxed sm:text-sm"
                        >
                            {{ t('docs.creative_media_hub_follows_strict') }}
                        </p>

                        <!-- ASCII Layer Diagram -->
                        <div
                            class="bg-background/80 border-accent-500/30 text-accent-300 overflow-x-auto rounded-2xl border p-5 font-mono text-[11px] leading-relaxed shadow-inner"
                        >
                            <pre>
+-----------------------------------------------------------------------------------+
|                                PRESENTATION LAYER                                 |
|   Inertia.js + Vue 3.5 SPA • Tailwind CSS v4 • Lucide Icons • HTML5 Cinema Player  |
+-----------------------------------------+-----------------------------------------+
                                          | JSON / Inertia Props
                                          v
+-----------------------------------------------------------------------------------+
|                             HTTP & CONTROLLER LAYER                               |
|   DashboardController • MediaController • SeriesController • CollectionController  |
|   StreamController • MetadataManagementController • PhysicalOrganizerController   |
+-----------------------------------------+-----------------------------------------+
                                          | Domain Calls
                                          v
+-----------------------------------------------------------------------------------+
|                             APPLICATION SERVICE LAYER                             |
|  +--------------------------------+  +------------------------------------------+  |
|  | VirtualLibraryScannerService   |  | SceneNameParserService (Arabic + En)     |  |
|  | - Parallel Directory Traversal |  | - Eastern Numeral Normalization          |  |
|  | - Non-Blocking Batch Queues    |  | - Folder Ancestor Context Inheritance    |  |
|  +--------------------------------+  +------------------------------------------+  |
|  +--------------------------------+  +------------------------------------------+  |
|  | MetadataAggregator (Waterfall) |  | FfmpegLocatorService & Stream Engine     |  |
|  | - TMDb, OMDb, TVMaze, AniList  |  | - HTTP 206 Byte-Range Partial Content    |  |
|  | - Arabic Translation Engine    |  | - Background FastStart Disk Caching      |  |
|  +--------------------------------+  +------------------------------------------+  |
|  +--------------------------------+  +------------------------------------------+  |
|  | EmbeddedSubtitleDetector       |  | PhysicalOrganizerService                 |  |
|  | - FFprobe Stream Analysis      |  | - Zero-Copy NTFS Hardlink Engine         |  |
|  | - WebVTT Conversion Pipeline   |  | - Replay Protection & Conflict Matrix    |  |
|  +--------------------------------+  +------------------------------------------+  |
+-----------------------------------------+-----------------------------------------+
                                          | Eloquent ORM & Storage I/O
                                          v
+-----------------------------------------------------------------------------------+
|                        DOMAIN MODELS & INFRASTRUCTURE LAYER                       |
|   MediaItem • Series • Season • Episode • WatchHistory • Subtitle • Person • Genre |
|   SQLite WAL Engine • FFmpeg/FFprobe CLI • Local Filesystem • External REST APIs  |
+-----------------------------------------------------------------------------------+
                            </pre>
                        </div>

                        <!-- Directory Map Grid -->
                        <div class="space-y-3">
                            <h3
                                class="text-foreground flex items-center gap-2 text-sm font-bold tracking-wider uppercase"
                            >
                                <Layers class="h-4 w-4 text-purple-400" />
                                <span>{{
                                    t(
                                        'docs.module_responsibilities_directory_map',
                                    )
                                }}</span>
                            </h3>

                            <div
                                class="grid grid-cols-1 gap-3 text-xs md:grid-cols-2"
                            >
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <span
                                        class="text-accent-400 block font-mono font-bold"
                                        >app/Services/Scanner/</span
                                    >
                                    <p class="text-foreground/85">
                                        {{
                                            t(
                                                'docs.non_blocking_parallel_directory_crawler',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <span
                                        class="block font-mono font-bold text-purple-400"
                                        >app/Services/Organizer/</span
                                    >
                                    <p class="text-foreground/85">
                                        {{
                                            t(
                                                'docs.intelligent_multi_lingual_scene_parser',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <span
                                        class="text-warning-400 block font-mono font-bold"
                                        >app/Services/Metadata/</span
                                    >
                                    <p class="text-foreground/85">
                                        {{
                                            t(
                                                'docs.metadata_waterfall_aggregator_arabic_translator',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <span
                                        class="text-success-400 block font-mono font-bold"
                                        >app/Services/Subtitles/</span
                                    >
                                    <p class="text-foreground/85">
                                        {{
                                            t(
                                                'docs.embedded_subtitle_stream_extractor_ffprobe',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 2. CORE PROCESSES & PIPELINES TAB -->
                <section
                    v-if="activeTab === 'core_processes'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Activity class="h-6 w-6 text-indigo-400" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t(
                                            'docs.core_processing_pipelines_workflows',
                                        )
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Step-by-step Execution Cycles • Concurrency
                                    Models • Lifecycle Diagrams
                                </p>
                            </div>
                        </div>

                        <!-- Pipeline 1: Arabic & Scene Parser -->
                        <div
                            class="border-border/70 cf-glass space-y-3 rounded-2xl border p-5"
                        >
                            <div class="flex items-center justify-between">
                                <h3
                                    class="text-foreground flex items-center gap-2 text-sm font-bold"
                                >
                                    <span
                                        class="bg-accent-500/20 text-accent-400 flex h-6 w-6 items-center justify-center rounded-lg text-xs font-black"
                                        >1</span
                                    >
                                    <span>{{
                                        t(
                                            'docs.scene_folder_context_parsing_pipeline',
                                        )
                                    }}</span>
                                </h3>
                                <span
                                    class="bg-accent-500/10 text-accent-400 rounded px-2 py-0.5 font-mono text-[10px]"
                                    >SceneNameParserService</span
                                >
                            </div>
                            <p
                                class="text-foreground/85 text-xs leading-relaxed"
                            >
                                {{
                                    t('docs.parses_complex_scene_release_tags')
                                }}
                            </p>
                            <div
                                class="bg-background/80 text-foreground/85 space-y-1 rounded-xl p-3 font-mono text-[11px]"
                            >
                                <div class="text-accent-400 font-bold">
                                    // Raw Filename Input:
                                </div>
                                <div class="text-muted-foreground">
                                    "H:\Series\باب الحارة\الموسم ٢\الحلقة ٠٥
                                    (1080p Web-DL).mkv"
                                </div>
                                <div class="text-success-400 mt-2 font-bold">
                                    // Parsed Domain Structure:
                                </div>
                                <div class="text-success-300">
                                    { title: "باب الحارة", season: 2, episode:
                                    5, resolution: "1080p", audio: "Web-DL" }
                                </div>
                            </div>
                        </div>

                        <!-- Pipeline 2: Hybrid Streaming -->
                        <div
                            class="border-border/70 cf-glass space-y-3 rounded-2xl border p-5"
                        >
                            <div class="flex items-center justify-between">
                                <h3
                                    class="text-foreground flex items-center gap-2 text-sm font-bold"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-lg bg-indigo-500/20 text-xs font-black text-indigo-400"
                                        >2</span
                                    >
                                    <span>{{
                                        t(
                                            'docs.hybrid_byte_range_remuxing_pipeline',
                                        )
                                    }}</span>
                                </h3>
                                <span
                                    class="rounded bg-indigo-500/10 px-2 py-0.5 font-mono text-[10px] text-indigo-400"
                                    >StreamController</span
                                >
                            </div>
                            <p
                                class="text-foreground/85 text-xs leading-relaxed"
                            >
                                {{
                                    t(
                                        'docs.inspects_media_container_codecs_compatible',
                                    )
                                }}
                            </p>
                        </div>

                        <!-- Pipeline 3: Boxsets & Collections -->
                        <div
                            class="border-border/70 cf-glass space-y-3 rounded-2xl border p-5"
                        >
                            <div class="flex items-center justify-between">
                                <h3
                                    class="text-foreground flex items-center gap-2 text-sm font-bold"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-lg bg-purple-500/20 text-xs font-black text-purple-400"
                                        >3</span
                                    >
                                    <span>{{
                                        t(
                                            'docs.franchise_boxset_clustering_pipeline',
                                        )
                                    }}</span>
                                </h3>
                                <span
                                    class="rounded bg-purple-500/10 px-2 py-0.5 font-mono text-[10px] text-purple-400"
                                    >CollectionController</span
                                >
                            </div>
                            <p
                                class="text-foreground/85 text-xs leading-relaxed"
                            >
                                {{
                                    t(
                                        'docs.clusters_franchise_installments_automatically_via',
                                    )
                                }}
                            </p>
                        </div>

                        <!-- Pipeline 4: Zero-Copy Hardlink Organizer -->
                        <div
                            class="border-border/70 cf-glass space-y-3 rounded-2xl border p-5"
                        >
                            <div class="flex items-center justify-between">
                                <h3
                                    class="text-foreground flex items-center gap-2 text-sm font-bold"
                                >
                                    <span
                                        class="bg-success-500/20 text-success-400 flex h-6 w-6 items-center justify-center rounded-lg text-xs font-black"
                                        >4</span
                                    >
                                    <span>{{
                                        t(
                                            'docs.zero_copy_ntfs_hardlink_organizer',
                                        )
                                    }}</span>
                                </h3>
                                <span
                                    class="bg-success-500/10 text-success-400 rounded px-2 py-0.5 font-mono text-[10px]"
                                    >PhysicalOrganizerService</span
                                >
                            </div>
                            <p
                                class="text-foreground/85 text-xs leading-relaxed"
                            >
                                {{
                                    t(
                                        'docs.restructures_media_into_standard_directory',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- 3. GETTING STARTED & SETUP TAB -->
                <section
                    v-if="activeTab === 'getting_started'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Sparkles class="text-accent-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{ t('docs.getting_started_system_setup') }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Installation • Environment Config • Desktop
                                    App Build
                                </p>
                            </div>
                        </div>

                        <div
                            class="text-foreground/85 space-y-4 text-xs sm:text-sm"
                        >
                            <h3
                                class="text-foreground text-sm font-bold tracking-wider uppercase"
                            >
                                {{ t('docs.system_prerequisites') }}
                            </h3>
                            <ul
                                class="text-foreground/85 list-inside list-disc space-y-1.5"
                            >
                                <li>
                                    <strong>PHP 8.2+</strong> (with extensions:
                                    pdo_sqlite, curl, mbstring, fileinfo, gd)
                                </li>
                                <li><strong>Node.js 20+ & npm</strong></li>
                                <li><strong>Composer 2.x</strong></li>
                                <li>
                                    <strong>FFmpeg / FFprobe</strong>
                                    (automatically located in PATH or
                                    storage/bin)
                                </li>
                            </ul>

                            <h3
                                class="text-foreground pt-4 text-sm font-bold tracking-wider uppercase"
                            >
                                {{ t('docs.installation_commands') }}
                            </h3>
                            <div
                                class="border-border/70 bg-background/80 text-accent-300 space-y-2 rounded-2xl border p-4 font-mono text-xs"
                            >
                                <div>composer install</div>
                                <div>npm install</div>
                                <div>php artisan migrate</div>
                                <div>npm run build</div>
                                <div>
                                    npm run desktop:build
                                    <span class="text-slate-500"
                                        >// Builds standalone Windows .exe</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 4. SCANNER VS ORGANIZER TAB -->
                <section
                    v-if="activeTab === 'scanner_vs_organizer'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <FolderSync class="text-accent-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t(
                                            'docs.virtual_scanner_vs_physical_organizer',
                                        )
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Virtual In-Memory Indexing vs Physical
                                    Zero-Copy Hardlink Relocation
                                </p>
                            </div>
                        </div>

                        <div
                            class="grid grid-cols-1 gap-4 text-xs md:grid-cols-2"
                        >
                            <div
                                class="border-accent-500/20 bg-accent-500/5 space-y-2 rounded-2xl border p-5"
                            >
                                <h4
                                    class="text-accent-400 flex items-center gap-2 text-sm font-bold"
                                >
                                    <ScanLine class="h-4 w-4" />
                                    <span>{{
                                        t('docs.virtual_scanner_read_only')
                                    }}</span>
                                </h4>
                                <p class="text-foreground/85 leading-relaxed">
                                    {{
                                        t(
                                            'docs.reads_directories_stores_metadata_into',
                                        )
                                    }}
                                </p>
                            </div>

                            <div
                                class="space-y-2 rounded-2xl border border-purple-500/20 bg-purple-500/5 p-5"
                            >
                                <h4
                                    class="flex items-center gap-2 text-sm font-bold text-purple-400"
                                >
                                    <FolderSync class="h-4 w-4" />
                                    <span>{{
                                        t('docs.physical_hardlink_organizer')
                                    }}</span>
                                </h4>
                                <p class="text-foreground/85 leading-relaxed">
                                    {{
                                        t(
                                            'docs.creates_zero_copy_ntfs_hardlinks',
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 5. METADATA PROVIDERS TAB -->
                <section
                    v-if="activeTab === 'metadata_providers'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Database class="text-warning-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{ t('docs.metadata_waterfall_providers') }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Hierarchical Resolution • Arabic Translation
                                    • Fallback Cascades
                                </p>
                            </div>
                        </div>

                        <div class="space-y-3 text-xs">
                            <div
                                class="border-border/70 cf-glass flex items-center justify-between gap-4 rounded-2xl border p-4"
                            >
                                <div>
                                    <h4 class="text-foreground font-bold">
                                        1. The Movie Database (TMDb)
                                    </h4>
                                    <p class="text-muted-foreground">
                                        Primary provider for official posters,
                                        backdrops, cast, genres, and
                                        collections.
                                    </p>
                                </div>
                                <span
                                    class="bg-accent-500/20 text-accent-300 rounded-xl px-2.5 py-1 text-[10px] font-bold"
                                    >Primary API</span
                                >
                            </div>

                            <div
                                class="border-border/70 cf-glass flex items-center justify-between gap-4 rounded-2xl border p-4"
                            >
                                <div>
                                    <h4 class="text-foreground font-bold">
                                        2. Open Movie Database (OMDb / IMDb)
                                    </h4>
                                    <p class="text-muted-foreground">
                                        Enriches exact IMDb ratings, Metascores,
                                        age ratings, and awards.
                                    </p>
                                </div>
                                <span
                                    class="bg-warning-500/20 text-warning-300 rounded-xl px-2.5 py-1 text-[10px] font-bold"
                                    >IMDb Scores</span
                                >
                            </div>

                            <div
                                class="border-border/70 cf-glass flex items-center justify-between gap-4 rounded-2xl border p-4"
                            >
                                <div>
                                    <h4 class="text-foreground font-bold">
                                        3. AniList GraphQL
                                    </h4>
                                    <p class="text-muted-foreground">
                                        Japanese anime specialist for romaji
                                        titles, episode schedules, and studios.
                                    </p>
                                </div>
                                <span
                                    class="rounded-xl bg-purple-500/20 px-2.5 py-1 text-[10px] font-bold text-purple-300"
                                    >Anime Engine</span
                                >
                            </div>

                            <div
                                class="border-border/70 cf-glass flex items-center justify-between gap-4 rounded-2xl border p-4"
                            >
                                <div>
                                    <h4 class="text-foreground font-bold">
                                        4. Arabic Translation Waterfall
                                    </h4>
                                    <p class="text-muted-foreground">
                                        Translates overviews, titles, and tags
                                        into clean Arabic automatically.
                                    </p>
                                </div>
                                <span
                                    class="bg-success-500/20 text-success-300 rounded-xl px-2.5 py-1 text-[10px] font-bold"
                                    >Bilingual Hub</span
                                >
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 6. PLAYER & STREAMING TAB -->
                <section
                    v-if="activeTab === 'player_streaming'"
                    class="space-y-6"
                >
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Play class="text-accent-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t('docs.cinema_player_streaming_engine')
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Byte-Range HTTP 206 • WebVTT Subtitles •
                                    Audio Track Selection
                                </p>
                            </div>
                        </div>

                        <div
                            class="text-foreground/85 space-y-4 text-xs sm:text-sm"
                        >
                            <p class="leading-relaxed">
                                {{
                                    t(
                                        'docs.features_rich_keyboard_shortcuts_smart',
                                    )
                                }}
                            </p>

                            <div
                                class="grid grid-cols-2 gap-3 pt-2 font-mono text-xs sm:grid-cols-4"
                            >
                                <div
                                    class="border-border/70 bg-background/80 rounded-xl border p-3 text-center"
                                >
                                    <div class="text-accent-400 font-bold">
                                        Space / K
                                    </div>
                                    <div
                                        class="text-muted-foreground text-[10px]"
                                    >
                                        {{ t('docs.play_pause') }}
                                    </div>
                                </div>
                                <div
                                    class="border-border/70 bg-background/80 rounded-xl border p-3 text-center"
                                >
                                    <div class="text-accent-400 font-bold">
                                        F
                                    </div>
                                    <div
                                        class="text-muted-foreground text-[10px]"
                                    >
                                        {{ t('docs.fullscreen') }}
                                    </div>
                                </div>
                                <div
                                    class="border-border/70 bg-background/80 rounded-xl border p-3 text-center"
                                >
                                    <div class="text-accent-400 font-bold">
                                        Left / Right
                                    </div>
                                    <div
                                        class="text-muted-foreground text-[10px]"
                                    >
                                        {{ t('docs.seek_5s') }}
                                    </div>
                                </div>
                                <div
                                    class="border-border/70 bg-background/80 rounded-xl border p-3 text-center"
                                >
                                    <div class="text-accent-400 font-bold">
                                        M
                                    </div>
                                    <div
                                        class="text-muted-foreground text-[10px]"
                                    >
                                        {{ t('docs.mute_audio') }}
                                    </div>
                                </div>
                            </div>

                            <!-- Advanced Features List -->
                            <div
                                class="grid grid-cols-1 gap-3 pt-3 md:grid-cols-3"
                            >
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <div
                                        class="text-accent-400 text-xs font-bold"
                                    >
                                        {{
                                            t('docs.zero_cpu_direct_streaming')
                                        }}
                                    </div>
                                    <p
                                        class="text-muted-foreground text-[11px]"
                                    >
                                        {{
                                            t(
                                                'docs.hardware_accelerated_http_206_streaming',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <div
                                        class="text-xs font-bold text-purple-400"
                                    >
                                        {{
                                            t('docs.subtitle_typography_studio')
                                        }}
                                    </div>
                                    <p
                                        class="text-muted-foreground text-[11px]"
                                    >
                                        {{
                                            t(
                                                'docs.native_cairo_jakarta_fonts_high',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                                >
                                    <div
                                        class="text-success-400 text-xs font-bold"
                                    >
                                        {{ t('docs.media_cache_maintenance') }}
                                    </div>
                                    <p
                                        class="text-muted-foreground text-[11px]"
                                    >
                                        {{
                                            t(
                                                'docs.real_time_cache_monitoring_1',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 7. NAMING RULES TAB -->
                <section v-if="activeTab === 'naming_rules'" class="space-y-6">
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <Layers class="h-6 w-6 text-purple-400" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t(
                                            'docs.scene_naming_rules_arabic_patterns',
                                        )
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Naming Standards • Eastern Numerals • Folder
                                    Context Resolution
                                </p>
                            </div>
                        </div>

                        <div
                            class="text-foreground/85 space-y-4 text-xs sm:text-sm"
                        >
                            <p class="leading-relaxed">
                                {{ t('docs.while_engine_handles_almost_any') }}
                            </p>

                            <div class="space-y-2 font-mono text-xs">
                                <div
                                    class="bg-background/80 border-success-500/30 rounded-xl border p-3"
                                >
                                    <span
                                        class="text-success-400 block font-bold"
                                        >// Movies Standard:</span
                                    >
                                    <span class="text-foreground/85"
                                        >Movies/Inception (2010)/Inception
                                        (2010) [1080p Bluray].mkv</span
                                    >
                                </div>
                                <div
                                    class="bg-background/80 border-accent-500/30 rounded-xl border p-3"
                                >
                                    <span class="text-accent-400 font-bold"
                                        >// TV Series Standard:</span
                                    >
                                    <span class="text-foreground/85"
                                        >Series/Breaking Bad/Season 01/Breaking
                                        Bad S01E01.mkv</span
                                    >
                                </div>
                                <div
                                    class="bg-background/80 rounded-xl border border-purple-500/30 p-3"
                                >
                                    <span class="font-bold text-purple-400"
                                        >// Arabic TV Series Pattern:</span
                                    >
                                    <span class="text-foreground/85"
                                        >Series/الاختيار/الموسم 1/الاختيار الحلقة
                                        01.mp4</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 8. FAQ TAB -->
                <section v-if="activeTab === 'faq'" class="space-y-6">
                    <div
                        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
                    >
                        <div
                            class="border-border/70 flex items-center gap-3 border-b pb-4"
                        >
                            <HelpCircle class="text-warning-400 h-6 w-6" />
                            <div>
                                <h2
                                    class="text-foreground text-xl font-black sm:text-2xl"
                                >
                                    {{
                                        t('docs.faq_technical_troubleshooting')
                                    }}
                                </h2>
                                <p class="text-muted-foreground text-xs">
                                    Common Questions • FFmpeg Setup • Error
                                    Resolution
                                </p>
                            </div>
                        </div>

                        <div
                            class="text-foreground/85 space-y-3 text-xs sm:text-sm"
                        >
                            <div
                                class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                            >
                                <h4 class="text-foreground text-xs font-bold">
                                    {{ t('docs.q_what_should_i_do') }}
                                </h4>
                                <p
                                    class="text-muted-foreground text-xs leading-relaxed"
                                >
                                    {{
                                        t(
                                            'docs.open_metadata_studio_metadata_click',
                                        )
                                    }}
                                </p>
                            </div>

                            <div
                                class="border-border/70 cf-glass space-y-1.5 rounded-2xl border p-4"
                            >
                                <h4 class="text-foreground text-xs font-bold">
                                    {{
                                        t(
                                            'docs.q_does_physical_organizer_duplicate',
                                        )
                                    }}
                                </h4>
                                <p
                                    class="text-muted-foreground text-xs leading-relaxed"
                                >
                                    {{ t('docs.no_system_creates_zero_copy') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Footer Engineering Credits -->
                <div
                    class="border-border/70 cf-glass text-muted-foreground rounded-2xl border p-4 text-center text-xs"
                >
                    <span class="text-foreground/85 font-bold"
                        >Creative Media Hub</span
                    >
                    —
                    {{ t('docs.engineered_developed_eng_hasan_mohammad') }}
                </div>
            </div>
        </div>
    </div>
</template>
