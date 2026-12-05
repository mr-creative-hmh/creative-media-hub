import { computed } from 'vue';
import {
    isActivityCenterOpen,
    activeActivityTab,
    openActivityCenter as rawOpen,
    closeActivityCenter as rawClose,
    type ActivityTab,
} from './useActivityCenterState';
import { useScanner } from './useScanner';
import { useOrganizerPlan } from './useOrganizerPlan';
import { useOrganizerExecution } from './useOrganizerExecution';
import { useSubtitleJob } from './useSubtitleJob';
import { useDownloader } from './useDownloader';
import { useSegmentDetectionJob } from './useSegmentDetectionJob';

export function useActivityCenter() {
    const {
        isScanning,
        isPaused: isScanPaused,
        scanStatus,
        pauseScan,
        resumeScan,
        cancelScan,
    } = useScanner();
    const {
        isAnalyzing,
        isPaused: isPlanPaused,
        planJobStatus,
        pausePlanJob,
        resumePlanJob,
        cancelPlanJob,
    } = useOrganizerPlan();
    const {
        isMoving,
        isMovePaused,
        pause: pauseMove,
        resume: resumeMove,
        cancel: cancelMove,
    } = useOrganizerExecution();
    const {
        isSubtitleRunning,
        isSubtitlePaused,
        subtitleStatus,
        pauseHealthJob,
        resumeHealthJob,
        cancelHealthJob,
    } = useSubtitleJob();
    const { activeDownloads } = useDownloader();
    const {
        isSegmentRunning,
        isSegmentPaused,
        startSegmentJob,
        pauseSegmentJob,
    } = useSegmentDetectionJob();

    // The organizer tab covers both planning and moving files.
    const isOrganizerRunning = computed(
        () => isAnalyzing.value || isMoving.value,
    );
    const isOrganizerPaused = computed(
        () => isPlanPaused.value || isMovePaused.value,
    );

    const activeDownloadsCount = computed(() => activeDownloads.value.length);

    /** Background jobs plus active downloads: what the sidebar / nav badges count. */
    const activeJobsCount = computed(() => {
        let count = activeDownloadsCount.value;
        if (isScanning.value || isScanPaused.value) count++;
        if (isOrganizerRunning.value || isOrganizerPaused.value) count++;
        if (isSubtitleRunning.value || isSubtitlePaused.value) count++;
        if (isSegmentRunning.value) count++;
        return count;
    });

    /** A pausable background job is running (downloads excluded). */
    const isAnyJobRunning = computed(
        () =>
            isScanning.value ||
            isOrganizerRunning.value ||
            isSubtitleRunning.value ||
            isSegmentRunning.value,
    );
    const isAnyRunning = computed(
        () => isAnyJobRunning.value || activeDownloadsCount.value > 0,
    );
    const isAnyPaused = computed(
        () =>
            isScanPaused.value ||
            isOrganizerPaused.value ||
            isSubtitlePaused.value ||
            isSegmentPaused.value,
    );
    const isAnyActive = computed(() => activeJobsCount.value > 0);

    const openActivityCenter = (tab?: ActivityTab) => {
        if (tab) {
            rawOpen(tab);
        } else {
            // Auto-detect which tab is active
            if (isScanning.value || isScanPaused.value) {
                rawOpen('scanner');
            } else if (isOrganizerRunning.value || isOrganizerPaused.value) {
                rawOpen('organizer');
            } else if (isSubtitleRunning.value || isSubtitlePaused.value) {
                rawOpen('subtitles');
            } else if (isSegmentRunning.value) {
                rawOpen('segments');
            } else {
                rawOpen('scanner');
            }
        }
    };

    const closeActivityCenter = () => {
        rawClose();
    };

    // Downloads have their own controls on the Downloader page; these act on the jobs only.
    const pauseAll = async () => {
        const promises: Promise<any>[] = [];
        if (isScanning.value) promises.push(pauseScan());
        if (isAnalyzing.value) promises.push(pausePlanJob());
        if (isMoving.value) promises.push(pauseMove());
        if (isSubtitleRunning.value) promises.push(pauseHealthJob());
        if (isSegmentRunning.value) promises.push(pauseSegmentJob());
        await Promise.allSettled(promises);
    };

    const resumeAll = async () => {
        const promises: Promise<any>[] = [];
        if (isScanPaused.value) promises.push(resumeScan());
        if (isPlanPaused.value) promises.push(resumePlanJob());
        if (isMovePaused.value) promises.push(resumeMove());
        if (isSubtitlePaused.value) promises.push(resumeHealthJob());
        if (isSegmentPaused.value) promises.push(startSegmentJob());
        await Promise.allSettled(promises);
    };

    const cancelAll = async () => {
        const promises: Promise<any>[] = [];
        if (isScanning.value || isScanPaused.value) promises.push(cancelScan());
        if (isAnalyzing.value || isPlanPaused.value)
            promises.push(cancelPlanJob());
        if (isMoving.value || isMovePaused.value) promises.push(cancelMove());
        if (isSubtitleRunning.value || isSubtitlePaused.value)
            promises.push(cancelHealthJob());
        await Promise.allSettled(promises);
    };

    return {
        isActivityCenterOpen,
        activeTab: activeActivityTab,
        activeJobsCount,
        activeDownloadsCount,
        isAnyJobRunning,
        isAnyRunning,
        isAnyPaused,
        isAnyActive,
        scanStatus,
        planJobStatus,
        subtitleStatus,
        openActivityCenter,
        closeActivityCenter,
        pauseAll,
        resumeAll,
        cancelAll,
    };
}
