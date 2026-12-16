<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { api, isHttpError } from '@/lib/http';
import { formatBytes } from '@/lib/formatters';
import {
    destroy as destroySubtitleRoute,
    extract as extractSubtitleRoute,
    preview as previewSubtitleRoute,
    reprobeEmbedded as reprobeEmbeddedRoute,
    shift as shiftSubtitleRoute,
    update as updateSubtitleRoute,
    upload as uploadSubtitleRoute,
} from '@/routes/api/subtitles';
import type {
    SubtitleInspectorTarget,
    SubtitlePreviewPayload,
    SubtitleTrackRow,
} from '@/types/subtitles';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileText,
    Loader2,
    RefreshCw,
    Star,
    Trash2,
    Upload,
} from '@lucide/vue';

const props = defineProps<{
    open: boolean;
    target: SubtitleInspectorTarget | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (
        e: 'updated',
        payload: {
            kind: 'movie' | 'episode';
            id: number;
            subtitles?: SubtitleTrackRow[];
        },
    ): void;
}>();

const { t } = useI18n();
const toast = useToast();

const tracks = ref<SubtitleTrackRow[]>([]);
const selectedTrackId = ref<number | null>(null);
const previewData = ref<SubtitlePreviewPayload | null>(null);
const isLoadingPreview = ref(false);
const showRawExcerpt = ref(false);

const editLanguage = ref('');
const shiftSeconds = ref<number>(0);
const isSavingMeta = ref(false);
const isShifting = ref(false);
const isExtractingId = ref<number | null>(null);
const isDeletingId = ref<number | null>(null);
const isReprobing = ref(false);

const uploadLang = ref('');
const uploadDefault = ref(false);
const uploadFile = ref<File | null>(null);
const uploadInputRef = ref<HTMLInputElement | null>(null);
const isUploading = ref(false);

const LANGUAGE_OPTIONS = [
    { code: 'ar', label: 'Arabic (ar)' },
    { code: 'en', label: 'English (en)' },
    { code: 'fr', label: 'French (fr)' },
    { code: 'es', label: 'Spanish (es)' },
    { code: 'de', label: 'German (de)' },
    { code: 'it', label: 'Italian (it)' },
    { code: 'pt', label: 'Portuguese (pt)' },
    { code: 'ru', label: 'Russian (ru)' },
    { code: 'tr', label: 'Turkish (tr)' },
    { code: 'fa', label: 'Persian (fa)' },
    { code: 'ja', label: 'Japanese (ja)' },
    { code: 'ko', label: 'Korean (ko)' },
    { code: 'zh', label: 'Chinese (zh)' },
    { code: 'hi', label: 'Hindi (hi)' },
    { code: 'ta', label: 'Tamil (ta)' },
    { code: 'te', label: 'Telugu (te)' },
    { code: 'kn', label: 'Kannada (kn)' },
    { code: 'ml', label: 'Malayalam (ml)' },
    { code: 'ro', label: 'Romanian (ro)' },
    { code: 'no', label: 'Norwegian (no)' },
    { code: 'sv', label: 'Swedish (sv)' },
    { code: 'da', label: 'Danish (da)' },
    { code: 'fi', label: 'Finnish (fi)' },
    { code: 'nl', label: 'Dutch (nl)' },
    { code: 'pl', label: 'Polish (pl)' },
    { code: 'uk', label: 'Ukrainian (uk)' },
];

const selectedTrack = computed(
    () => tracks.value.find((tr) => tr.id === selectedTrackId.value) ?? null,
);

const loadPreview = async (track: SubtitleTrackRow) => {
    isLoadingPreview.value = true;
    previewData.value = null;
    try {
        previewData.value = await api.get<SubtitlePreviewPayload>(
            previewSubtitleRoute(track.id),
        );
    } catch (e) {
        const msg = isHttpError(e) ? e.data?.message : null;
        if (msg) {
            toast.warning(msg);
        }
    } finally {
        isLoadingPreview.value = false;
    }
};

const selectTrack = (track: SubtitleTrackRow) => {
    selectedTrackId.value = track.id;
    editLanguage.value = track.language;
    shiftSeconds.value = 0;
    showRawExcerpt.value = false;
    void loadPreview(track);
};

watch(
    () => [props.open, props.target] as const,
    ([isOpen, newTarget]) => {
        if (!isOpen || !newTarget) {
            return;
        }
        tracks.value = [...newTarget.subtitles];
        uploadFile.value = null;
        uploadLang.value = '';
        uploadDefault.value = false;
        previewData.value = null;
        if (tracks.value.length > 0) {
            selectTrack(tracks.value[0]);
        } else {
            selectedTrackId.value = null;
        }
    },
    { immediate: true },
);

const notifyParentUpdate = () => {
    if (!props.target) {
        return;
    }
    emit('updated', {
        kind: props.target.kind,
        id: props.target.id,
        subtitles: [...tracks.value],
    });
};

const handleToggleDefault = async (track: SubtitleTrackRow) => {
    isSavingMeta.value = true;
    try {
        const res = await api.patch<{ subtitle: SubtitleTrackRow }>(
            updateSubtitleRoute(track.id),
            { is_default: !track.is_default },
        );
        tracks.value = tracks.value.map((tr) => {
            if (tr.id === track.id) {
                return res.subtitle;
            }
            return res.subtitle.is_default ? { ...tr, is_default: false } : tr;
        });
        toast.success(t('subtitles_view.inspector_updated'));
        notifyParentUpdate();
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        isSavingMeta.value = false;
    }
};

const handleSaveLanguage = async () => {
    if (!selectedTrack.value || !editLanguage.value.trim()) {
        return;
    }
    isSavingMeta.value = true;
    try {
        const res = await api.patch<{ subtitle: SubtitleTrackRow }>(
            updateSubtitleRoute(selectedTrack.value.id),
            { language: editLanguage.value.trim() },
        );
        tracks.value = tracks.value.map((tr) =>
            tr.id === res.subtitle.id ? res.subtitle : tr,
        );
        toast.success(t('subtitles_view.inspector_updated'));
        notifyParentUpdate();
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        isSavingMeta.value = false;
    }
};

const handleShiftTiming = async (delta?: number) => {
    if (!selectedTrack.value || selectedTrack.value.is_embedded) {
        return;
    }
    const offset = delta !== undefined ? delta : Number(shiftSeconds.value);
    if (!Number.isFinite(offset) || offset === 0) {
        return;
    }
    isShifting.value = true;
    try {
        await api.post(shiftSubtitleRoute(selectedTrack.value.id), {
            offset_seconds: offset,
        });
        shiftSeconds.value = 0;
        toast.success(
            t('subtitles_view.inspector_shift_saved', {
                sec: offset > 0 ? `+${offset}` : `${offset}`,
            }),
        );
        await loadPreview(selectedTrack.value);
        notifyParentUpdate();
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isShifting.value = false;
    }
};

const handleExtract = async (track: SubtitleTrackRow) => {
    isExtractingId.value = track.id;
    try {
        const res = await api.post<{ subtitle: SubtitleTrackRow }>(
            extractSubtitleRoute(track.id),
        );
        tracks.value = [
            ...tracks.value.filter((tr) => tr.id !== res.subtitle.id),
            res.subtitle,
        ];
        toast.success(t('subtitles_view.inspector_extracted'));
        selectTrack(res.subtitle);
        notifyParentUpdate();
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isExtractingId.value = null;
    }
};

const handleDelete = async (track: SubtitleTrackRow) => {
    isDeletingId.value = track.id;
    try {
        await api.delete(destroySubtitleRoute(track.id), {
            data: { delete_file: !track.is_embedded },
        });
        tracks.value = tracks.value.filter((tr) => tr.id !== track.id);
        if (selectedTrackId.value === track.id) {
            previewData.value = null;
            if (tracks.value.length > 0) {
                selectTrack(tracks.value[0]);
            } else {
                selectedTrackId.value = null;
            }
        }
        toast.success(t('subtitles_view.inspector_deleted'));
        notifyParentUpdate();
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isDeletingId.value = null;
    }
};

const handleReprobeMedia = async () => {
    if (!props.target) {
        return;
    }
    isReprobing.value = true;
    try {
        const res = await api.post<{
            detected_count: number;
            subtitles: SubtitleTrackRow[];
        }>(reprobeEmbeddedRoute(), {
            type: props.target.kind,
            id: props.target.id,
        });
        tracks.value = res.subtitles;
        if (tracks.value.length > 0) {
            selectTrack(tracks.value[0]);
        }
        toast.success(
            t('subtitles_view.inspector_reprobed', {
                count: res.detected_count,
            }),
        );
        notifyParentUpdate();
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isReprobing.value = false;
    }
};

const onFilePicked = (event: Event) => {
    const target = event.target as HTMLInputElement;
    uploadFile.value = target.files?.[0] ?? null;
};

const handleUpload = async () => {
    if (!props.target || !uploadFile.value) {
        return;
    }
    isUploading.value = true;
    try {
        const fd = new FormData();
        fd.append('type', props.target.kind);
        fd.append('id', String(props.target.id));
        if (uploadLang.value) {
            fd.append('language', uploadLang.value);
        }
        if (uploadDefault.value) {
            fd.append('is_default', '1');
        }
        fd.append('file', uploadFile.value);

        const res = await api.post<{ subtitle: SubtitleTrackRow }>(
            uploadSubtitleRoute(),
            fd,
        );
        tracks.value = [
            ...tracks.value.filter((tr) => tr.id !== res.subtitle.id),
            res.subtitle,
        ];
        uploadFile.value = null;
        if (uploadInputRef.value) {
            uploadInputRef.value.value = '';
        }
        toast.success(t('subtitles_view.inspector_uploaded'));
        selectTrack(res.subtitle);
        notifyParentUpdate();
    } catch (e) {
        toast.error(
            isHttpError(e)
                ? e.data?.message || e.message
                : t('subtitles.error'),
        );
    } finally {
        isUploading.value = false;
    }
};
</script>

<template>
    <BaseModal
        :open="open"
        :title="target?.title || t('subtitles_view.inspector_title')"
        :subtitle="target?.subtitle"
        :icon="FileText"
        max-width="4xl"
        sheet-on-mobile
        @close="emit('close')"
    >
        <div class="space-y-5">
            <!-- Top Actions Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-muted-foreground text-xs font-semibold">
                    {{
                        t('subtitles_view.inspector_track_count', {
                            count: tracks.length,
                        })
                    }}
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="isReprobing"
                    @click="handleReprobeMedia"
                >
                    <RefreshCw
                        class="me-1.5 h-3.5 w-3.5"
                        :class="{ 'animate-spin': isReprobing }"
                    />
                    {{ t('subtitles_view.reprobe_embedded_btn') }}
                </Button>
            </div>

            <!-- Two Column Grid: Tracks & Inspector Preview -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <!-- Left: Track List -->
                <div class="space-y-2 lg:col-span-5">
                    <div
                        v-if="tracks.length === 0"
                        class="border-border/70 text-muted-foreground rounded-2xl border border-dashed p-6 text-center text-xs"
                    >
                        {{ t('subtitles_view.inspector_no_tracks') }}
                    </div>

                    <div
                        v-for="track in tracks"
                        :key="track.id"
                        class="cursor-pointer rounded-2xl border p-3 transition"
                        :class="
                            selectedTrackId === track.id
                                ? 'border-primary/60 bg-primary/10'
                                : 'border-border/60 bg-card/50 hover:bg-card'
                        "
                        @click="selectTrack(track)"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <span class="text-sm">{{
                                        track.flag
                                    }}</span>
                                    <span
                                        class="border-border/70 bg-background/60 rounded px-1.5 py-0.5 font-mono text-[11px] font-bold uppercase"
                                    >
                                        {{ track.language }}
                                    </span>
                                    <span class="truncate text-xs font-bold">
                                        {{ track.language_name }}
                                    </span>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                        :class="
                                            track.is_embedded
                                                ? 'bg-accent-500/20 text-accent-300'
                                                : 'bg-success-500/20 text-success-400'
                                        "
                                    >
                                        {{
                                            track.is_embedded
                                                ? t('player.embedded')
                                                : track.format
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="text-muted-foreground truncate font-mono text-[11px]"
                                >
                                    {{ track.file_name }}
                                </div>
                                <div
                                    v-if="track.has_issue"
                                    class="text-destructive flex items-center gap-1 text-[11px] font-semibold"
                                >
                                    <AlertTriangle class="h-3 w-3 shrink-0" />
                                    <span>{{
                                        !track.exists_on_disk
                                            ? t(
                                                  'subtitles_view.missing_on_disk',
                                              )
                                            : t(
                                                  'subtitles_view.needs_attention',
                                              )
                                    }}</span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                <button
                                    type="button"
                                    :aria-label="
                                        t('subtitles_view.toggle_default')
                                    "
                                    :title="t('subtitles_view.toggle_default')"
                                    class="rounded-lg p-1.5 transition hover:bg-white/10"
                                    @click.stop="handleToggleDefault(track)"
                                >
                                    <Star
                                        class="h-3.5 w-3.5"
                                        :class="
                                            track.is_default
                                                ? 'fill-warning-400 text-warning-400'
                                                : 'text-muted-foreground'
                                        "
                                    />
                                </button>
                                <button
                                    v-if="track.is_embedded"
                                    type="button"
                                    :aria-label="
                                        t('subtitles_view.extract_to_srt')
                                    "
                                    :title="t('subtitles_view.extract_to_srt')"
                                    :disabled="isExtractingId === track.id"
                                    class="text-primary rounded-lg p-1.5 transition hover:bg-white/10 disabled:opacity-50"
                                    @click.stop="handleExtract(track)"
                                >
                                    <Loader2
                                        v-if="isExtractingId === track.id"
                                        class="h-3.5 w-3.5 animate-spin"
                                    />
                                    <Download v-else class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    type="button"
                                    :aria-label="t('common.delete')"
                                    :title="t('common.delete')"
                                    :disabled="isDeletingId === track.id"
                                    class="text-destructive rounded-lg p-1.5 transition hover:bg-white/10 disabled:opacity-50"
                                    @click.stop="handleDelete(track)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Track Editor, Timing & Cue Preview -->
                <div class="space-y-4 lg:col-span-7">
                    <div
                        v-if="selectedTrack"
                        class="border-border/70 bg-card/50 space-y-4 rounded-2xl border p-4"
                    >
                        <!-- Language Override -->
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="min-w-44 flex-1 space-y-1">
                                <label
                                    class="text-muted-foreground block text-[11px] font-bold uppercase"
                                >
                                    {{ t('subtitles_view.language_override') }}
                                </label>
                                <select
                                    v-model="editLanguage"
                                    class="border-border/70 bg-background w-full rounded-xl border px-3 py-2 text-xs font-semibold"
                                >
                                    <option
                                        v-for="opt in LANGUAGE_OPTIONS"
                                        :key="opt.code"
                                        :value="opt.code"
                                    >
                                        {{ opt.label }}
                                    </option>
                                    <option
                                        v-if="
                                            !LANGUAGE_OPTIONS.some(
                                                (o) => o.code === editLanguage,
                                            ) && editLanguage
                                        "
                                        :value="editLanguage"
                                    >
                                        {{ editLanguage }}
                                    </option>
                                </select>
                            </div>
                            <Button
                                size="sm"
                                :disabled="isSavingMeta"
                                @click="handleSaveLanguage"
                            >
                                {{ t('common.save') }}
                            </Button>
                        </div>

                        <!-- Timing Shift (External only) -->
                        <div class="border-border/60 space-y-2 border-t pt-3">
                            <div
                                class="text-muted-foreground flex items-center gap-1.5 text-[11px] font-bold uppercase"
                            >
                                <Clock class="text-primary h-3.5 w-3.5" />
                                <span>{{
                                    t('subtitles_view.timing_shift_title')
                                }}</span>
                            </div>

                            <div
                                v-if="selectedTrack.is_embedded"
                                class="text-muted-foreground flex items-center justify-between gap-2 text-xs"
                            >
                                <span>{{
                                    t('subtitles_view.extract_to_shift_hint')
                                }}</span>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    :disabled="
                                        isExtractingId === selectedTrack.id
                                    "
                                    @click="handleExtract(selectedTrack)"
                                >
                                    <Download class="me-1 h-3.5 w-3.5" />
                                    {{ t('subtitles_view.extract_to_srt') }}
                                </Button>
                            </div>

                            <div
                                v-else
                                class="flex flex-wrap items-center gap-1.5"
                            >
                                <Button
                                    v-for="step in [
                                        -1, -0.5, -0.1, 0.1, 0.5, 1,
                                    ]"
                                    :key="step"
                                    size="sm"
                                    variant="outline"
                                    :disabled="isShifting"
                                    @click="handleShiftTiming(step)"
                                >
                                    {{ step > 0 ? `+${step}s` : `${step}s` }}
                                </Button>
                                <input
                                    v-model.number="shiftSeconds"
                                    type="number"
                                    step="0.1"
                                    class="border-border/70 bg-background w-24 rounded-lg border px-2 py-1 font-mono text-xs"
                                    placeholder="0.0"
                                />
                                <Button
                                    size="sm"
                                    :disabled="isShifting || shiftSeconds === 0"
                                    @click="handleShiftTiming()"
                                >
                                    {{ t('subtitles_view.apply_shift') }}
                                </Button>
                            </div>
                        </div>

                        <!-- Validation & Cue Preview -->
                        <div class="border-border/60 space-y-2 border-t pt-3">
                            <div class="flex items-center justify-between">
                                <div
                                    class="text-muted-foreground flex items-center gap-1.5 text-[11px] font-bold uppercase"
                                >
                                    <Eye class="text-primary h-3.5 w-3.5" />
                                    <span>{{
                                        t('subtitles_view.cue_preview_title')
                                    }}</span>
                                </div>
                                <button
                                    v-if="previewData?.raw_excerpt"
                                    type="button"
                                    class="text-primary text-[11px] font-semibold hover:underline"
                                    @click="showRawExcerpt = !showRawExcerpt"
                                >
                                    {{
                                        showRawExcerpt
                                            ? t('subtitles_view.show_cues')
                                            : t('subtitles_view.show_raw')
                                    }}
                                </button>
                            </div>

                            <div
                                v-if="isLoadingPreview"
                                class="flex items-center gap-2 py-6 text-xs"
                            >
                                <Loader2 class="h-4 w-4 animate-spin" />
                                <span>{{ t('common.loading') }}</span>
                            </div>

                            <div v-else-if="previewData" class="space-y-2">
                                <div
                                    class="flex flex-wrap items-center gap-2 text-xs"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold"
                                        :class="
                                            previewData.validation.is_valid
                                                ? 'bg-success-500/20 text-success-400'
                                                : 'bg-destructive/20 text-destructive'
                                        "
                                    >
                                        <CheckCircle2
                                            v-if="
                                                previewData.validation.is_valid
                                            "
                                            class="h-3 w-3"
                                        />
                                        <AlertTriangle v-else class="h-3 w-3" />
                                        {{
                                            previewData.validation.is_valid
                                                ? t(
                                                      'subtitles.health_status_valid',
                                                  )
                                                : t(
                                                      'subtitles.health_status_invalid_stub',
                                                  )
                                        }}
                                    </span>
                                    <span class="text-muted-foreground">
                                        {{
                                            t('subtitles.cue_count', {
                                                count: previewData.validation
                                                    .cue_count,
                                            })
                                        }}
                                    </span>
                                    <span class="text-muted-foreground">
                                        {{
                                            formatBytes(
                                                previewData.validation
                                                    .file_size,
                                            )
                                        }}
                                    </span>
                                </div>

                                <pre
                                    v-if="showRawExcerpt"
                                    class="bg-background/70 border-border/60 max-h-56 overflow-auto rounded-xl border p-3 font-mono text-[11px]"
                                    >{{ previewData.raw_excerpt }}</pre>

                                <div
                                    v-else
                                    class="border-border/60 max-h-56 space-y-1.5 overflow-y-auto rounded-xl border p-2.5"
                                >
                                    <div
                                        v-for="cue in previewData.cues.slice(
                                            0,
                                            25,
                                        )"
                                        :key="cue.index"
                                        class="border-border/40 border-b pb-1.5 last:border-b-0 last:pb-0"
                                    >
                                        <div
                                            class="text-muted-foreground font-mono text-[10px]"
                                        >
                                            #{{ cue.index }} • {{ cue.start }} →
                                            {{ cue.end }}
                                        </div>
                                        <div
                                            dir="auto"
                                            class="text-foreground text-xs whitespace-pre-line"
                                        >
                                            {{ cue.text }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Upload New Subtitle Form -->
            <div
                class="border-border/70 bg-card/40 flex flex-wrap items-end gap-3 rounded-2xl border p-4"
            >
                <div class="min-w-52 flex-1 space-y-1">
                    <label
                        class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >
                        {{ t('subtitles_view.upload_file_label') }}
                    </label>
                    <input
                        ref="uploadInputRef"
                        type="file"
                        accept=".srt,.vtt,.ass,.ssa,.sub"
                        class="border-border/70 bg-background w-full rounded-xl border px-3 py-1.5 text-xs"
                        @change="onFilePicked"
                    />
                </div>
                <div class="w-40 space-y-1">
                    <label
                        class="text-muted-foreground block text-[11px] font-bold uppercase"
                    >
                        {{ t('subtitles_view.upload_lang_label') }}
                    </label>
                    <select
                        v-model="uploadLang"
                        class="border-border/70 bg-background w-full rounded-xl border px-3 py-2 text-xs"
                    >
                        <option value="">
                            {{ t('subtitles_view.auto_detect_lang') }}
                        </option>
                        <option
                            v-for="opt in LANGUAGE_OPTIONS"
                            :key="opt.code"
                            :value="opt.code"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>
                <label class="flex items-center gap-2 pb-2 text-xs">
                    <input v-model="uploadDefault" type="checkbox" />
                    <span>{{ t('subtitles_view.set_default') }}</span>
                </label>
                <Button
                    size="sm"
                    :disabled="!uploadFile || isUploading"
                    @click="handleUpload"
                >
                    <Loader2
                        v-if="isUploading"
                        class="me-1.5 h-3.5 w-3.5 animate-spin"
                    />
                    <Upload v-else class="me-1.5 h-3.5 w-3.5" />
                    {{ t('subtitles_view.upload_btn') }}
                </Button>
            </div>
        </div>
    </BaseModal>
</template>
