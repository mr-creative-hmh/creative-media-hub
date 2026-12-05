import { afterEach, describe, expect, it, vi } from 'vitest';

const sonner = vi.hoisted(() => ({
    success: vi.fn(),
    error: vi.fn(),
    warning: vi.fn(),
    info: vi.fn(),
    dismiss: vi.fn(),
}));

vi.mock('vue-sonner', () => ({ toast: sonner }));

import { useToast } from './useToast';

describe('useToast', () => {
    afterEach(() => {
        useToast().clear();
        vi.clearAllMocks();
    });

    it('passes an Undo action through to vue-sonner as {label, onClick}', () => {
        const onClick = vi.fn();
        const id = useToast().show('Download removed', 'info', {
            duration: 5000,
            action: { label: 'Undo', onClick },
        });

        expect(sonner.info).toHaveBeenCalledWith(
            'Download removed',
            expect.objectContaining({
                id,
                duration: 5000,
                action: { label: 'Undo', onClick },
            }),
        );
    });
});
