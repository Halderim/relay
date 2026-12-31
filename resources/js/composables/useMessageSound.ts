import { onBeforeUnmount, onMounted, ref } from 'vue';
import { isAudible, playMessageSound, unlockAudio } from '@/lib/audio';
import { isPlayer, isQuiet } from '@/lib/messageSound';
import type { TabReport } from '@/lib/messageSound';

/** Per browser, like the appearance; on unless switched off. */
const ENABLED_KEY = 'chat.sound';
const LAST_PLAYED_KEY = 'chat.sound.lastPlayed';
const CHANNEL = 'chat.sound';

/** How long the tabs wait for each other's reports before one of them plays. */
const SETTLE_MS = 250;
/** Reports nobody asked for, about Messages this tab wasn't told of, are dropped after this. */
const FORGET_MS = 10_000;

const readEnabled = (): boolean =>
    typeof window === 'undefined' || localStorage.getItem(ENABLED_KEY) !== '0';

const enabled = ref(readEnabled());

/** The Member's switch. */
export function useSoundSwitch() {
    function setEnabled(value: boolean): void {
        enabled.value = value;
        // Reaches the other tabs through their storage event.
        localStorage.setItem(ENABLED_KEY, value ? '1' : '0');

        if (value) {
            void playMessageSound();
        }
    }

    return { enabled, setEnabled };
}

/**
 * Plays a sound for Messages meant for the Member, once per browser: the tabs
 * tell each other about each Message and settle which one plays. Used once,
 * where the Member's events arrive.
 */
export function useMessageSound() {
    // Not crypto.randomUUID(): it is missing on Instances without HTTPS.
    const tab = Math.random().toString(36).slice(2);
    const reports = new Map<number, { at: number; tabs: TabReport[] }>();
    let channel: BroadcastChannel | null = null;

    function collect(messageId: number, report: TabReport): void {
        const now = Date.now();

        for (const [id, { at }] of reports) {
            if (now - at > FORGET_MS) {
                reports.delete(id);
            }
        }

        const known = reports.get(messageId) ?? { at: now, tabs: [] };
        known.tabs.push(report);
        reports.set(messageId, known);
    }

    async function settle(messageId: number, arrivedAt: number): Promise<void> {
        const tabs = reports.get(messageId)?.tabs ?? [];
        reports.delete(messageId);

        const lastPlayedAt = Number(localStorage.getItem(LAST_PLAYED_KEY) ?? 0);

        if (
            !enabled.value ||
            isQuiet(arrivedAt, lastPlayedAt) ||
            !isPlayer(tab, tabs)
        ) {
            return;
        }

        // Taken before it plays, so that a Message right behind this one stays
        // quiet, and given back if the browser blocks it.
        localStorage.setItem(LAST_PLAYED_KEY, String(Date.now()));

        if (!(await playMessageSound())) {
            localStorage.setItem(LAST_PLAYED_KEY, String(lastPlayedAt));
        }
    }

    /**
     * A Message meant for the Member arrived. Every tab says so, also the one
     * that shows its conversation, which keeps the others quiet.
     */
    function announce(messageId: number, watched: boolean): void {
        const report = { tab, watched, audible: isAudible() };
        const arrivedAt = Date.now();

        channel?.postMessage({ messageId, report });

        if (!watched) {
            collect(messageId, report);
            setTimeout(() => void settle(messageId, arrivedAt), SETTLE_MS);
        }
    }

    function onStorage(event: StorageEvent): void {
        // The key is null when everything was cleared.
        if (event.key === ENABLED_KEY || event.key === null) {
            enabled.value = readEnabled();
        }
    }

    const gestures = ['pointerup', 'keydown'] as const;

    async function onGesture(): Promise<void> {
        if (enabled.value && (await unlockAudio())) {
            stopWaitingForGesture();
        }
    }

    function stopWaitingForGesture(): void {
        gestures.forEach((name) => window.removeEventListener(name, onGesture));
    }

    onMounted(() => {
        channel = new BroadcastChannel(CHANNEL);
        channel.onmessage = ({
            data,
        }: MessageEvent<{ messageId: number; report: TabReport }>) =>
            collect(data.messageId, data.report);
        window.addEventListener('storage', onStorage);
        gestures.forEach((name) => window.addEventListener(name, onGesture));
    });
    onBeforeUnmount(() => {
        channel?.close();
        window.removeEventListener('storage', onStorage);
        stopWaitingForGesture();
    });

    return { announce };
}
