import type { DownloadItem } from '@/composables/useDownloader';

export const DOWNLOAD_STAGES = [
    'downloading',
    'verifying',
    'organizing',
    'scanning',
    'ready',
] as const;

export type DownloadStage = (typeof DOWNLOAD_STAGES)[number];

export type DownloadStageState = 'completed' | 'active' | 'pending' | 'failed';

type StageItem = Pick<DownloadItem, 'status' | 'workflow_stage'>;

/**
 * Index of a workflow stage in the pipeline; unknown or empty stages count as the first.
 */
export function getStageIndex(stage?: string | null): number {
    if (!stage) {
        return 0;
    }

    const index = DOWNLOAD_STAGES.indexOf(stage as DownloadStage);

    return index >= 0 ? index : 0;
}

/**
 * Whether one stage of an item's pipeline is done, running, waiting or failed.
 */
export function getStageState(
    item: StageItem,
    stage: DownloadStage,
): DownloadStageState {
    if (item.status === 'failed') {
        if (item.workflow_stage === stage) {
            return 'failed';
        }

        return getStageIndex(item.workflow_stage) > getStageIndex(stage)
            ? 'completed'
            : 'pending';
    }

    if (
        item.workflow_stage === 'ready' ||
        (item.status === 'completed' && !item.workflow_stage)
    ) {
        return 'completed';
    }

    const currentIndex = getStageIndex(item.workflow_stage || 'downloading');
    const stageIndex = getStageIndex(stage);

    if (stageIndex < currentIndex) {
        return 'completed';
    }

    if (stageIndex === currentIndex) {
        return item.status === 'downloading' || item.status === 'completed'
            ? 'active'
            : 'pending';
    }

    return 'pending';
}

/**
 * The compact "Stage N of M" summary used on phones: the current stage,
 * its state, and how far along the pipeline the item is (0–100).
 */
export function getStageSummary(item: StageItem): {
    current: number;
    total: number;
    stage: DownloadStage;
    state: DownloadStageState;
    percent: number;
} {
    const total = DOWNLOAD_STAGES.length;
    const allDone = DOWNLOAD_STAGES.every(
        (stage) => getStageState(item, stage) === 'completed',
    );
    const index = allDone
        ? total - 1
        : getStageIndex(item.workflow_stage || 'downloading');
    const stage = DOWNLOAD_STAGES[index];

    return {
        current: index + 1,
        total,
        stage,
        state: getStageState(item, stage),
        percent: Math.round(((index + 1) / total) * 100),
    };
}
