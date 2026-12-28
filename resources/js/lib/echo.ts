import { configureEcho, echoIsConfigured } from '@laravel/echo-vue';

/**
 * The XSRF-TOKEN cookie Laravel refreshes on every response. Reading it on each
 * request keeps channel authorisation working after the session is regenerated,
 * which a csrf-token meta tag rendered once with the page would not.
 */
function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

type AuthorizationCallback = (
    error: Error | null,
    data: { auth: string } | null,
) => void;

/**
 * Configure Echo once, with the Reverb app key from the shared `reverb` prop.
 * nginx forwards /app on this site's own host and port to Reverb, so the image
 * needs no build-time host settings.
 */
export function ensureEcho(key: string): void {
    if (echoIsConfigured()) {
        return;
    }

    const secure = window.location.protocol === 'https:';
    const port = Number(window.location.port) || (secure ? 443 : 80);

    configureEcho({
        broadcaster: 'reverb',
        key,
        wsHost: window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: secure,
        enabledTransports: ['ws', 'wss'],
        channelAuthorization: {
            customHandler: (
                params: { socketId: string; channelName: string },
                callback: AuthorizationCallback,
            ) => {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify({
                        socket_id: params.socketId,
                        channel_name: params.channelName,
                    }),
                })
                    .then(async (response) => {
                        if (!response.ok) {
                            throw new Error(
                                `Channel authorisation failed with ${response.status}`,
                            );
                        }

                        callback(null, await response.json());
                    })
                    .catch((error: Error) => callback(error, null));
            },
        },
    });
}
