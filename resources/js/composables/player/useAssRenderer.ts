import { onBeforeUnmount, ref, watch } from 'vue';
import type { Ref } from 'vue';
import cairoArabicUrl from '@fontsource/cairo/files/cairo-arabic-400-normal.woff2?url';

type JassubInstance = {
    timeOffset: number;
    ready: Promise<void>;
    destroy: () => Promise<void>;
};

/**
 * Renders ASS/SSA subtitles (colours, fonts, positions, karaoke) over the video with JASSUB
 * (libass in WebAssembly). The library is loaded only when a styled track is shown.
 *
 * `timeOffset` maps the video clock to subtitle time: the stream start offset (remux/MSE
 * streams restart the video clock at 0) plus the user's subtitle delay.
 */
export function useAssRenderer(
    videoRef: Ref<HTMLVideoElement | null>,
    timeOffset: Ref<number>,
) {
    const isActive = ref(false);
    let instance: JassubInstance | null = null;

    const hide = async (): Promise<void> => {
        const current = instance;
        instance = null;
        isActive.value = false;
        if (current) {
            await current.destroy().catch(() => {});
        }
    };

    /**
     * Show the script over the video; false when the renderer cannot run here (then the caller
     * falls back to plain text subtitles).
     */
    const show = async (script: string): Promise<boolean> => {
        await hide();
        if (!videoRef.value) {
            return false;
        }

        try {
            const { default: JASSUB } = await import('jassub');
            const created = new JASSUB({
                video: videoRef.value,
                subContent: script,
                // Arabic glyphs for scripts whose fonts are not available.
                fonts: [cairoArabicUrl],
                defaultFont: 'cairo',
                queryFonts: false,
                timeOffset: timeOffset.value,
            }) as unknown as JassubInstance;
            instance = created;
            await created.ready;
            if (instance !== created) {
                return false;
            }
            isActive.value = true;

            return true;
        } catch (error) {
            console.warn(
                'Styled subtitles unavailable, using plain text:',
                error,
            );
            await hide();

            return false;
        }
    };

    watch(timeOffset, (offset) => {
        if (instance) {
            instance.timeOffset = offset;
        }
    });

    onBeforeUnmount(() => {
        void hide();
    });

    return { isActive, show, hide };
}
