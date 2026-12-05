import { describe, expect, it } from 'vitest';
import { getStageState, getStageSummary } from './downloadStages';

describe('getStageSummary', () => {
    it('starts at the first stage while downloading', () => {
        expect(
            getStageSummary({ status: 'downloading', workflow_stage: null }),
        ).toEqual({
            current: 1,
            total: 5,
            stage: 'downloading',
            state: 'active',
            percent: 20,
        });
    });

    it('reports the running stage in the middle of the pipeline', () => {
        const summary = getStageSummary({
            status: 'completed',
            workflow_stage: 'organizing',
        });

        expect(summary.current).toBe(3);
        expect(summary.stage).toBe('organizing');
        expect(summary.state).toBe('active');
        expect(summary.percent).toBe(60);
    });

    it('shows the last stage as done once everything is complete', () => {
        expect(
            getStageSummary({ status: 'completed', workflow_stage: null }),
        ).toMatchObject({
            current: 5,
            stage: 'ready',
            state: 'completed',
            percent: 100,
        });
    });

    it('points at the stage that failed', () => {
        expect(
            getStageSummary({ status: 'failed', workflow_stage: 'verifying' }),
        ).toMatchObject({ current: 2, stage: 'verifying', state: 'failed' });
    });
});

describe('getStageState', () => {
    it('marks earlier stages of a failed item as completed', () => {
        const item = { status: 'failed', workflow_stage: 'scanning' } as const;

        expect(getStageState(item, 'downloading')).toBe('completed');
        expect(getStageState(item, 'ready')).toBe('pending');
    });
});
