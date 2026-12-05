import { describe, expect, it } from 'vitest';
import en from '@/i18n/en.json';
import ar from '@/i18n/ar.json';
import {
    SHADER_LABEL_KEYS,
    SHADER_ORDER,
    isShaderPreset,
    nextShaderPreset,
} from './shaderPresets';

const lookup = (dict: Record<string, any>, key: string): unknown =>
    key.split('.').reduce<any>((value, part) => value?.[part], dict);

describe('shader presets', () => {
    it('steps through every preset and wraps back to standard', () => {
        expect(nextShaderPreset('standard')).toBe('clarity');
        expect(nextShaderPreset('clarity')).toBe('vivid');
        expect(nextShaderPreset('vivid')).toBe('night');
        expect(nextShaderPreset('night')).toBe('standard');
    });

    it('accepts only known presets from storage', () => {
        expect(isShaderPreset('vivid')).toBe(true);
        expect(isShaderPreset('sepia')).toBe(false);
        expect(isShaderPreset(null)).toBe(false);
    });

    it('names every preset in both languages', () => {
        for (const preset of SHADER_ORDER) {
            expect(lookup(en, SHADER_LABEL_KEYS[preset])).toEqual(
                expect.any(String),
            );
            expect(lookup(ar, SHADER_LABEL_KEYS[preset])).toEqual(
                expect.any(String),
            );
        }
    });
});
