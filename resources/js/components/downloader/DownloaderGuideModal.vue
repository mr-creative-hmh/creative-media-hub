<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { Info } from '@lucide/vue';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <transition name="fade">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-md"
            @click.self="emit('close')"
        >
            <div
                class="glass-panel border-accent-500/30 w-full max-w-lg space-y-5 rounded-3xl border p-6 shadow-2xl sm:p-8"
            >
                <div
                    class="flex items-center justify-between border-b border-white/10 pb-3"
                >
                    <h3
                        class="flex items-center gap-2 text-base font-extrabold text-white"
                    >
                        <Info class="text-accent-400 h-5 w-5" />
                        <span>{{
                            t('downloader.downloader_engine_guide')
                        }}</span>
                    </h3>
                </div>

                <div class="space-y-3 text-xs leading-relaxed text-slate-300">
                    <div
                        class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <span class="text-accent-400 block font-bold"
                            >1.
                            {{
                                t(
                                    'downloader.torrent_inspection_and_folder_tree',
                                )
                            }}</span
                        >
                        <p class="text-muted-foreground">
                            {{
                                t(
                                    'downloader.inspects_the_full_torrent_hierarchy_and',
                                )
                            }}
                        </p>
                    </div>

                    <div
                        class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <span class="block font-bold text-indigo-400"
                            >2.
                            {{
                                t(
                                    'downloader.direct_bittorrent_and_stream_engine',
                                )
                            }}</span
                        >
                        <p class="text-muted-foreground">
                            {{
                                t(
                                    'downloader.downloads_real_files_with_genuine_chunk',
                                )
                            }}
                        </p>
                    </div>

                    <div
                        class="space-y-1 rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <span class="text-success-400 block font-bold"
                            >3.
                            {{ t('downloader.optional_disk_organizer') }}</span
                        >
                        <p class="text-muted-foreground">
                            {{
                                t(
                                    'downloader.your_files_stay_in_their_original',
                                )
                            }}
                        </p>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="bg-accent-500 hover:bg-accent-400 cursor-pointer rounded-xl px-5 py-2.5 text-xs font-black text-slate-950"
                    >
                        {{ t('downloader.got_it') }}
                    </button>
                </div>
            </div>
        </div>
    </transition>
</template>
