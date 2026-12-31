/**
 * Scroll to a Message already on the page: into the middle of the window, or,
 * if it is too tall for that, to its start, which would end up above the window.
 */
export function scrollToMessage(
    id: number | undefined,
    behavior: ScrollBehavior = 'auto',
): HTMLElement | null {
    const message = document.getElementById(`message-${id}`);
    const fits = (message?.offsetHeight ?? 0) < window.innerHeight / 2;

    message?.scrollIntoView({ behavior, block: fits ? 'center' : 'start' });

    return message;
}
