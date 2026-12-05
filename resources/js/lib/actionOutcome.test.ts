import { describe, expect, it } from 'vitest';
import { actionOutcome } from './actionOutcome';

describe('actionOutcome', () => {
    it('treats false as a failure and anything else as done', () => {
        expect(actionOutcome(false)).toBe('error');
        expect(actionOutcome(undefined)).toBe('success');
        expect(actionOutcome(true)).toBe('success');
        expect(actionOutcome(0)).toBe('success');
    });
});
