import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { Ref } from 'vue';

/* eslint-disable @typescript-eslint/no-explicit-any -- the vendor interactive metadata is untyped */

export type ChoiceLanguage = 'ar' | 'en' | 'fr';

export interface UseInteractiveBranchesOptions {
    videoRef: Ref<HTMLVideoElement | null>;
    choiceLang: Ref<ChoiceLanguage>;
    /** Called after every programmatic seek with the new time in seconds. */
    onSeek?: (seconds: number) => void;
}

const VENDOR_SCRIPTS = [
    '/vendor/bandersnatch/bandersnatch.js',
    '/vendor/bandersnatch/SegmentMap.js',
    '/vendor/bandersnatch/choices_en.js',
    '/vendor/bandersnatch/choices_ar.js',
    '/vendor/bandersnatch/choices_fr.js',
];

const PHONE_CODE = '20541';

const loadScript = (src: string): Promise<void> => {
    return new Promise((resolve, reject) => {
        if (document.querySelector(`script[src="${src}"]`)) {
            resolve();
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.async = false;
        s.onload = () => resolve();
        s.onerror = () => reject(new Error(`Failed to load ${src}`));
        document.head.appendChild(s);
    });
};

const preconditionToJS = (cond: any): string => {
    if (!cond) {
        return 'true';
    }
    if (cond[0] === 'persistentState') {
        return `JSON.parse(localStorage.getItem("persistentState_${cond[1]}") || "null")`;
    } else if (cond[0] === 'not') {
        return `!(${preconditionToJS(cond[1])})`;
    } else if (cond[0] === 'and') {
        return `(${cond.slice(1).map(preconditionToJS).join(' && ')})`;
    } else if (cond[0] === 'or') {
        return `(${cond.slice(1).map(preconditionToJS).join(' || ')})`;
    } else if (cond[0] === 'eql' && cond.length === 3) {
        return `(${preconditionToJS(cond[1])} == ${preconditionToJS(cond[2])})`;
    } else if (cond === false) {
        return 'false';
    } else if (cond === true) {
        return 'true';
    } else if (typeof cond === 'string') {
        return JSON.stringify(cond);
    }

    return 'true';
};

const evalPrecondition = (precondition: any): boolean => {
    if (!precondition) {
        return true;
    }
    try {
        const js = preconditionToJS(precondition);

        // Preconditions come from the bundled story metadata, not user input.
        // eslint-disable-next-line typescript/no-implied-eval
        return Boolean(Function(`"use strict"; return (${js});`)());
    } catch {
        return true;
    }
};

/**
 * Branching engine for interactive episodes: choice points, branch timers, segment jumps and the
 * persistent story state. Playback, subtitles and keys stay with the shared cinema composables.
 */
export function useInteractiveBranches(options: UseInteractiveBranchesOptions) {
    const { videoRef } = options;
    const ls: Storage = window.localStorage;

    const currentChoiceMoment = ref<any>(null);
    const choiceCaption = ref('');
    const choiceProgress = ref(0);
    const highlightedChoiceIndex = ref(-1);
    const isChoiceSelected = ref(false);
    const selectedDigits = ref<string[]>([]);
    const currentChapterName = ref('1A');
    const currentMs = ref(0);
    const isReady = ref(false);
    const isPhoneScene = computed(
        () => currentChoiceMoment.value?.type === 'scene:cs_bs_phone',
    );
    const hasOpenChoice = computed(
        () =>
            !!currentChoiceMoment.value?.choices?.length &&
            !isChoiceSelected.value,
    );

    let bv: any = null;
    let choicePoints: any = null;
    let momentsBySegment: any = null;
    let segmentGroups: any = null;
    let segmentMap: any = null;
    let moments: any = null;

    let timerId: ReturnType<typeof setTimeout> | undefined;
    let lastMs = 0;
    let currentSegment: string | null = null;
    let lastSegment: string | null = null;
    let prevSegment: string | null = null;
    let lastMoments: Record<string, any> = {};
    let nextChoice = -1;
    let chosenNextSegment: string | null = null;

    const getCurrentMs = () =>
        videoRef.value ? Math.round(videoRef.value.currentTime * 1000.0) : 0;

    const seedPersistentState = () => {
        for (const k in bv.stateHistory) {
            ls['persistentState_' + k] = JSON.stringify(bv.stateHistory[k]);
        }
        ls['initialized'] = 't';
    };

    const updateChoiceTranslations = () => {
        const w = window as any;
        let trans = w.en;
        if (options.choiceLang.value === 'ar' && w.ar) {
            trans = w.ar;
        }
        if (options.choiceLang.value === 'fr' && w.fr) {
            trans = w.fr;
        }

        moments = JSON.parse(JSON.stringify(momentsBySegment));
        for (const key in trans) {
            if (!moments[key]) {
                continue;
            }
            for (const moment of moments[key]) {
                for (const c of moment.choices ?? []) {
                    if (c.id && c.id in trans[key]) {
                        c.text = trans[key][c.id];
                    }
                }
            }
        }
    };

    const checkPrecondition = (preconditionId: string): boolean =>
        evalPrecondition(bv.preconditions[preconditionId]);

    const resolveSegmentGroup = (sg: string): string => {
        const results: string[] = [];
        if (!segmentGroups[sg]) {
            return sg;
        }
        for (const v of segmentGroups[sg]) {
            if (v.precondition && !checkPrecondition(v.precondition)) {
                continue;
            }
            if (v.segmentGroup) {
                results.push(resolveSegmentGroup(v.segmentGroup));
            } else if (v.segment) {
                results.push(v.segment);
            } else {
                if (typeof v === 'string' && !checkPrecondition(v)) {
                    continue;
                }
                results.push(v);
            }
        }

        return results[0] || sg;
    };

    const getSegmentId = (ms: number): string | null => {
        if (!segmentMap?.segments) {
            return null;
        }
        for (const [k, v] of Object.entries(
            segmentMap.segments as Record<string, any>,
        )) {
            if (ms >= v.startTimeMs && (!v.endTimeMs || ms < v.endTimeMs)) {
                return k;
            }
        }

        return null;
    };

    const getSegmentMs = (segmentId: string): number =>
        segmentMap?.segments?.[segmentId]?.startTimeMs || 0;

    const segmentMoments = (segmentId: string): any[] =>
        moments?.[segmentId] || momentsBySegment?.[segmentId] || [];

    const getMoments = (segmentId: string, ms: number): Record<string, any> => {
        const result: Record<string, any> = {};
        segmentMoments(segmentId).forEach((m, i) => {
            if (
                ms >= m.startMs &&
                ms < m.endMs &&
                evalPrecondition(m.precondition)
            ) {
                result[`${segmentId}/${i}`] = m;
            }
        });

        return result;
    };

    const applyImpression = (impressionData: any) => {
        if (impressionData && impressionData.type === 'userState') {
            for (const [variable, value] of Object.entries(
                impressionData.data.persistent,
            )) {
                ls.setItem(
                    'persistentState_' + variable,
                    JSON.stringify(value),
                );
            }
        }
    };

    const momentStart = (m: any) => {
        if (m.choices) {
            currentChoiceMoment.value = m;
            highlightedChoiceIndex.value = -1;
            isChoiceSelected.value = false;
            chosenNextSegment = null;
            selectedDigits.value = [];
            choiceCaption.value = choicePoints[m.id]?.description || '';
        }
        applyImpression(m.impressionData);
    };

    const momentUpdate = (m: any, ms: number) => {
        if (m.choices) {
            choiceProgress.value = Math.max(
                0,
                Math.min(
                    100,
                    100 - ((ms - m.startMs) * 100.0) / (m.endMs - m.startMs),
                ),
            );
        }
    };

    const momentEnd = (m: any) => {
        if (m.choices) {
            currentChoiceMoment.value = null;
            choiceProgress.value = 0;
            selectedDigits.value = [];
        }
    };

    const seek = (ms: number) => {
        const video = videoRef.value;
        if (!video) {
            return;
        }
        const targetSec = ms / 1000.0;
        if (video.readyState >= 1) {
            video.currentTime = targetSec;
            options.onSeek?.(targetSec);
        } else {
            const onLoaded = () => {
                video.currentTime = targetSec;
                options.onSeek?.(targetSec);
                video.removeEventListener('loadedmetadata', onLoaded);
            };
            video.addEventListener('loadedmetadata', onLoaded);
        }
        onTimeUpdate();
    };

    const playSegment = (segmentId: string, noSeek = false): boolean => {
        if (!segmentId) {
            segmentId = segmentMap?.initialSegment || '1A';
        }
        currentSegment = segmentId;
        currentChapterName.value = segmentId;
        const oldSegment = getSegmentId(getCurrentMs());
        if (!noSeek || oldSegment !== segmentId) {
            seek(getSegmentMs(segmentId));

            return true;
        }

        return false;
    };

    const playNextSegment = (prevSeg: string): boolean => {
        let nextSeg: string | null = null;

        // 1. A choice the viewer made wins.
        if (chosenNextSegment) {
            nextSeg = chosenNextSegment;
            chosenNextSegment = null;
            isChoiceSelected.value = false;
            currentChoiceMoment.value = null;
        } else if (
            nextChoice >= 0 &&
            currentChoiceMoment.value?.choices?.[nextChoice]
        ) {
            const x = currentChoiceMoment.value.choices[nextChoice];
            if (x.segmentId) {
                nextSeg = x.segmentId;
            } else if (x.sg) {
                nextSeg = resolveSegmentGroup(x.sg);
            }
            applyImpression(x.impressionData);
            nextChoice = -1;
            currentChoiceMoment.value = null;
            isChoiceSelected.value = false;
        }

        // 2. Default branch when the timer ran out.
        if (!nextSeg && prevSeg && prevSeg in segmentGroups) {
            nextSeg = resolveSegmentGroup(prevSeg);
        }
        if (!nextSeg && prevSeg && segmentMap.segments[prevSeg]?.defaultNext) {
            nextSeg = segmentMap.segments[prevSeg].defaultNext;
        }

        if (!nextSeg) {
            return false;
        }

        ls.setItem('breadcrumb_' + nextSeg, prevSeg);

        return playSegment(nextSeg, true);
    };

    function onTimeUpdate(): void {
        if (!videoRef.value || !isReady.value) {
            return;
        }
        const ms = getCurrentMs();
        currentMs.value = ms;

        currentSegment = getSegmentId(ms);
        if (currentSegment) {
            currentChapterName.value = currentSegment;
        }
        const segment = currentSegment
            ? segmentMap.segments[currentSegment]
            : null;

        if (timerId) {
            clearTimeout(timerId);
            timerId = undefined;
        }

        const timeElapsed = ms - lastMs;
        const seeked = timeElapsed < 0 || timeElapsed >= 2000;
        lastMs = ms;

        if (lastSegment !== currentSegment) {
            prevSegment = lastSegment;
            lastSegment = currentSegment;
            if (!seeked && prevSegment && playNextSegment(prevSegment)) {
                return;
            }
        }

        const currentMoments = currentSegment
            ? getMoments(currentSegment, ms)
            : {};

        for (const k in lastMoments) {
            if (!(k in currentMoments)) {
                momentEnd(lastMoments[k]);
            }
        }
        for (const k in lastMoments) {
            if (k in currentMoments) {
                momentUpdate(lastMoments[k], ms);
            }
        }
        for (const k in currentMoments) {
            if (!(k in lastMoments)) {
                momentStart(currentMoments[k]);
            }
        }
        lastMoments = currentMoments;

        if (currentSegment) {
            ls.setItem('bandersnatch_place', '#' + currentSegment);
        }

        // Wake up exactly at the next moment boundary instead of waiting for timeupdate.
        let nextEvent = segment ? segment.endTimeMs : 0;
        for (const k in currentMoments) {
            if (currentMoments[k].endMs < nextEvent) {
                nextEvent = currentMoments[k].endMs;
            }
        }
        if (currentSegment) {
            for (const m of segmentMoments(currentSegment)) {
                if (ms < m.startMs && m.startMs < nextEvent) {
                    nextEvent = m.startMs;
                }
            }
        }
        const timeLeft = nextEvent - ms;
        if (timeLeft > 0 && timeLeft < 2000) {
            timerId = setTimeout(onTimeUpdate, timeLeft);
        }
    }

    const playHash = (hash: string) => {
        if (!hash) {
            return;
        }
        hash = hash.replace(/^#/, '');
        if (hash[0] === 't') {
            seek(Number(Math.round(Number(hash.slice(1)) * 1000.0)));

            return;
        }
        const [segmentId, momentIndex] = hash.split('/');
        const moment =
            momentIndex !== undefined
                ? momentsBySegment?.[segmentId]?.[momentIndex]
                : null;
        seek(moment ? moment.startMs : getSegmentMs(segmentId));
    };

    /**
     * Loads the vendor metadata and restores the saved place; throws when the metadata is missing.
     */
    const start = async (): Promise<void> => {
        isReady.value = false;
        for (const src of VENDOR_SCRIPTS) {
            await loadScript(src);
        }

        const w = window as any;
        if (!w.bandersnatch || !w.SegmentMap) {
            throw new Error(
                'Interactive metadata variables failed to initialize',
            );
        }

        segmentMap = w.SegmentMap;
        bv = w.bandersnatch.videos['80988062'].interactiveVideoMoments.value;
        choicePoints =
            bv.choicePointNavigatorMetadata.choicePointsMetadata.choicePoints;
        momentsBySegment = bv.momentsBySegment;
        segmentGroups = bv.segmentGroups;

        if (!('initialized' in ls)) {
            seedPersistentState();
        }

        updateChoiceTranslations();
    };

    /** Marks the engine ready and jumps to the saved place (or the first segment). */
    const restorePlace = () => {
        isReady.value = true;
        const savedPlace = ls.getItem('bandersnatch_place');
        if (savedPlace) {
            playHash(savedPlace);
        } else {
            playSegment(segmentMap.initialSegment);
        }
    };

    const handleChoice = (index: number) => {
        const m = currentChoiceMoment.value;
        if (!m?.choices || isChoiceSelected.value || isNaN(index)) {
            return;
        }

        highlightedChoiceIndex.value = index;
        isChoiceSelected.value = true;
        nextChoice = index;

        const x = m.choices[index];
        if (!x) {
            return;
        }

        if (x.segmentId) {
            chosenNextSegment = x.segmentId;
        } else if (x.sg) {
            chosenNextSegment = resolveSegmentGroup(x.sg);
        }
        applyImpression(x.impressionData);

        // Jump straight away unless the scene must play out first.
        if (!m.config?.disableImmediateSceneTransition) {
            currentChoiceMoment.value = null;
            isChoiceSelected.value = false;
            if (chosenNextSegment) {
                const seg = chosenNextSegment;
                chosenNextSegment = null;
                playSegment(seg);
            } else if (prevSegment) {
                playNextSegment(prevSegment);
            }
        }
    };

    const selectDigit = (digit: string) => {
        if (selectedDigits.value.length >= PHONE_CODE.length) {
            return;
        }
        selectedDigits.value.push(digit);
        if (selectedDigits.value.length === PHONE_CODE.length) {
            handleChoice(selectedDigits.value.join('') === PHONE_CODE ? 0 : 1);
        }
    };

    const backspaceDigit = () => {
        selectedDigits.value.pop();
    };

    const jumpForward = () => {
        const ms = getCurrentMs();
        const segmentId = getSegmentId(ms);
        if (!segmentId) {
            return;
        }

        let interactionMs = 0;
        for (const m of momentsBySegment[segmentId] || []) {
            if (
                m.startMs > ms &&
                (interactionMs === 0 || m.startMs < interactionMs)
            ) {
                interactionMs = m.startMs;
            }
        }

        if (interactionMs) {
            seek(interactionMs);
        } else {
            playNextSegment(segmentId);
        }
    };

    const jumpBack = () => {
        const ms = getCurrentMs();
        const segmentId = getSegmentId(ms);
        if (!segmentId) {
            return;
        }
        const segment = segmentMap.segments[segmentId];

        let interactionMs = 0;
        let inMoment = false;
        for (const m of momentsBySegment[segmentId] || []) {
            if (m.endMs < ms && m.startMs > interactionMs) {
                interactionMs = m.startMs;
            }
            if (
                m.startMs !== segment?.startTimeMs &&
                m.startMs <= ms &&
                ms < m.endMs
            ) {
                inMoment = true;
            }
        }

        if (interactionMs) {
            seek(interactionMs);
        } else if (inMoment && segment) {
            seek(segment.startTimeMs);
        } else {
            const prev = ls.getItem('breadcrumb_' + segmentId);
            if (prev && segmentMap.segments[prev]) {
                interactionMs = segmentMap.segments[prev].startTimeMs;
                for (const m of momentsBySegment[prev] || []) {
                    if (m.startMs > interactionMs) {
                        interactionMs = m.startMs;
                    }
                }
                seek(interactionMs);
            } else {
                seek(0);
            }
        }
    };

    /** Left/right arrow: pick the first/second choice while one is open, else jump scenes. */
    const handleArrow = (direction: -1 | 1) => {
        const choiceIndex = direction < 0 ? 0 : 1;
        if (
            hasOpenChoice.value &&
            currentChoiceMoment.value.choices.length > choiceIndex
        ) {
            handleChoice(choiceIndex);
        } else if (direction < 0) {
            jumpBack();
        } else {
            jumpForward();
        }
    };

    const replaySegment = () => {
        if (currentSegment) {
            playSegment(currentSegment);
        }
    };

    /** Clears every saved decision and starts the story from the beginning. */
    const resetStory = () => {
        try {
            for (const k in localStorage) {
                if (
                    k.startsWith('persistentState_') ||
                    k.startsWith('breadcrumb_') ||
                    k === 'bandersnatch_place'
                ) {
                    localStorage.removeItem(k);
                }
            }
            if (bv?.stateHistory) {
                seedPersistentState();
            }
        } catch {}

        chosenNextSegment = null;
        isChoiceSelected.value = false;
        currentChoiceMoment.value = null;
        nextChoice = -1;
        selectedDigits.value = [];

        const initialSeg = segmentMap?.initialSegment || '1A';
        currentSegment = initialSeg;
        currentChapterName.value = initialSeg;
        seek(0);
    };

    watch(options.choiceLang, () => {
        if (!momentsBySegment) {
            return;
        }
        updateChoiceTranslations();
        if (currentChoiceMoment.value && currentSegment) {
            const active = getMoments(currentSegment, getCurrentMs());
            for (const k in active) {
                if (active[k].choices) {
                    currentChoiceMoment.value = active[k];
                }
            }
        }
    });

    onBeforeUnmount(() => {
        if (timerId) {
            clearTimeout(timerId);
        }
    });

    return {
        currentChoiceMoment,
        choiceCaption,
        choiceProgress,
        highlightedChoiceIndex,
        isChoiceSelected,
        selectedDigits,
        currentChapterName,
        currentMs,
        isPhoneScene,
        start,
        restorePlace,
        onTimeUpdate,
        handleChoice,
        handleArrow,
        selectDigit,
        backspaceDigit,
        jumpForward,
        jumpBack,
        replaySegment,
        resetStory,
    };
}
