export interface SeekSpriteManifest {
    ready: boolean;
    interval: number;
    width: number;
    height: number;
    columns: number;
    rows: number;
    count: number;
    sprite_width: number;
    sprite_height: number;
    image_url: string;
}

export type SpriteTileCssStyle = {
    backgroundImage: string;
    backgroundRepeat: 'no-repeat';
    backgroundSize: string;
    backgroundPosition: string;
};

/**
 * Computes responsive CSS sprite-sheet tile styling for a timestamp without pixel-drift across
 * container breakpoints. Returns null when the manifest is missing or incomplete.
 */
export function computeSpriteTileStyle(
    manifest: SeekSpriteManifest | null | undefined,
    seconds: number,
): SpriteTileCssStyle | null {
    if (
        !manifest ||
        !manifest.ready ||
        manifest.count < 1 ||
        manifest.columns < 1 ||
        manifest.rows < 1 ||
        !manifest.image_url
    ) {
        return null;
    }

    const interval = Math.max(1, manifest.interval || 10);
    const index = Math.min(
        Math.max(0, Math.floor(Math.max(0, seconds) / interval)),
        manifest.count - 1,
    );
    const col = index % manifest.columns;
    const row = Math.floor(index / manifest.columns);
    const posX =
        manifest.columns > 1 ? (col / (manifest.columns - 1)) * 100 : 0;
    const posY = manifest.rows > 1 ? (row / (manifest.rows - 1)) * 100 : 0;

    return {
        backgroundImage: `url("${manifest.image_url}")`,
        backgroundRepeat: 'no-repeat',
        backgroundSize: `${manifest.columns * 100}% ${manifest.rows * 100}%`,
        backgroundPosition: `${posX}% ${posY}%`,
    };
}
