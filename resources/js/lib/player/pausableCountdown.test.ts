import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createPausableCountdown } from './pausableCountdown';

describe('createPausableCountdown', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('runs onDone once the full duration has passed', () => {
        const onDone = vi.fn();
        const countdown = createPausableCountdown(10_000, onDone);

        countdown.start();
        vi.advanceTimersByTime(9_999);
        expect(onDone).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1);
        expect(onDone).toHaveBeenCalledOnce();
    });

    it('does not count time while paused and continues with what was left', () => {
        const onDone = vi.fn();
        const countdown = createPausableCountdown(10_000, onDone);

        countdown.start();
        vi.advanceTimersByTime(4_000);
        countdown.pause();
        expect(countdown.remaining()).toBe(6_000);

        vi.advanceTimersByTime(60_000);
        expect(onDone).not.toHaveBeenCalled();

        countdown.resume();
        vi.advanceTimersByTime(5_999);
        expect(onDone).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(onDone).toHaveBeenCalledOnce();
    });

    it('ignores pause and resume when it is not running or paused', () => {
        const onDone = vi.fn();
        const countdown = createPausableCountdown(1_000, onDone);

        countdown.resume();
        vi.advanceTimersByTime(5_000);
        expect(onDone).not.toHaveBeenCalled();

        countdown.start();
        countdown.pause();
        countdown.pause();
        countdown.resume();
        countdown.resume();
        vi.advanceTimersByTime(1_000);
        expect(onDone).toHaveBeenCalledOnce();
    });

    it('never fires after cancel, even if resumed', () => {
        const onDone = vi.fn();
        const countdown = createPausableCountdown(1_000, onDone);

        countdown.start();
        countdown.pause();
        countdown.cancel();
        countdown.resume();
        vi.advanceTimersByTime(5_000);

        expect(onDone).not.toHaveBeenCalled();
    });
});
