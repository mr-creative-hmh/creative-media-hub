import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createDeferredAction } from './deferredAction';

describe('createDeferredAction', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('runs once the delay has passed', () => {
        const run = vi.fn();
        const action = createDeferredAction({ delayMs: 5000, run });

        action.schedule();
        vi.advanceTimersByTime(4999);
        expect(run).not.toHaveBeenCalled();
        expect(action.isPending()).toBe(true);

        vi.advanceTimersByTime(1);
        expect(run).toHaveBeenCalledTimes(1);
        expect(action.isPending()).toBe(false);
    });

    it('never runs after undo', () => {
        const run = vi.fn();
        const action = createDeferredAction({ delayMs: 5000, run });

        action.schedule();
        expect(action.undo()).toBe(true);
        vi.advanceTimersByTime(10000);

        expect(run).not.toHaveBeenCalled();
        expect(action.undo()).toBe(false);
    });

    it('flush runs a pending action at once and only once', () => {
        const run = vi.fn(() => 'done');
        const action = createDeferredAction({ delayMs: 5000, run });

        action.schedule();
        expect(action.flush()).toBe('done');
        vi.advanceTimersByTime(10000);

        expect(run).toHaveBeenCalledTimes(1);
        expect(action.flush()).toBeUndefined();
    });

    it('flush does nothing when nothing is pending', () => {
        const run = vi.fn();
        const action = createDeferredAction({ delayMs: 5000, run });

        expect(action.flush()).toBeUndefined();
        action.schedule();
        action.undo();
        expect(action.flush()).toBeUndefined();
        expect(run).not.toHaveBeenCalled();
    });

    it('scheduling again restarts the window', () => {
        const run = vi.fn();
        const action = createDeferredAction({ delayMs: 5000, run });

        action.schedule();
        vi.advanceTimersByTime(4000);
        action.schedule();
        vi.advanceTimersByTime(4000);
        expect(run).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1000);
        expect(run).toHaveBeenCalledTimes(1);
    });
});
