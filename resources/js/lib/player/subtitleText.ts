/**
 * Turn one raw subtitle text line (SRT/VTT, often converted from ASS) into safe display HTML.
 *
 * Cues are rendered with `v-html`, and subtitle files come from the internet, so everything is
 * escaped first; only simple <i>, <b> and <u> styling is let back in. ASS override blocks such as
 * `{\fnArabic Typesetting\fs28\c&H000000&}` are removed instead of being shown as text, and
 * ASS line breaks (`\N`) / hard spaces (`\h`) are honoured.
 */
export function sanitizeCueLine(line: string): string {
    const withoutOverrides = line.replace(/\{\\[^}]*\}/g, '');

    const escaped = withoutOverrides
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    return escaped
        .replace(/&lt;(\/?)([ibu])&gt;/gi, '<$1$2>')
        .replace(/\\N/g, '<br>')
        .replace(/\\h/g, '&nbsp;')
        .trim();
}
