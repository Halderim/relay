import { onBeforeUnmount, onMounted } from 'vue';
import { isAtNewest } from '@/lib/newestMessage';

/**
 * Keeps the newest Message in view while the reader is there, whatever changes
 * the height of the page: a new Message, a Reaction, an edit or a growing
 * composer. A reader who has scrolled up stays where they are.
 *
 * It follows the page's actual height instead of being told about changes,
 * because Inertia applies prop changes asynchronously: scrolling right after
 * one still finds the old page.
 */
export function useNewestInView(startsAtNewest: boolean) {
    let atNewest = startsAtNewest;
    let height = 0;
    let observer: ResizeObserver | null = null;

    function scrollToEnd(): void {
        window.scrollTo({ top: document.documentElement.scrollHeight });
    }

    function onScroll(): void {
        atNewest = isAtNewest(
            window.innerHeight + window.scrollY,
            height,
            document.documentElement.scrollHeight,
        );
    }

    function onResize(): void {
        height = document.documentElement.scrollHeight;

        if (atNewest) {
            scrollToEnd();
        }
    }

    /** Go to the newest Message, from wherever the reader is, and stay there. */
    function showNewest(): void {
        atNewest = true;
        scrollToEnd();
    }

    onMounted(() => {
        height = document.documentElement.scrollHeight;
        window.addEventListener('scroll', onScroll, { passive: true });
        observer = new ResizeObserver(onResize);
        observer.observe(document.documentElement);
    });
    onBeforeUnmount(() => {
        window.removeEventListener('scroll', onScroll);
        observer?.disconnect();
    });

    return { showNewest };
}
