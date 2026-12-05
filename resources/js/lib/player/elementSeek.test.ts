import { describe, expect, it } from 'vitest';
import { canSeekInElement } from './elementSeek';

const ranges = (...spans: [number, number][]): TimeRanges => ({
    length: spans.length,
    start: (i: number) => spans[i][0],
    end: (i: number) => spans[i][1],
});

describe('canSeekInElement', () => {
    it('refuses a buffered target in a stream the browser cannot seek (the remux pipe)', () => {
        // What Chrome reports for the ffmpeg remux stream: 0-41 s buffered, nothing seekable.
        const video = { buffered: ranges([0.1, 41]), seekable: ranges() };

        expect(canSeekInElement(video, 28)).toBe(false);
        expect(canSeekInElement(video, 40)).toBe(false);
    });

    it('allows a target that is both seekable and buffered', () => {
        const video = { buffered: ranges([0, 41]), seekable: ranges([0, 600]) };

        expect(canSeekInElement(video, 28)).toBe(true);
    });

    it('refuses targets before the stream start or too close to the buffered end', () => {
        const video = { buffered: ranges([0, 41]), seekable: ranges([0, 600]) };

        expect(canSeekInElement(video, -3)).toBe(false);
        expect(canSeekInElement(video, 40.9)).toBe(false);
        expect(canSeekInElement(video, 120)).toBe(false);
    });
});
