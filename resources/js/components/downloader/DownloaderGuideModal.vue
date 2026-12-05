<script setup lang="ts">
import { useI18n } from '@/i18n/useI18n';
import { Info } from '@lucide/vue';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <BaseModal
        :open="open"
        :title="t('downloader.downloader_engine_guide')"
        :icon="Info"
        size="md"
        @close="emit('close')"
    >
        <div class="space-y-3 text-xs leading-relaxed text-ink-soft">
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
                <span class="block font-bold text-accent-400"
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

        <template #footer>
            <Button @click="emit('close')">{{ t('downloader.got_it') }}</Button>
        </template>
    </BaseModal>
</template>
