import { computed } from 'vue';
import type { ComputedRef } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Whether the signed-in profile is an administrator (library tools: scanner, organizer, downloads).
 */
export function useIsAdmin(): ComputedRef<boolean> {
    const page = usePage();

    return computed(() => {
        const user = page.props.auth?.user as
            | { is_admin?: boolean; role?: string }
            | null
            | undefined;

        return Boolean(user?.is_admin || user?.role === 'admin');
    });
}
