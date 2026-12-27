import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** The Members the reader Blocked, whose Messages the client hides. */
export function useBlocked() {
    const page = usePage();
    const ids = computed(() => new Set(page.props.sidebar?.blockedIds ?? []));

    function isBlocked(memberId: number | null | undefined): boolean {
        return (
            memberId !== null &&
            memberId !== undefined &&
            ids.value.has(memberId)
        );
    }

    return { isBlocked };
}
