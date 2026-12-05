/**
 * Translate a downloader status/stage value, falling back to the raw value for unknown ones.
 */
export function translateOrRaw(
    t: (key: string) => string,
    group: 'stages' | 'statuses',
    value: string,
): string {
    const key = `downloader.${group}.${value}`;
    const label = t(key);

    return label === key ? value : label;
}
