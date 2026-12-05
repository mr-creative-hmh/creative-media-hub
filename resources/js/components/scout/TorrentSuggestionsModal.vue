<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    download as scoutDownload,
    torrents as scoutTorrents,
} from '@/routes/api/scout';
import type { DownloadStartedPayload, ScoutItem, TorrentResult } from './types';
import {
    X,
    Download,
    Check,
    AlertCircle,
    Loader2,
    Sparkles,
    HardDrive,
    FolderSync,
    ShieldCheck,
    ArrowUpRight,
    Film,
    Tv,
    Zap,
    AlertTriangle,
    CheckCircle2,
    ShieldAlert,
    ArrowDownUp,
    Copy,
    ExternalLink,
    Layers,
    Volume2,
    Subtitles,
    Minus,
    Plus,
    Search,
    RefreshCw,
} from '@lucide/vue';

const props = defineProps<{
    isOpen: boolean;
    gapItem: ScoutItem | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'downloadStarted', payload: DownloadStartedPayload): void;
}>();

const { t, isRTL } = useI18n();

const loading = ref(false);
const torrents = ref<TorrentResult[]>([]);
const selectedQuality = ref<string>('all');
const hideZeroSeeds = ref<boolean>(true);
const cleanOnly = ref<boolean>(true);
const autoOrganize = ref<boolean>(true);
const downloadingHash = ref<string | null>(null);
const downloadedHashes = ref<Record<string, boolean>>({});
const errorMessage = ref<string | null>(null);
const zeroSeedWarningTorrent = ref<TorrentResult | null>(null);
const copiedHash = ref<string | null>(null);
const customQuery = ref<string>('');

const isSeriesLike = computed(() => {
    return (
        props.gapItem?.type === 'episode' ||
        props.gapItem?.type === 'season' ||
        props.gapItem?.type === 'series' ||
        props.gapItem?.type === 'tv'
    );
});

const searchMode = ref<'episode' | 'season'>('episode');
const currentSeason = ref<number>(1);
const currentEpisode = ref<number>(1);

const initModal = (item: ScoutItem) => {
    if (!item) return;

    if (
        item.type === 'season' ||
        (item.season_number && !item.episode_number)
    ) {
        searchMode.value = 'season';
    } else if (item.type === 'episode' || item.episode_number) {
        searchMode.value = 'episode';
    } else if (item.type === 'series' || item.type === 'tv') {
        searchMode.value = 'season';
    } else {
        searchMode.value = 'episode';
    }

    currentSeason.value = Math.max(1, Number(item.season_number || 1));
    currentEpisode.value = Math.max(1, Number(item.episode_number || 1));

    const defaultTitle =
        item.original_title ||
        item.original_name ||
        item.title ||
        item.name ||
        item.movie_title ||
        item.series_title ||
        '';
    customQuery.value = defaultTitle;

    if (item.upgrade_mode || item.clean_only) {
        cleanOnly.value = true;
    }

    fetchTorrents();
};

onMounted(() => {
    if (props.isOpen && props.gapItem) {
        initModal(props.gapItem);
    }
});

watch(
    [() => props.isOpen, () => props.gapItem],
    ([newOpen, newItem]) => {
        if (newOpen && newItem) {
            initModal(newItem);
        } else if (!newOpen) {
            torrents.value = [];
            selectedQuality.value = 'all';
            errorMessage.value = null;
            zeroSeedWarningTorrent.value = null;
            customQuery.value = '';
        }
    },
    { immediate: true },
);

const copyMagnet = async (torrent: TorrentResult) => {
    if (!torrent.magnet_url) return;
    try {
        await navigator.clipboard.writeText(torrent.magnet_url);
        copiedHash.value = torrent.info_hash ?? null;
        setTimeout(() => {
            if (copiedHash.value === torrent.info_hash) {
                copiedHash.value = null;
            }
        }, 2500);
    } catch (err) {
        console.error('Failed to copy magnet:', err);
    }
};

const qualities = ['all', '4K', '1080p', '720p'];

const getSeeds = (t: TorrentResult): number => {
    return Number(t.seeders ?? t.seeds ?? 0);
};

const getPeers = (t: TorrentResult): number => {
    return Number(t.leechers ?? t.peers ?? 0);
};

const getSource = (t: TorrentResult): string => {
    return String(t.source ?? t.source_indexer ?? 'Web Tracker');
};

const fetchTorrents = async () => {
    if (!props.gapItem) return;
    loading.value = true;
    errorMessage.value = null;
    torrents.value = [];

    try {
        const isEp = isSeriesLike.value && searchMode.value === 'episode';
        const isSeas = isSeriesLike.value && searchMode.value === 'season';

        let effectiveType = isEp
            ? 'episode'
            : isSeas
              ? 'season'
              : props.gapItem.type || 'movie';
        if (effectiveType === 'tv') {
            effectiveType = 'series';
        }
        const effectiveTitle =
            customQuery.value.trim() ||
            props.gapItem.original_title ||
            props.gapItem.original_name ||
            props.gapItem.title ||
            props.gapItem.name ||
            props.gapItem.movie_title ||
            props.gapItem.series_title;

        const yearVal = props.gapItem.release_year || props.gapItem.year;
        const params: Record<string, string | number | undefined> = {
            type: effectiveType,
            title: effectiveTitle,
            imdb_id: props.gapItem.imdb_id,
            tmdb_id: props.gapItem.tmdb_id,
        };

        const origTitle =
            props.gapItem.original_title || props.gapItem.original_name;
        if (origTitle && origTitle !== effectiveTitle) {
            params.original_title = origTitle;
        }

        if (yearVal) {
            params.year = yearVal;
        }
        if (props.gapItem.is_animated !== undefined) {
            params.is_animated = props.gapItem.is_animated ? 1 : 0;
        }

        if (isEp) {
            params.season = currentSeason.value;
            params.episode = currentEpisode.value;
        } else if (isSeas) {
            params.season = currentSeason.value;
        }

        if (
            cleanOnly.value ||
            props.gapItem?.upgrade_mode ||
            props.gapItem?.clean_only
        ) {
            params.clean_only = 1;
        }

        const query: Record<string, string | number> = {};
        Object.entries(params).forEach(([k, v]) => {
            if (v !== null && v !== undefined && v !== '') {
                query[k] = v;
            }
        });

        const data = await api.get<{ torrents?: TorrentResult[] }>(
            scoutTorrents(),
            { query },
        );
        torrents.value = data.torrents || [];
    } catch (err) {
        if (isHttpError(err)) {
            errorMessage.value =
                err.data?.message || t('scout.indexer_search_server_error');
        } else {
            errorMessage.value =
                err instanceof Error && err.message
                    ? err.message
                    : t('scout.torrent_search_failed');
        }
    } finally {
        loading.value = false;
    }
};

const setMode = (mode: 'episode' | 'season') => {
    if (searchMode.value !== mode) {
        searchMode.value = mode;
        fetchTorrents();
    }
};

const adjustSeason = (delta: number) => {
    const next = Math.max(1, currentSeason.value + delta);
    if (next !== currentSeason.value) {
        currentSeason.value = next;
        fetchTorrents();
    }
};

const adjustEpisode = (delta: number) => {
    const next = Math.max(1, currentEpisode.value + delta);
    if (next !== currentEpisode.value) {
        currentEpisode.value = next;
        fetchTorrents();
    }
};

const filteredTorrents = computed(() => {
    let list = torrents.value;

    if (selectedQuality.value !== 'all') {
        list = list.filter((t) => t.resolution === selectedQuality.value);
    }

    if (hideZeroSeeds.value) {
        const withSeeds = list.filter((t) => getSeeds(t) > 0);
        if (withSeeds.length > 0) {
            list = withSeeds;
        }
    }

    return list;
});

const handleDownloadClick = (torrent: TorrentResult) => {
    if (getSeeds(torrent) === 0) {
        zeroSeedWarningTorrent.value = torrent;
    } else {
        startDownload(torrent);
    }
};

const confirmZeroSeedDownload = () => {
    if (zeroSeedWarningTorrent.value) {
        const tor = zeroSeedWarningTorrent.value;
        zeroSeedWarningTorrent.value = null;
        startDownload(tor);
    }
};

const startDownload = async (torrent: TorrentResult) => {
    if (!props.gapItem || !torrent.magnet_url) return;
    downloadingHash.value = torrent.info_hash ?? null;
    errorMessage.value = null;

    try {
        const mediaType = isSeriesLike.value ? 'series' : 'movie';
        const metadata: Record<string, unknown> = {
            gap_id: props.gapItem.id,
            auto_organize: autoOrganize.value,
        };

        if (mediaType === 'series') {
            metadata.series_title =
                props.gapItem.series_title || props.gapItem.title;
            metadata.series_id =
                props.gapItem.series_id || props.gapItem.local_id;
            metadata.season_number = currentSeason.value;
            metadata.is_season_pack = searchMode.value === 'season';
            if (searchMode.value === 'episode') {
                metadata.episode_number = currentEpisode.value;
                metadata.episode_title =
                    props.gapItem.episode_title ||
                    `Episode ${currentEpisode.value}`;
            }
            metadata.resolution = torrent.resolution;
        } else {
            metadata.movie_title =
                props.gapItem.movie_title || props.gapItem.title;
            metadata.release_year =
                props.gapItem.release_year || props.gapItem.year;
            metadata.collection_name = props.gapItem.collection_name;
            metadata.collection_id = props.gapItem.collection_id;
        }

        const data = await api.post<{
            success?: boolean;
            download_id?: number | string;
        }>(scoutDownload(), {
            title: torrent.title,
            magnet_url: torrent.magnet_url,
            media_type: mediaType,
            auto_organize: autoOrganize.value,
            info_hash: torrent.info_hash,
            metadata,
        });

        if (data.success) {
            if (torrent.info_hash) {
                downloadedHashes.value[torrent.info_hash] = true;
            }
            if (typeof window !== 'undefined') {
                window.dispatchEvent(new CustomEvent('downloads:refresh'));
            }
            emit('downloadStarted', {
                gapItem: props.gapItem,
                downloadId: data.download_id,
                title: torrent.title,
            });
        }
    } catch (err) {
        errorMessage.value =
            err instanceof Error && err.message
                ? err.message
                : t('scout.queue_download_failed');
    } finally {
        downloadingHash.value = null;
    }
};
</script>

<template>
    <div
        v-if="isOpen"
        class="animate-fade-in fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
        :dir="isRTL ? 'rtl' : 'ltr'"
        @click.self="emit('close')"
    >
        <div
            class="cf-glass-elevated border-border/80 relative flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-3xl border shadow-2xl"
        >
            <!-- Ambient Glow Background -->
            <div
                class="bg-primary/10 pointer-events-none absolute -start-24 -top-24 size-96 rounded-full blur-3xl"
            ></div>
            <div
                class="bg-primary/8 pointer-events-none absolute -end-24 -bottom-24 size-96 rounded-full blur-3xl"
            ></div>

            <!-- Header Section -->
            <div
                class="border-border/70 bg-card/50 relative z-10 flex items-start justify-between border-b p-6"
            >
                <div class="flex items-start gap-4">
                    <img
                        v-if="
                            gapItem?.still_path ||
                            gapItem?.poster_path ||
                            gapItem?.series_poster
                        "
                        :src="
                            gapItem?.still_path ||
                            gapItem?.poster_path ||
                            gapItem?.series_poster
                        "
                        class="h-24 w-16 shrink-0 rounded-2xl border border-white/10 object-cover shadow-lg"
                        alt="Poster"
                        loading="lazy"
                        @error="
                            (e: Event) =>
                                ((e.target as HTMLElement).style.display =
                                    'none')
                        "
                    />
                    <div
                        v-else
                        class="bg-surface-overlay text-ink-faint flex h-24 w-16 shrink-0 items-center justify-center rounded-2xl border border-white/10"
                    >
                        <Film
                            v-if="
                                gapItem?.type === 'collection_movie' ||
                                gapItem?.type === 'movie'
                            "
                            class="h-8 w-8"
                        />
                        <Tv v-else class="h-8 w-8" />
                    </div>

                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-black"
                            >
                                <Sparkles class="h-3 w-3" />
                                <span>{{
                                    isSeriesLike
                                        ? searchMode === 'episode'
                                            ? `S${String(currentSeason).padStart(2, '0')}E${String(currentEpisode).padStart(2, '0')}`
                                            : `Season ${currentSeason} Pack`
                                        : gapItem?.collection_name ||
                                          t('scout.movie_2')
                                }}</span>
                            </span>
                            <!-- Animated vs Live-Action Badge -->
                            <span
                                v-if="gapItem?.is_animated"
                                class="border-success-500/30 bg-success-500/20 text-success-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-black"
                            >
                                <span>🎨 {{ t('scout.animated_3') }}</span>
                            </span>
                            <span
                                v-else-if="gapItem?.is_animated === false"
                                class="border-warning-500/30 bg-warning-500/20 text-warning-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-black"
                            >
                                <span>🎭 {{ t('scout.live_action_3') }}</span>
                            </span>
                            <span
                                v-if="
                                    gapItem?.air_date ||
                                    gapItem?.release_year ||
                                    gapItem?.year
                                "
                                class="text-muted-foreground rounded-md border border-white/10 bg-white/5 px-2 py-0.5 text-xs font-semibold"
                            >
                                {{
                                    gapItem?.release_year ||
                                    gapItem?.year ||
                                    gapItem?.air_date
                                }}
                            </span>
                            <span
                                v-if="gapItem?.part_number"
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 rounded-md border px-2 py-0.5 text-xs font-bold"
                            >
                                {{
                                    t('scout.part_number', {
                                        number: gapItem.part_number,
                                    })
                                }}
                            </span>
                        </div>

                        <h2 class="text-xl leading-tight font-black text-white">
                            {{
                                gapItem?.series_title ||
                                gapItem?.movie_title ||
                                gapItem?.title ||
                                gapItem?.name ||
                                gapItem?.original_title ||
                                gapItem?.original_name
                            }}
                        </h2>

                        <p
                            v-if="
                                gapItem?.episode_title &&
                                searchMode === 'episode'
                            "
                            class="text-ink-soft text-xs font-medium"
                        >
                            {{
                                isRTL && gapItem?.episode_title_ar
                                    ? gapItem.episode_title_ar
                                    : gapItem.episode_title
                            }}
                        </p>
                        <p
                            v-else-if="
                                gapItem?.collection_name &&
                                gapItem?.type === 'collection_movie'
                            "
                            class="text-muted-foreground text-xs"
                        >
                            {{
                                t('scout.franchise_name', {
                                    name: gapItem.collection_name,
                                })
                            }}
                        </p>

                        <!-- Series Specific: Switcher Between Episode & Season Pack -->
                        <div
                            v-if="isSeriesLike"
                            class="flex flex-wrap items-center gap-2.5 pt-1"
                        >
                            <!-- Toggle Mode -->
                            <div
                                class="inline-flex rounded-xl border border-white/10 bg-black/60 p-0.5 shadow-inner"
                            >
                                <button
                                    type="button"
                                    @click="setMode('episode')"
                                    :class="[
                                        'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-black transition',
                                        searchMode === 'episode'
                                            ? 'bg-warning-500 shadow-warning-500/20 text-surface shadow-md'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Sparkles class="h-3 w-3" />
                                    <span>{{
                                        t('scout.specific_episode')
                                    }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="setMode('season')"
                                    :class="[
                                        'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-black transition',
                                        searchMode === 'season'
                                            ? 'bg-accent-500 shadow-accent-500/20 text-white shadow-md'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Layers class="h-3 w-3" />
                                    <span>{{
                                        t('scout.season_pack_full')
                                    }}</span>
                                </button>
                            </div>

                            <!-- Season Picker -->
                            <div
                                class="flex items-center gap-1.5 rounded-xl border border-white/10 bg-black/50 px-2 py-0.5 text-xs"
                            >
                                <span
                                    class="text-muted-foreground text-xs font-semibold"
                                    >{{ t('scout.season') }}:</span
                                >
                                <button
                                    :aria-label="t('common.decrease')"
                                    @click="adjustSeason(-1)"
                                    class="text-ink-soft flex h-5 w-5 cursor-pointer items-center justify-center rounded hover:bg-white/10"
                                >
                                    <Minus class="h-3 w-3" />
                                </button>
                                <span
                                    class="w-4 text-center font-black text-white"
                                    >{{ currentSeason }}</span
                                >
                                <button
                                    :aria-label="t('common.increase')"
                                    @click="adjustSeason(1)"
                                    class="text-ink-soft flex h-5 w-5 cursor-pointer items-center justify-center rounded hover:bg-white/10"
                                >
                                    <Plus class="h-3 w-3" />
                                </button>
                            </div>

                            <!-- Episode Picker (only in episode mode) -->
                            <div
                                v-if="searchMode === 'episode'"
                                class="flex items-center gap-1.5 rounded-xl border border-white/10 bg-black/50 px-2 py-0.5 text-xs"
                            >
                                <span
                                    class="text-muted-foreground text-xs font-semibold"
                                    >{{ t('scout.ep') }}:</span
                                >
                                <button
                                    :aria-label="t('common.decrease')"
                                    @click="adjustEpisode(-1)"
                                    class="text-ink-soft flex h-5 w-5 cursor-pointer items-center justify-center rounded hover:bg-white/10"
                                >
                                    <Minus class="h-3 w-3" />
                                </button>
                                <span
                                    class="text-warning-400 w-5 text-center font-black"
                                    >{{ currentEpisode }}</span
                                >
                                <button
                                    :aria-label="t('common.increase')"
                                    @click="adjustEpisode(1)"
                                    class="text-ink-soft flex h-5 w-5 cursor-pointer items-center justify-center rounded hover:bg-white/10"
                                >
                                    <Plus class="h-3 w-3" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <button
                    :aria-label="t('common.close')"
                    @click="emit('close')"
                    class="text-muted-foreground cursor-pointer rounded-xl p-2 transition-colors hover:bg-white/10 hover:text-white"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Quality Upgrade Mode Notice Banner -->
            <div
                v-if="gapItem?.upgrade_mode"
                class="border-warning-500/30 from-warning-500/15 via-danger-500/15 to-accent-500/15 relative z-10 mx-6 mt-4 flex items-start justify-between gap-3 rounded-2xl border bg-gradient-to-r p-4 text-xs shadow-lg"
            >
                <div class="flex items-start gap-3">
                    <div
                        class="border-warning-500/40 bg-warning-500/20 text-warning-400 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border"
                    >
                        <Sparkles class="h-4 w-4" />
                    </div>
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded-full border px-2.5 py-0.5 text-[11px] font-black tracking-wider uppercase"
                                :class="
                                    gapItem?.upgrade_category === 'poor_quality'
                                        ? 'border-danger-500/30 bg-danger-500/20 text-danger-300'
                                        : 'border-warning-500/30 bg-warning-500/20 text-warning-300'
                                "
                            >
                                {{
                                    gapItem?.upgrade_category === 'poor_quality'
                                        ? t('scout.replace_low_quality_rip')
                                        : t('scout.sub_720p_upgrade')
                                }}
                            </span>
                            <span
                                v-if="gapItem?.current_resolution"
                                class="text-ink-soft text-xs font-bold"
                            >
                                {{ t('scout.current_in_library') }}
                                <span class="text-warning-400 font-black">{{
                                    gapItem?.current_resolution
                                }}</span>
                            </span>
                            <span
                                v-if="gapItem?.badge_en"
                                class="border-danger-500/30 bg-danger-500/20 text-danger-300 rounded-md border px-2 py-0.5 text-[11px] font-bold"
                            >
                                {{
                                    isRTL && gapItem?.badge_ar
                                        ? gapItem.badge_ar
                                        : gapItem.badge_en
                                }}
                            </span>
                        </div>
                        <p class="text-ink-soft text-xs">
                            <span class="font-bold text-white">{{
                                t('scout.target')
                            }}</span>
                            {{
                                t(
                                    'scout.finding_clean_1080p_4k_web_dl_or_bluray',
                                )
                            }}
                        </p>
                        <p
                            v-if="gapItem?.evidence"
                            class="text-muted-foreground font-mono text-xs"
                        >
                            {{ t('scout.forensic_note') }}
                            {{ gapItem.evidence }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Seeders & Download Speed Guidance Banner -->
            <div
                class="border-accent-500/20 bg-surface/70 relative z-10 mx-6 mt-4 flex flex-col items-start justify-between gap-3 rounded-2xl border p-3.5 text-xs md:flex-row md:items-center"
            >
                <div class="flex items-center gap-2.5">
                    <div
                        class="border-accent-500/30 bg-accent-500/10 text-accent-400 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border"
                    >
                        <Zap class="h-4 w-4" />
                    </div>
                    <div>
                        <h4
                            class="flex items-center gap-1.5 font-bold text-white"
                        >
                            <span>{{
                                t('scout.seeders_download_speed_guide')
                            }}</span>
                            <span
                                class="border-accent-500/20 bg-accent-500/10 text-accent-400 rounded border px-1.5 py-0.5 text-[11px] font-normal"
                            >
                                {{ t('scout.sorted_by_highest_seeds') }}
                            </span>
                        </h4>
                        <p class="text-muted-foreground text-xs">
                            {{
                                isSeriesLike
                                    ? searchMode === 'episode'
                                        ? t('scout.strict_episode_search', {
                                              code: `S${String(currentSeason).padStart(2, '0')}E${String(currentEpisode).padStart(2, '0')}`,
                                          })
                                        : t('scout.strict_season_search', {
                                              season: currentSeason,
                                          })
                                    : t(
                                          'scout.choose_torrents_with_5_seeders_for_high',
                                      )
                            }}
                        </p>
                    </div>
                </div>

                <!-- Seed Legend Pills -->
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="border-success-500/30 bg-success-500/20 text-success-300 flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-bold"
                    >
                        <span
                            class="bg-success-400 h-1.5 w-1.5 animate-pulse rounded-full"
                        ></span>
                        <span>5+ {{ t('scout.seeds_high_speed') }}</span>
                    </span>
                    <span
                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-bold"
                    >
                        <span
                            class="bg-accent-400 h-1.5 w-1.5 rounded-full"
                        ></span>
                        <span>2–4 {{ t('scout.seeds_fair') }}</span>
                    </span>
                    <span
                        class="border-danger-500/30 bg-danger-500/20 text-danger-300 flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-bold"
                    >
                        <span
                            class="bg-danger-400 h-1.5 w-1.5 rounded-full"
                        ></span>
                        <span>0–1 {{ t('scout.seeds_stalled') }}</span>
                    </span>
                </div>
            </div>

            <!-- Manual Query Override Search Bar -->
            <div class="relative z-10 px-6 pt-3">
                <div
                    class="border-border/80 bg-card/70 focus-within:border-primary/60 flex items-center gap-2 rounded-2xl border p-1.5 transition-colors"
                >
                    <Search class="text-primary ms-2.5 size-4 shrink-0" />
                    <input
                        v-model="customQuery"
                        @keydown.enter.prevent="fetchTorrents"
                        type="text"
                        :placeholder="
                            t('scout.override_search_query_or_add_keywords_e')
                        "
                        class="text-foreground placeholder-muted-foreground flex-1 bg-transparent px-2 text-xs font-semibold focus:outline-none"
                    />
                    <button
                        type="button"
                        @click="fetchTorrents"
                        :disabled="loading"
                        class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-black shadow-md transition hover:brightness-105 active:scale-95 disabled:opacity-50"
                    >
                        <RefreshCw
                            v-if="loading"
                            class="size-3.5 animate-spin"
                        />
                        <Search v-else class="size-3.5" />
                        <span>{{ t('common.search') }}</span>
                    </button>
                </div>
            </div>

            <!-- Controls & Options Bar -->
            <div
                class="border-border/70 bg-card/40 relative z-10 mt-3 flex flex-wrap items-center justify-between gap-3 border-b px-6 py-3"
            >
                <!-- Quality Filters & Clean Filter -->
                <div class="flex flex-wrap items-center gap-3">
                    <div
                        class="border-border/80 bg-card/70 flex items-center gap-1 rounded-xl border p-1"
                    >
                        <button
                            v-for="q in qualities"
                            :key="q"
                            type="button"
                            @click="selectedQuality = q"
                            :class="[
                                'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                selectedQuality === q
                                    ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                        >
                            {{ q === 'all' ? t('scout.quality_all') : q }}
                        </button>
                    </div>

                    <!-- Clean Releases Only (Exclude CAM/HC) Toggle -->
                    <label
                        class="hover:border-success-500/40 text-ink-soft flex cursor-pointer items-center gap-2 rounded-xl border border-white/10 bg-black/30 px-3 py-1.5 text-xs font-medium transition select-none"
                    >
                        <input
                            type="checkbox"
                            v-model="cleanOnly"
                            @change="fetchTorrents"
                            class="text-success-500 focus:ring-success-500/40 h-3.5 w-3.5 cursor-pointer rounded border-white/20 bg-black/60"
                        />
                        <ShieldCheck class="text-success-400 h-3.5 w-3.5" />
                        <span>{{ t('scout.clean_only_no_cam_hc') }}</span>
                    </label>

                    <!-- Hide 0-seed dead torrents toggle -->
                    <label
                        class="hover:border-accent-500/30 text-ink-soft flex cursor-pointer items-center gap-2 rounded-xl border border-white/10 bg-black/30 px-3 py-1.5 text-xs font-medium transition select-none"
                    >
                        <input
                            type="checkbox"
                            v-model="hideZeroSeeds"
                            class="text-accent-500 focus:ring-accent-500/40 h-3.5 w-3.5 cursor-pointer rounded border-white/20 bg-black/60"
                        />
                        <span>{{ t('scout.hide_0_seed_dead_torrents') }}</span>
                    </label>
                </div>

                <!-- Organize and add to Library Checkbox -->
                <label
                    class="border-success-500/30 bg-success-950/40 hover:bg-success-950/60 text-ink flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-1.5 text-xs font-bold transition-colors select-none"
                >
                    <input
                        type="checkbox"
                        v-model="autoOrganize"
                        class="text-success-500 focus:ring-success-500/40 h-4 w-4 cursor-pointer rounded border-white/20 bg-black/60"
                    />
                    <FolderSync class="text-success-400 h-3.5 w-3.5" />
                    <span>{{
                        t('scout.auto_organize_into_h_entertainment')
                    }}</span>
                </label>
            </div>

            <!-- Content Area / Torrent List -->
            <div class="relative z-10 flex-1 space-y-3 overflow-y-auto p-6">
                <!-- Loading Skeletons State (5 Animated Release Cards) -->
                <div v-if="loading" class="space-y-3">
                    <div
                        v-for="s in 5"
                        :key="s"
                        class="cf-glass border-border/60 flex flex-col justify-between gap-4 rounded-2xl border p-4.5 md:flex-row md:items-center"
                    >
                        <!-- Title & Badges Placeholder -->
                        <div class="flex-1 space-y-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <div
                                    class="cf-shimmer bg-muted/60 h-5 w-14 rounded-lg"
                                ></div>
                                <div
                                    class="cf-shimmer bg-muted/60 h-5 w-20 rounded-lg"
                                ></div>
                                <div
                                    class="cf-shimmer bg-muted/40 h-5 w-12 rounded-lg"
                                ></div>
                            </div>
                            <div
                                class="cf-shimmer bg-muted/60 h-4 w-5/6 rounded"
                            ></div>
                            <div
                                class="cf-shimmer bg-muted/40 h-3 w-1/2 rounded"
                            ></div>
                        </div>

                        <!-- Meta (Seeds/Peers/Size) & Action Button Placeholder -->
                        <div class="flex shrink-0 items-center gap-4">
                            <div class="space-y-1.5 text-end">
                                <div
                                    class="cf-shimmer bg-muted/60 h-3 w-16 rounded"
                                ></div>
                                <div
                                    class="cf-shimmer bg-muted/40 h-3 w-12 rounded"
                                ></div>
                            </div>
                            <div
                                class="cf-shimmer bg-muted/60 h-10 w-28 rounded-xl"
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Error Message -->
                <div
                    v-else-if="errorMessage"
                    class="border-destructive/30 bg-destructive/10 text-destructive flex items-center gap-3 rounded-2xl border p-4 text-xs"
                >
                    <AlertCircle class="size-4 shrink-0" />
                    <span>{{ errorMessage }}</span>
                </div>

                <!-- No Results State -->
                <div
                    v-else-if="filteredTorrents.length === 0"
                    class="space-y-3 py-12 text-center"
                >
                    <div
                        class="border-border/80 bg-muted/40 text-muted-foreground mx-auto flex size-12 items-center justify-center rounded-2xl border"
                    >
                        <AlertCircle class="size-6" />
                    </div>
                    <p class="text-foreground text-sm font-bold">
                        {{ t('scout.no_active_torrents_found') }}
                    </p>
                    <p class="text-muted-foreground mx-auto max-w-md text-xs">
                        {{
                            isSeriesLike && searchMode === 'episode'
                                ? t(
                                      'scout.try_switching_to_season_pack_mode_to',
                                  )
                                : t(
                                      'scout.try_changing_the_resolution_filter_or',
                                  )
                        }}
                    </p>
                </div>

                <!-- Torrent Results List -->
                <div
                    v-for="(torrent, index) in filteredTorrents"
                    :key="torrent.info_hash"
                    :class="[
                        'cf-glass flex flex-col items-start justify-between gap-4 rounded-2xl p-4 tabular-nums transition md:flex-row md:items-center',
                        index === 0 && getSeeds(torrent) >= 5
                            ? 'border-primary/50 bg-primary/10 shadow-primary/10 border-2 shadow-lg'
                            : 'border-border/80 hover:border-primary/40 border',
                    ]"
                >
                    <div class="min-w-0 flex-1 space-y-2">
                        <!-- Technical Badges Row (Similar to premier torrent trackers) -->
                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Top Recommended Choice Tag -->
                            <span
                                v-if="index === 0 && getSeeds(torrent) >= 5"
                                class="border-warning-500/40 bg-warning-500/20 text-warning-300 flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-black shadow-sm"
                            >
                                <Sparkles class="text-warning-400 h-3 w-3" />
                                <span>{{ t('scout.top_choice') }}</span>
                            </span>

                            <!-- Resolution Badge -->
                            <span
                                :class="[
                                    'rounded-md px-2.5 py-0.5 text-[11px] font-black tracking-wider uppercase',
                                    torrent.resolution === '4K' ||
                                    torrent.resolution === '2160p'
                                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-accent-500/10 border shadow-sm'
                                        : torrent.resolution === '1080p'
                                          ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 border'
                                          : 'bg-ink-faint/40 text-ink-soft border border-white/10',
                                ]"
                            >
                                {{ torrent.resolution || 'HD' }}
                            </span>

                            <!-- Source Type (REMUX / BluRay / WEB-DL) -->
                            <span
                                v-if="torrent.source_type"
                                :class="[
                                    'rounded-md px-2 py-0.5 text-[11px] font-extrabold uppercase',
                                    torrent.source_type === 'REMUX'
                                        ? 'border border-fuchsia-500/30 bg-fuchsia-500/20 text-fuchsia-300'
                                        : torrent.source_type === 'BluRay'
                                          ? 'border-accent-500/30 bg-accent-500/20 text-accent-300 border'
                                          : 'border-info-500/30 bg-info-500/20 text-info-300 border',
                                ]"
                            >
                                {{ torrent.source_type }}
                            </span>

                            <!-- Video Codec (HEVC 10-bit, AVC, AV1) -->
                            <span
                                v-if="torrent.video_codec"
                                class="text-success-300 rounded-md border border-white/10 bg-white/5 px-2 py-0.5 text-[11px] font-semibold"
                            >
                                {{ torrent.video_codec }}
                            </span>

                            <!-- Audio Codec & Channels -->
                            <span
                                v-if="torrent.audio_codec"
                                class="flex items-center gap-1 rounded-md border border-white/10 bg-white/5 px-2 py-0.5 text-[11px] font-semibold text-blue-300"
                            >
                                <Volume2 class="h-3 w-3 text-blue-400" />
                                <span>{{ torrent.audio_codec }}</span>
                            </span>

                            <!-- HDR Badge -->
                            <span
                                v-if="torrent.hdr && torrent.hdr !== 'SDR'"
                                class="border-warning-500/40 bg-warning-500/20 text-warning-300 flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-black"
                            >
                                <span>✨ {{ torrent.hdr }}</span>
                            </span>

                            <!-- Dubs / Languages -->
                            <template
                                v-if="
                                    torrent.audio_languages &&
                                    torrent.audio_languages.length > 0
                                "
                            >
                                <span
                                    v-for="lang in torrent.audio_languages"
                                    :key="lang"
                                    class="border-danger-500/30 bg-danger-500/20 text-danger-300 rounded-md border px-2 py-0.5 text-[11px] font-bold"
                                >
                                    🗣️ {{ lang }}
                                </span>
                            </template>

                            <!-- Subtitles -->
                            <template
                                v-if="
                                    torrent.subtitles &&
                                    torrent.subtitles.length > 0
                                "
                            >
                                <span
                                    v-for="sub in torrent.subtitles"
                                    :key="sub"
                                    class="bg-surface-overlay text-ink-soft flex items-center gap-1 rounded-md border border-white/10 px-2 py-0.5 text-[11px] font-medium"
                                >
                                    <Subtitles class="h-3 w-3" />
                                    <span>{{ sub }}</span>
                                </span>
                            </template>

                            <!-- Release Group -->
                            <span
                                v-if="
                                    torrent.release_group &&
                                    torrent.release_group !== 'Scene/P2P'
                                "
                                class="border-accent-500/20 text-accent-400 rounded border bg-cyan-950/40 px-2 py-0.5 text-[11px] font-black"
                            >
                                🏷️ {{ torrent.release_group }}
                            </span>

                            <!-- Source Indexer -->
                            <span
                                class="text-muted-foreground rounded border border-white/5 bg-black/40 px-2 py-0.5 text-[11px] font-bold tracking-wider uppercase"
                            >
                                {{ getSource(torrent) }}
                            </span>
                        </div>

                        <!-- Title -->
                        <h4
                            class="max-w-xl truncate text-xs font-bold text-white"
                            :title="torrent.title"
                        >
                            {{ torrent.title }}
                        </h4>

                        <!-- Metadata row: Size & Seed Health Badge -->
                        <div
                            class="flex flex-wrap items-center gap-3 text-xs font-medium"
                        >
                            <span
                                class="text-ink-soft rounded border border-white/5 bg-white/5 px-2 py-0.5 font-bold"
                            >
                                💾 {{ torrent.size_human }}
                            </span>

                            <!-- Prominent Seeders Badge with Color & Speed Label -->
                            <span
                                v-if="getSeeds(torrent) >= 15"
                                class="border-success-500/40 bg-success-500/20 text-success-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-bold shadow-sm"
                            >
                                <span
                                    class="bg-success-400 h-1.5 w-1.5 animate-pulse rounded-full"
                                ></span>
                                <span
                                    >👤 {{ getSeeds(torrent) }}
                                    {{ t('scout.seeds_ultra_fast') }}</span
                                >
                            </span>
                            <span
                                v-else-if="getSeeds(torrent) >= 5"
                                class="border-success-500/40 bg-success-500/20 text-success-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-bold"
                            >
                                <span
                                    class="bg-success-400 h-1.5 w-1.5 rounded-full"
                                ></span>
                                <span
                                    >👤 {{ getSeeds(torrent) }}
                                    {{ t('scout.seeds_fast') }}</span
                                >
                            </span>
                            <span
                                v-else-if="getSeeds(torrent) >= 2"
                                class="border-accent-500/40 bg-accent-500/20 text-accent-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-bold"
                            >
                                <span
                                    class="bg-accent-400 h-1.5 w-1.5 rounded-full"
                                ></span>
                                <span
                                    >👤 {{ getSeeds(torrent) }}
                                    {{ t('scout.seeds_stable') }}</span
                                >
                            </span>
                            <span
                                v-else-if="getSeeds(torrent) >= 1"
                                class="border-warning-500/40 bg-warning-500/20 text-warning-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-bold"
                            >
                                <span
                                    class="bg-warning-400 h-1.5 w-1.5 rounded-full"
                                ></span>
                                <span
                                    >⚠️ {{ getSeeds(torrent) }}
                                    {{ t('scout.seed_slow') }}</span
                                >
                            </span>
                            <span
                                v-else
                                class="border-danger-500/40 bg-danger-500/20 text-danger-300 flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-bold"
                            >
                                <span
                                    class="bg-danger-400 h-1.5 w-1.5 rounded-full"
                                ></span>
                                <span
                                    >🛑 0
                                    {{ t('scout.seeds_will_stall_at_0') }}</span
                                >
                            </span>

                            <span
                                v-if="getPeers(torrent) > 0"
                                class="text-ink-muted text-[11px]"
                            >
                                📥 {{ getPeers(torrent) }}
                                {{ t('scout.peers_2') }}
                            </span>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex shrink-0 items-center gap-1.5">
                        <!-- Direct Magnet Client Launcher -->
                        <a
                            v-if="torrent.magnet_url"
                            :href="torrent.magnet_url"
                            class="hover:text-accent-300 text-ink-soft flex cursor-pointer items-center justify-center rounded-xl border border-white/10 bg-white/5 p-2 text-xs font-semibold transition-colors hover:bg-white/10"
                            :title="
                                t(
                                    'scout.open_in_torrent_client_e_g_qbittorrent',
                                )
                            "
                        >
                            <ExternalLink class="h-4 w-4" />
                        </a>

                        <!-- Copy Magnet Link Button -->
                        <button
                            v-if="torrent.magnet_url"
                            type="button"
                            @click="copyMagnet(torrent)"
                            class="hover:text-accent-300 text-ink-soft flex cursor-pointer items-center justify-center rounded-xl border border-white/10 bg-white/5 p-2 text-xs font-semibold transition-colors hover:bg-white/10"
                            :title="
                                copiedHash === torrent.info_hash
                                    ? t('scout.magnet_copied')
                                    : t('scout.copy_magnet_link')
                            "
                            :aria-label="
                                copiedHash === torrent.info_hash
                                    ? t('scout.magnet_copied')
                                    : t('scout.copy_magnet_link')
                            "
                        >
                            <Check
                                v-if="copiedHash === torrent.info_hash"
                                class="text-success-400 h-4 w-4"
                            />
                            <Copy v-else class="h-4 w-4" />
                        </button>

                        <button
                            v-if="downloadedHashes[torrent.info_hash ?? '']"
                            disabled
                            class="border-success-500/30 bg-success-500/20 text-success-300 flex items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-bold shadow-sm"
                        >
                            <Check class="text-success-400 h-4 w-4" />
                            <span>{{ t('scout.queued_2') }}</span>
                        </button>

                        <button
                            v-else
                            type="button"
                            @click="handleDownloadClick(torrent)"
                            :disabled="downloadingHash === torrent.info_hash"
                            :class="[
                                'flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold transition active:scale-95 disabled:opacity-50',
                                getSeeds(torrent) === 0
                                    ? 'border-danger-500/30 bg-danger-500/20 text-danger-300 hover:bg-danger-500/30 border'
                                    : 'bg-primary text-primary-foreground shadow-primary/20 shadow-md hover:brightness-105',
                            ]"
                        >
                            <Loader2
                                v-if="downloadingHash === torrent.info_hash"
                                class="h-4 w-4 animate-spin"
                            />
                            <Download v-else class="h-4 w-4" />
                            <span>{{
                                downloadingHash === torrent.info_hash
                                    ? t('scout.queueing')
                                    : t('common.download')
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 0-Seed Warning Modal Overlay -->
            <div
                v-if="zeroSeedWarningTorrent"
                class="animate-fade-in absolute inset-0 z-30 flex items-center justify-center bg-black/85 p-6 backdrop-blur-md"
            >
                <div
                    class="glass-panel border-danger-500/30 bg-surface-raised w-full max-w-md space-y-4 rounded-3xl border p-6 text-center shadow-2xl"
                >
                    <div
                        class="border-danger-500/40 bg-danger-500/20 text-danger-400 mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border"
                    >
                        <ShieldAlert class="h-6 w-6" />
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-base font-black text-white">
                            {{ t('scout.warning_0_active_seeders') }}
                        </h3>
                        <p class="text-ink-soft text-xs leading-relaxed">
                            {{
                                t('scout.this_torrent_has_0_active_seeders_and')
                            }}
                        </p>
                    </div>
                    <div class="flex items-center justify-center gap-3 pt-2">
                        <button
                            @click="zeroSeedWarningTorrent = null"
                            class="bg-accent-500 hover:bg-accent-400 text-surface cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition-colors"
                        >
                            {{ t('scout.pick_active_release_recommended') }}
                        </button>
                        <button
                            @click="confirmZeroSeedDownload"
                            class="text-muted-foreground cursor-pointer rounded-xl px-4 py-2 text-xs font-medium transition-colors hover:bg-white/10 hover:text-white"
                        >
                            {{ t('scout.proceed_anyway') }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Footer Section -->
            <div
                class="text-muted-foreground bg-surface/60 relative z-10 flex items-center justify-between border-t border-white/10 p-4 text-xs"
            >
                <span class="flex items-center gap-1.5">
                    <HardDrive class="text-accent-400 h-3.5 w-3.5" />
                    <span
                        >{{ t('scout.target_media_drive') }}
                        <strong class="text-white"
                            >H:\Entertainment</strong
                        ></span
                    >
                </span>
                <button
                    @click="emit('close')"
                    class="text-ink-soft cursor-pointer rounded-lg px-3.5 py-1.5 transition-colors hover:bg-white/10"
                >
                    {{ t('common.close') }}
                </button>
            </div>
        </div>
    </div>
</template>
