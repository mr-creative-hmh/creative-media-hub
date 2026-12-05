/**
 * The K-Lite style picture presets the player can apply to the video element.
 */
export type ShaderPreset = 'standard' | 'clarity' | 'vivid' | 'night';

/**
 * The order the shader control steps through.
 */
export const SHADER_ORDER: ShaderPreset[] = [
    'standard',
    'clarity',
    'vivid',
    'night',
];

/**
 * The i18n key of each preset's name, shared by the header control and the toast.
 */
export const SHADER_LABEL_KEYS: Record<ShaderPreset, string> = {
    standard: 'player.shader_standard',
    clarity: 'player.shader_clarity',
    vivid: 'player.shader_vivid',
    night: 'player.shader_night',
};

/**
 * Whether a stored value is a known preset.
 */
export function isShaderPreset(value: unknown): value is ShaderPreset {
    return SHADER_ORDER.includes(value as ShaderPreset);
}

/**
 * The preset after the given one, wrapping back to the first.
 */
export function nextShaderPreset(current: ShaderPreset): ShaderPreset {
    const index = SHADER_ORDER.indexOf(current);

    return SHADER_ORDER[(index + 1) % SHADER_ORDER.length];
}
