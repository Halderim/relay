import messageSoundUrl from '../../sounds/message.wav';

/**
 * Plays the app's one sound through the Web Audio API: once a click or key press
 * has unlocked it, it plays at any time, in Safari too, where an <audio>
 * element would need a click for every sound.
 */
let context: AudioContext | null = null;
let sound: Promise<AudioBuffer> | null = null;

/** How long the browser gets to start audio before it counts as blocked. */
const START_TIMEOUT_MS = 500;

/** Whether the browser is expected to let this tab play. */
export function isAudible(): boolean {
    return (
        context?.state === 'running' ||
        (navigator.userActivation?.hasBeenActive ?? false)
    );
}

async function start(): Promise<AudioContext | null> {
    context ??= new AudioContext();

    if (context.state !== 'running') {
        // While the browser blocks audio, resume() stays pending until the next click.
        await Promise.race([
            context.resume(),
            new Promise((resolve) => setTimeout(resolve, START_TIMEOUT_MS)),
        ]);
    }

    // The type still remembers the check above, not that resume() changes it.
    return (context.state as AudioContextState) === 'running' ? context : null;
}

/** Call from a click or key press, so that later sounds may play without one. */
export async function unlockAudio(): Promise<boolean> {
    try {
        return (await start()) !== null;
    } catch {
        return false;
    }
}

/**
 * Play the sound now, or not at all: one the browser blocks isn't made up for
 * later. Resolves to whether it played.
 */
export async function playMessageSound(): Promise<boolean> {
    try {
        const running = await start();

        if (running === null) {
            return false;
        }

        sound ??= fetch(messageSoundUrl)
            .then((response) => response.arrayBuffer())
            .then((data) => running.decodeAudioData(data));

        const source = running.createBufferSource();
        source.buffer = await sound;
        source.connect(running.destination);
        source.start();

        return true;
    } catch {
        // Not loaded: the next Message tries again.
        sound = null;

        return false;
    }
}
