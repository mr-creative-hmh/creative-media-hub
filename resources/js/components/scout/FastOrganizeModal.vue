<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import BaseModal from '@/components/common/BaseModal.vue';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/http';
import { organizeAndScan } from '@/routes/api/scout';
import {
    FolderSync,
    CheckCircle2,
    AlertCircle,
    Loader2,
    HardDrive,
    Sparkles,
} from '@lucide/vue';

defineProps<{
    isOpen: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'organized'): void;
}>();

const { t } = useI18n();

const running = ref(false);
interface OrganizeResult {
    processed_count?: number;
    items?: { destination?: string; original?: string }[];
}

const result = ref<OrganizeResult | null>(null);
const errorMessage = ref<string | null>(null);

const executeOrganizeAndScan = async () => {
    running.value = true;
    errorMessage.value = null;
    result.value = null;

    try {
        result.value = await api.post<OrganizeResult>(organizeAndScan(), {});
        emit('organized');
    } catch (err) {
        errorMessage.value =
            err instanceof Error && err.message
                ? err.message
                : t('scout.organize_and_scan_failed');
    } finally {
        running.value = false;
    }
};
</script>

<template>
    <BaseModal
        :open="isOpen"
        :title="t('scout.fast_organizer_title')"
        :subtitle="t('scout.move_format_index_downloaded_media_into')"
        :icon="FolderSync"
        size="lg"
        @close="emit('close')"
    >
        <div class="cf-glass border-border/80 space-y-3 rounded-2xl border p-4">
            <div class="text-primary flex items-center gap-2 text-xs font-bold">
                <HardDrive class="size-4" />
                <span>{{ t('scout.canonical_target') }}</span>
            </div>
            <ul class="text-foreground/90 space-y-1.5 ps-6 font-mono text-xs">
                <li class="flex items-center gap-2">
                    <span class="text-primary font-bold">🎬</span>
                    <span
                        >H:\Entertainment\Movies\{Genre}\{Title}
                        ({Year})\...</span
                    >
                </li>
                <li class="flex items-center gap-2">
                    <span class="text-primary font-bold">📺</span>
                    <span
                        >H:\Entertainment\TV Shows\{Show} ({Years})\Season
                        {SS}\...</span
                    >
                </li>
            </ul>
            <p
                class="border-border/60 text-muted-foreground border-t pt-2 text-xs"
            >
                {{ t('scout.all_video_files_and_accompanying_arabic') }}
            </p>
        </div>

        <!-- Result Message -->
        <div
            v-if="result"
            class="border-success-500/30 bg-success-500/10 text-success-300 space-y-2 rounded-2xl border p-4 text-xs tabular-nums"
        >
            <div class="flex items-center gap-2 font-black">
                <CheckCircle2 class="text-success-400 size-4 shrink-0" />
                <span>{{
                    t('scout.organized_and_scanned_count', {
                        count: result.processed_count || 0,
                    })
                }}</span>
            </div>
            <div
                v-if="result.items && result.items.length > 0"
                class="border-success-500/20 max-h-32 space-y-1 overflow-y-auto border-t pt-1 text-xs"
            >
                <div
                    v-for="(item, idx) in result.items"
                    :key="idx"
                    class="text-foreground/85 truncate"
                >
                    ✓ {{ item.destination || item.original }}
                </div>
            </div>
        </div>

        <!-- Error Message -->
        <div
            v-if="errorMessage"
            class="border-destructive/30 bg-destructive/10 text-destructive flex items-center gap-3 rounded-2xl border p-4 text-xs"
        >
            <AlertCircle class="size-4 shrink-0" />
            <span>{{ errorMessage }}</span>
        </div>

        <template #footer>
            <Button variant="ghost" type="button" @click="emit('close')">
                {{ t('common.cancel') }}
            </Button>

            <Button
                type="button"
                :disabled="running"
                @click="executeOrganizeAndScan"
            >
                <Loader2 v-if="running" class="size-4 animate-spin" />
                <Sparkles v-else class="size-4" />
                <span>{{
                    running
                        ? t('scout.organizing_and_scanning')
                        : t('scout.organize_now')
                }}</span>
            </Button>
        </template>
    </BaseModal>
</template>
