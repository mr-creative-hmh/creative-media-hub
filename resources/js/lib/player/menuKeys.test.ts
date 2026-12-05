import { describe, expect, it } from 'vitest';
import { menuFocusIndex } from './menuKeys';

describe('menuFocusIndex', () => {
    it('moves down and up with wrap-around', () => {
        expect(menuFocusIndex('ArrowDown', 2, 6)).toBe(3);
        expect(menuFocusIndex('ArrowDown', 5, 6)).toBe(0);
        expect(menuFocusIndex('ArrowUp', 0, 6)).toBe(5);
        expect(menuFocusIndex('ArrowUp', 3, 6)).toBe(2);
    });

    it('starts at an end when nothing in the menu has focus', () => {
        expect(menuFocusIndex('ArrowDown', -1, 6)).toBe(0);
        expect(menuFocusIndex('ArrowUp', -1, 6)).toBe(5);
    });

    it('jumps to the ends with Home and End', () => {
        expect(menuFocusIndex('Home', 4, 6)).toBe(0);
        expect(menuFocusIndex('End', 1, 6)).toBe(5);
    });

    it('leaves other keys and empty menus alone', () => {
        expect(menuFocusIndex('Enter', 1, 6)).toBeNull();
        expect(menuFocusIndex('ArrowDown', 0, 0)).toBeNull();
    });
});
