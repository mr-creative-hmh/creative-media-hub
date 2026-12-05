import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRelativeSeekQueue } from './relativeSeekQueue';

describe('createRelativeSeekQueue', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('adds up quick presses even when playback time changes meanwhile', () => {
        let playhead = 20;
        const run = vi.fn();
        const queue = createRelativeSeekQueue({
            currentTime: () => playhead,
            duration: () => 3000,
            run,
        });

        queue.add(5);
        playhead = 20.25; // timeupdate fires while the seek waits
        queue.add(5);
        queue.add(5);
        vi.advanceTimersByTime(150);

        expect(run).toHaveBeenCalledTimes(1);
        expect(run).toHaveBeenCalledWith(35);
        expect(queue.pendingTarget()).toBeNull();
    });

    it('clamps to the start and the end', () => {
        const run = vi.fn();
        const queue = createRelativeSeekQueue({
            currentTime: () => 3,
            duration: () => 100,
            run,
        });

        expect(queue.add(-10)).toBe(0);
        vi.advanceTimersByTime(150);
        expect(queue.add(500)).toBe(100);
    });
});

describe('createRelativeSeekQueue delay', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('reads the delay each time so a server stream can wait longer', () => {
        const run = vi.fn();
        const queue = createRelativeSeekQueue({
            currentTime: () => 0,
            duration: () => 100,
            run,
            delayMs: () => 450,
        });

        queue.add(5);
        vi.advanceTimersByTime(300);
        queue.add(5);
        vi.advanceTimersByTime(449);
        expect(run).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(run).toHaveBeenCalledWith(10);
    });
});
