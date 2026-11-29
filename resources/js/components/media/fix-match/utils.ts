import { isHttpError } from '@/lib/http';

/** Server message for a failed request, or the given fallback. */
export const errorMessage = (error: unknown, fallback: string): string =>
    isHttpError(error) ? (error.data?.message ?? fallback) : fallback;

/** Strips release tags, sequence prefixes and separators from a raw title and pulls out a 4-digit year. */
export const cleanTitleForSearch = (
    raw: string,
): { title: string; year: string } => {
    if (!raw) return { title: '', year: '' };

    let clean = raw.trim();
    let year = '';

    // Extract 4-digit year if present (e.g., Inception (2010) or Inception.2010)
    const yearMatch = clean.match(/\b(19\d\d|20\d\d)\b/);
    if (yearMatch) {
        year = yearMatch[1];
        clean = clean.replace(yearMatch[0], ' ');
    }

    // Strip common release quality tags
    clean = clean.replace(
        /\b(BluRay|BDRip|BRRip|WEBRip|WEB-DL|HDRip|DVDRip|1080p|720p|2160p|4K|x264|x265|HEVC|AAC|DTS|REMUX)\b/gi,
        ' ',
    );

    // Strip sequence prefixes like "1.", "02.", "3 - "
    clean = clean.replace(/^(\d{1,3})[-_.\s]+/, '');

    // Replace dots/underscores with spaces
    clean = clean
        .replace(/[._-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return { title: clean, year };
};
