/**
 * Whether a <video> playing a server stream can jump to `localTarget` on its own.
 *
 * The server remux stream is piped from ffmpeg with `Accept-Ranges: none`, so the browser
 * reports it as not seekable (`seekable` is empty) even while `buffered` covers the target.
 * Setting `currentTime` then makes Chrome re-request the stream, which restarts from the
 * stream's first second, and later seeks stop working. Only seek in the element when the
 * target is both seekable and buffered; otherwise the caller restarts the stream at the target.
 */
export const canSeekInElement = (
    video: Pick<HTMLVideoElement, 'seekable' | 'buffered'>,
    localTarget: number,
): boolean => {
    if (localTarget < 0) {
        return false;
    }

    const isInside = (ranges: TimeRanges, minAhead: number): boolean => {
        for (let i = 0; i < ranges.length; i++) {
            if (
                localTarget >= ranges.start(i) &&
                ranges.end(i) - localTarget >= minAhead
            ) {
                return true;
            }
        }

        return false;
    };

    return isInside(video.seekable, 0) && isInside(video.buffered, 0.25);
};
