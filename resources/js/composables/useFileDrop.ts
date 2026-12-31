import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * A drag has ended when no dragover follows in this time. Browsers repeat it
 * at least about every 350 ms, also while the pointer stands still.
 */
const SILENCE_MS = 1000;
/** After dragleave: crossing from one element to the next brings a dragover at once. */
const LEFT_MS = 100;

/** An open dialog, drawer or image preview. */
const MODAL =
    '[data-slot="dialog-overlay"][data-state="open"], [data-slot="sheet-overlay"][data-state="open"]';

/**
 * Takes files dropped anywhere in the window while the calling component is
 * mounted, and keeps the browser from opening them, also where they aren't
 * accepted. Text, links and images dragged within the page are left alone.
 */
export function useFileDrop(options: {
    accepts: () => boolean;
    onFiles: (files: File[]) => void;
}) {
    /** Files are being dragged over the window, with nothing modal open. */
    const dragging = ref(false);
    /** Started in this page: browsers offer its images as files, too. */
    let ownDrag = false;
    let timer: ReturnType<typeof setTimeout> | undefined;

    function endAfter(ms: number): void {
        clearTimeout(timer);
        timer = setTimeout(end, ms);
    }

    function end(): void {
        clearTimeout(timer);
        dragging.value = false;
    }

    function hasFiles(event: DragEvent): boolean {
        return !ownDrag && !!event.dataTransfer?.types.includes('Files');
    }

    function isModalOpen(): boolean {
        return document.querySelector(MODAL) !== null;
    }

    function onDragOver(event: DragEvent): void {
        if (!hasFiles(event)) {
            return;
        }

        event.preventDefault();
        dragging.value = !isModalOpen();
        event.dataTransfer!.dropEffect =
            dragging.value && options.accepts() ? 'copy' : 'none';
        endAfter(SILENCE_MS);
    }

    function onDragLeave(): void {
        if (dragging.value) {
            endAfter(LEFT_MS);
        }
    }

    function onDrop(event: DragEvent): void {
        const files = hasFiles(event);
        ownDrag = false;
        end();

        if (!files) {
            return;
        }

        event.preventDefault();

        if (!isModalOpen() && options.accepts()) {
            options.onFiles([...event.dataTransfer!.files]);
        }
    }

    function onDragStart(): void {
        ownDrag = true;
    }

    // pointerdown as well: dragend is missing if the dragged element was removed.
    function forgetOwnDrag(): void {
        ownDrag = false;
    }

    const listeners = {
        dragenter: onDragOver,
        dragover: onDragOver,
        dragleave: onDragLeave,
        drop: onDrop,
        dragstart: onDragStart,
        dragend: forgetOwnDrag,
        pointerdown: forgetOwnDrag,
    };

    onMounted(() => {
        for (const [name, listener] of Object.entries(listeners)) {
            window.addEventListener(name, listener as EventListener, true);
        }
    });
    onBeforeUnmount(() => {
        clearTimeout(timer);

        for (const [name, listener] of Object.entries(listeners)) {
            window.removeEventListener(name, listener as EventListener, true);
        }
    });

    return { dragging };
}
